<?php

/**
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

use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The parts FlowRunService works with: its records, its start parts and its graph,
 * each made once from the service's own collaborators.
 *
 * @spec openspec/specs/flow-runs/spec.md
 */
final class FlowRunKit {
	/**
	 * The write side, once made.
	 *
	 * @var FlowRunRecords|null
	 */
	private ?FlowRunRecords $records = null;

	/**
	 * The dispatch side, once made; it caches the acting-identity scope.
	 *
	 * @var FlowRunStartParts|null
	 */
	private ?FlowRunStartParts $startParts = null;

	/**
	 * Constructor.
	 *
	 * @param FlowRunStores       $stores    The run rows, flow state, step history and stream persistence.
	 * @param FlowRunWalkServices $walk      The engine, the step types, the runtime ceiling and the hop audit.
	 * @param LoggerInterface     $logger    The logger.
	 * @param ContainerInterface  $container Lazily resolves what the parts need.
	 */
	public function __construct(
		private readonly FlowRunStores $stores,
		private readonly FlowRunWalkServices $walk,
		private readonly LoggerInterface $logger,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The write side: rows, history, state, result, guards, queueing and cancellation.
	 *
	 * @return FlowRunRecords The records.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function records(): FlowRunRecords {
		if ($this->records === null) {
			$this->records = new FlowRunRecords(stores: $this->stores, walk: $this->walk, logger: $this->logger, container: $this->container);
		}

		return $this->records;
	}//end records()

	/**
	 * The dispatch side: the acting-identity scope, the walk's start and a direct node call.
	 *
	 * @return FlowRunStartParts The start parts.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function startParts(): FlowRunStartParts {
		if ($this->startParts === null) {
			$this->startParts = new FlowRunStartParts(records: $this->records(), walk: $this->walk, logger: $this->logger, container: $this->container);
		}

		return $this->startParts;
	}//end startParts()

	/**
	 * The graph side: the pinned version, the stream walk and the subject.
	 *
	 * @return FlowRunGraph The graph.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function graph(): FlowRunGraph {
		return new FlowRunGraph(stores: $this->stores, container: $this->container);
	}//end graph()

	/**
	 * Which published step a direct-invoke run names, and the caller's config it accepts.
	 *
	 * @return FlowNodeCallerConfig The lookup.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function callerConfig(): FlowNodeCallerConfig {
		return new FlowNodeCallerConfig(registry: $this->walk->registry, logger: $this->logger);
	}//end callerConfig()

	/**
	 * One walk of a run through the engine, with its write-back or failure.
	 *
	 * @return FlowWalkAttempt The attempt.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function walkAttempt(): FlowWalkAttempt {
		return new FlowWalkAttempt(engine: $this->walk->engine, records: $this->records());
	}//end walkAttempt()

	/**
	 * The delivery of an external signal to a suspended run.
	 *
	 * @return FlowRunSignalInbox The inbox.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function signals(): FlowRunSignalInbox {
		return new FlowRunSignalInbox(mapper: $this->stores->mapper, logger: $this->logger);
	}//end signals()

	/**
	 * The items a run starts from, read from a seed exactly as a caller sent it.
	 *
	 * @param mixed $value The seed as sent.
	 *
	 * @return array<int, array<string, mixed>> The well-formed items.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowItems::normalise is a pure value-normaliser with no state to inject.
	 *
	 * @spec openspec/specs/flow-partial-run/spec.md
	 */
	public static function seedItems(mixed $value): array {
		return FlowItems::normalise(value: $value);
	}//end seedItems()
}//end class
