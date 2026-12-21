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
 * Resolves what a queued flow run walks: its flow and its subject, or the
 * reason it cannot proceed.
 *
 * @spec openspec/specs/flow-runs/spec.md
 */
final class FlowRunPassResolver {
	/**
	 * Constructor.
	 *
	 * @param FlowLocator $resolvers Finds the flow and the subject object.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function __construct(
		private readonly FlowLocator $resolvers,
	) {
	}//end __construct()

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
	public function walksPayload(FlowRunPass $pass): bool {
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
	 */
	public function resolvedPass(FlowRun $run): FlowRunPass|string {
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
	}//end resolvedPass()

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

		$subject = $this->resolvers->resolveObject(
			ref: new ObjectRef(
				register: (string)$run->getSubjectRegister(),
				schema: (string)$run->getSubjectSchema(),
				id: (string)$run->getSubjectUuid()
			)
		);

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
}//end class
