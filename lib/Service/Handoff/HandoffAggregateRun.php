<?php

/**
 * OpenRegister Handoff Aggregate Run
 *
 * Runs an aggregate handoff over a set of candidate objects: groups them, maps
 * each member with the entry's mapping, marks the members pending, hands each
 * group's payload to the receiver and writes back synced or failed.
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
 * Plans the per-member status write-back of an aggregate handoff.
/**
 * Delivers the groups of an aggregate handoff, one payload per group.
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md#requirement-a-handoff-can-deliver-an-aggregate-of-objects-as-one-payload
 */
final class HandoffAggregateRun {

	/**
	 * Constructor.
	 *
	 * @param HandoffAggregateGrouper $grouper   Selects and groups the members.
	 * @param HandoffMappingEvaluator $evaluator Maps one member with the entry's mapping.
	 * @param HandoffAggregateStatus  $status    Plans the status write-back.
	 */
	public function __construct(
		private readonly HandoffAggregateGrouper $grouper=new HandoffAggregateGrouper(),
		private readonly HandoffMappingEvaluator $evaluator=new HandoffMappingEvaluator(),
		private readonly HandoffAggregateStatus $status=new HandoffAggregateStatus(),
	) {

	}//end __construct()

	/**
	 * Run the aggregate handoff.
	 *
	 * @param string                     $handoffId   The handoff entry id.
	 * @param array<string, mixed>       $entry       The handoff entry (its `mapping` maps each member).
	 * @param HandoffAggregate           $aggregate   The entry's aggregate block.
	 * @param list<array<string, mixed>> $objects     The candidate source objects.
	 * @param callable                   $deliver     `fn(array $payload): bool`; true when the receiver accepts. A throw counts as a refusal.
	 * @param callable                   $writeStatus `fn(string $memberId, array $set): void`; writes one member's status.
	 *
	 * @return list<array{idempotencyKey: string, memberIds: list<string>, status: string}> One result per group.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md#requirement-a-handoff-can-deliver-an-aggregate-of-objects-as-one-payload
	 */
	public function run(
		string $handoffId,
		array $entry,
		HandoffAggregate $aggregate,
		array $objects,
		callable $deliver,
		callable $writeStatus
	): array {
		$results = [];
		foreach ($this->grouper->group(handoffId: $handoffId, aggregate: $aggregate, objects: $objects) as $group) {
			$this->write(aggregate: $aggregate, memberIds: $group['memberIds'], accepted: null, writeStatus: $writeStatus);
			$accepted = $this->deliver(payload: $this->payload(entry: $entry, group: $group), deliver: $deliver);
			$this->write(aggregate: $aggregate, memberIds: $group['memberIds'], accepted: $accepted, writeStatus: $writeStatus);

			$results[] = [
				'idempotencyKey' => $group['idempotencyKey'],
				'memberIds'      => $group['memberIds'],
				'status'         => $this->status->statusFor(accepted: $accepted),
			];
		}

		return $results;
	}//end run()

	/**
	 * The payload of one group: its key values, the mapped members, their ids and the key.
	 *
	 * @param array<string, mixed> $entry The handoff entry.
	 * @param array<string, mixed> $group One group from the grouper.
	 *
	 * @return array<string, mixed> The payload.
	 */
	private function payload(array $entry, array $group): array {
		$mapping = ($entry['mapping'] ?? []);
		if (is_array($mapping) === false) {
			$mapping = [];
		}

		$members = [];
		foreach ($group['members'] as $member) {
			$source    = new HandoffMappingSource(data: $member, provenance: ['id' => ($member['id'] ?? $member['uuid'] ?? null)]);
			$members[] = $this->evaluator->evaluate(mapping: $mapping, source: $source);
		}

		return [
			'group'          => $group['group'],
			'members'        => $members,
			'memberIds'      => $group['memberIds'],
			'idempotencyKey' => $group['idempotencyKey'],
		];
	}//end payload()

	/**
	 * Hand one payload to the receiver; a throw is a refusal.
	 *
	 * @param array<string, mixed> $payload The payload.
	 * @param callable             $deliver The receiver.
	 *
	 * @return bool True when the receiver accepted it.
	 */
	private function deliver(array $payload, callable $deliver): bool {
		try {
			return $deliver($payload) === true;
		} catch (\Throwable) {
			return false;
		}
	}//end deliver()

	/**
	 * Write one status to every member of a group.
	 *
	 * @param HandoffAggregate $aggregate   The aggregate block.
	 * @param list<string>     $memberIds   The members.
	 * @param bool|null        $accepted    The outcome; null before sending.
	 * @param callable         $writeStatus The writer.
	 *
	 * @return void
	 */
	private function write(HandoffAggregate $aggregate, array $memberIds, ?bool $accepted, callable $writeStatus): void {
		foreach ($this->status->updates(aggregate: $aggregate, memberIds: $memberIds, accepted: $accepted) as $memberId => $set) {
			$writeStatus((string) $memberId, $set);
		}
	}//end write()
}//end class
