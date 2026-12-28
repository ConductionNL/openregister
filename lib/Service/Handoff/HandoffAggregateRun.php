<?php

/**
 * OpenRegister Handoff Aggregate Run
 *
 * Runs an aggregate handoff: groups the port's candidate objects and delivers
 * each group through {@see HandoffAggregateDelivery}.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Handoff
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Handoff;

/**
 * Delivers the groups of an aggregate handoff, one payload per group.
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */
final class HandoffAggregateRun {

	/**
	 * Constructor.
	 *
	 * @param HandoffAggregateGrouper $grouper   Selects and groups the members.
	 * @param HandoffMappingEvaluator $evaluator Maps one member with the entry's mapping.
	 */
	public function __construct(
		private readonly HandoffAggregateGrouper $grouper=new HandoffAggregateGrouper(),
		private readonly HandoffMappingEvaluator $evaluator=new HandoffMappingEvaluator(),
	) {

	}//end __construct()

	/**
	 * Run the aggregate handoff.
	 *
	 * @param HandoffAggregate     $aggregate The entry's aggregate block.
	 * @param HandoffAggregatePort $port      The candidates, the receiver and the status writer.
	 *
	 * @return list<array{idempotencyKey: string, memberIds: list<string>, status: string}> One result per group.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 */
	public function run(HandoffAggregate $aggregate, HandoffAggregatePort $port): array {
		$delivery = new HandoffAggregateDelivery(aggregate: $aggregate, port: $port, evaluator: $this->evaluator);
		$groups   = $this->grouper->group(aggregate: $aggregate, objects: $port->candidates());

		return array_map(callback: static fn (array $group): array => $delivery->deliver(group: $group), array: $groups);
	}//end run()
}//end class
