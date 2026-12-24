<?php

/**
 * Advance one queued run to wherever it can get to.
 *
 * Extracted from FlowRunWorker so the SAME code path serves both ways a run is
 * driven: the background worker draining the queue, and a synchronous run that
 * executes inline and answers with the finished run.
 *
 * That sharing is the point. A separate inline implementation would be a second
 * engine entry point that drifts — it would resolve the flow, the subject and
 * the payload seed slightly differently, and a flow would behave one way when a
 * human pressed Run and another way when cron picked it up.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-runs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use stdClass;

/**
 * Resolves the flow and the subject a run is parked on into the pass the engine walks.
 *
 * @spec openspec/specs/flow-runs/spec.md
 */
final class FlowRunPassResolver {
	/**
	 * Take the flow and object locator.
	 *
	 * @param FlowLocator $resolvers Finds the flow and the subject object.
	 */
	public function __construct(
		private readonly FlowLocator $resolvers,
	) {
	}//end __construct()

	/**
	 * The first item of a run that walks its payload, or null when it walks an object.
	 *
	 * A subjectless run walks over a bare holder and is seeded from its
	 * payload instead of an object: a non-object trigger (a file, a user) puts
	 * what it is about under `payload` on the run context, and that becomes the
	 * first item, so the flow reads a file's path or a user's id exactly as it
	 * would an object's fields. A subject that named an object but could not be
	 * re-resolved (a deletion) takes the same path, on the same payload slot.
	 *
	 * @param FlowRunPass $pass The resolved pass.
	 *
	 * @return array|null The seed items, or null.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowItems::item is a pure value constructor.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function seed(FlowRunPass $pass): ?array {
		$payload = (array)(($pass->run->getContext() ?? [])['payload'] ?? []);
		if ($payload === [] || $this->walksPayload(pass: $pass) === false) {
			return null;
		}

		return [FlowItems::item(json: $payload)];
	}//end seed()

	/**
	 * Whether the run names a subject object.
	 *
	 * A run may legitimately have none: a manual or webhook run is seeded from its payload.
	 *
	 * @param FlowRun $run The run.
	 *
	 * @return bool
	 */
	private function hasSubject(FlowRun $run): bool {
		return trim((string)$run->getSubjectUuid()) !== '';
	}//end hasSubject()

	/**
	 * Whether the pass walks the run's payload instead of an object.
	 *
	 * True for a subjectless run, and for an object.deleted run whose subject
	 * could not be re-resolved and so walks a bare holder (see resolvedPass()).
	 *
	 * @param FlowRunPass $pass The pass.
	 *
	 * @return bool
	 */
	private function walksPayload(FlowRunPass $pass): bool {
		if ($this->hasSubject(run: $pass->run) === false) {
			return true;
		}

		return $pass->run->hasDeletedSubjectSnapshot() === true
			&& $pass->subject instanceof stdClass
			&& get_object_vars($pass->subject) === [];
	}//end walksPayload()

	/**
	 * The run's flow and subject as a pass, or why the run cannot proceed.
	 *
	 * A subjectless run gets a bare holder as its subject, since the marking
	 * store keeps the marking on the run itself ({@see FlowRunMarkingStore}).
	 *
	 * @param FlowRun $run The run.
	 *
	 * @return FlowRunPass|string The pass, or the reason to fail the run with.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function resolve(FlowRun $run): FlowRunPass|string {
		$flow = $this->resolvers->resolveFlow((string)$run->getFlowId());
		if ($flow === null) {
			// No installed app owns this flow: it was deleted, or the app that
			// stored it was removed. Fail the run rather than leave it queued forever.
			return sprintf('No app provides flow "%s" (deleted, or its app removed?).', $run->getFlowId());
		}

		$subject = $this->resolvedSubject(run: $run);
		if (is_string($subject) === true) {
			return $subject;
		}

		return new FlowRunPass(run: $run, flow: $flow, subject: $subject);
	}//end resolve()

	/**
	 * The run's subject: the stored object, an empty object when the run has none
	 * or walks a deleted subject's snapshot, or the reason to fail the run with.
	 *
	 * @param FlowRun $run The run.
	 *
	 * @return object|string The subject, or the reason to fail the run with.
	 */
	private function resolvedSubject(FlowRun $run): object|string {
		if ($this->hasSubject(run: $run) === false) {
			return new stdClass();
		}

		$subject = $this->storedSubject(run: $run);

		// An object.deleted run can never re-resolve its subject; it walks
		// the snapshot under `payload` instead (see FlowRun::hasDeletedSubjectSnapshot()).
		// Every other unresolved subject still fails the run.
		if ($subject === null && $run->hasDeletedSubjectSnapshot() === true) {
			return new stdClass();
		}

		if ($subject === null) {
			return sprintf('Subject "%s" no longer exists.', $run->getSubjectUuid());
		}

		return $subject;
	}//end resolvedSubject()

	/**
	 * The run's subject as stored, or null when it no longer resolves.
	 *
	 * @param FlowRun $run The run.
	 *
	 * @return object|null
	 */
	private function storedSubject(FlowRun $run): ?object {
		return $this->resolvers->resolveObject(
			ref: new ObjectRef(
				register: (string)$run->getSubjectRegister(),
				schema: (string)$run->getSubjectSchema(),
				id: (string)$run->getSubjectUuid()
			)
		);
	}//end storedSubject()
}//end class
