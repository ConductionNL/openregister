<?php

/**
 * Where an object trigger's firing comes from: the flow run that wrote the change, and the object a note hangs on.
 *
 * A two-way sync writes what it read into the register, and that write is an
 * object change like any other: without a way to tell, the outbound flow sends
 * it straight back to the source. The executing run is already known while it
 * writes (it is what stamps the audit trail, {@see FlowRunContext}), so the
 * trigger reads the same frame and names the writing run and its flow in the
 * firing's context. A trigger's `ignoreWritesFrom` then decides on it.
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
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-trigger-origin/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\CurrentFlowRunInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\DeferredEntryObjectResolverInterface;
use Throwable;

/**
 * Names the run, and the flow, that is writing right now, and finds the object a note hangs on.
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-trigger-origin/spec.md
 */
class FlowFiringOrigin {

	/**
	 * The firing context key carrying the writing run's uuid.
	 *
	 * @var string
	 */
	public const RUN = 'writtenByRun';

	/**
	 * The firing context key carrying the writing flow's id.
	 *
	 * @var string
	 */
	public const FLOW = 'writtenByFlow';

	/**
	 * Constructor.
	 *
	 * @param CurrentFlowRunInterface                   $current The run executing now, if any.
	 * @param FlowRunMapperInterface                    $runs    Reads that run's flow.
	 * @param DeferredEntryObjectResolverInterface|null $objects Finds the object a note was added to.
	 */
	public function __construct(
		private readonly CurrentFlowRunInterface $current,
		private readonly FlowRunMapperInterface $runs,
		private readonly ?DeferredEntryObjectResolverInterface $objects = null,
	) {
	}//end __construct()

	/**
	 * The object a note was added to, or null when it cannot be found.
	 *
	 * @param string $uuid The object uuid.
	 *
	 * @return ObjectEntity|null The object.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-trigger-origin/spec.md
	 */
	public function noteObject(string $uuid): ?ObjectEntity {
		return $this->objects?->resolve(entry: ['uuid' => $uuid]);
	}//end noteObject()

	/**
	 * The writing run and flow as firing context, or nothing outside a run.
	 *
	 * A run that cannot be read yields its uuid alone: the trigger then cannot
	 * tell the flow and fires as it would for any other write, which is the
	 * behaviour without this check.
	 *
	 * @return array<string, string> `writtenByRun` and `writtenByFlow`, or empty.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-trigger-origin/spec.md
	 */
	public function context(): array {
		$run = $this->current->currentRunUuid();
		if ($run === null) {
			return [];
		}

		try {
			$flow = trim((string)$this->runs->findByUuid($run)->getFlowId());
		} catch (Throwable $e) {
			return [self::RUN => $run];
		}

		if ($flow === '') {
			return [self::RUN => $run];
		}

		return [self::RUN => $run, self::FLOW => $flow];
	}//end context()
}//end class
