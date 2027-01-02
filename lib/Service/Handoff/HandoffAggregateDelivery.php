<?php

/**
 * OpenRegister Handoff Aggregate Delivery
 *
 * Delivers one group of an aggregate run: marks its members pending, maps them
 * with the entry's mapping, hands the payload to the port and writes back synced
 * or failed. A receiver that throws counts as a refusal.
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
 * Delivers the groups of one aggregate run through its port.
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */
final class HandoffAggregateDelivery {

	/**
	 * Constructor.
	 *
	 * @param HandoffAggregate        $aggregate The aggregate block.
	 * @param HandoffAggregatePort    $port      The receiver and status writer.
	 * @param HandoffMappingEvaluator $evaluator Maps one member.
	 * @param HandoffAggregateStatus  $status    The status values.
	 */
	public function __construct(
		private readonly HandoffAggregate $aggregate,
		private readonly HandoffAggregatePort $port,
		private readonly HandoffMappingEvaluator $evaluator=new HandoffMappingEvaluator(),
		private readonly HandoffAggregateStatus $status=new HandoffAggregateStatus(),
	) {

	}//end __construct()

	/**
	 * Deliver one group.
	 *
	 * @param array<string, mixed> $group One group from the grouper.
	 *
	 * @return array{idempotencyKey: string, memberIds: list<string>, status: string} The group's result.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 */
	public function deliver(array $group): array {
		$this->saveStatus(memberIds: $group['memberIds'], accepted: null);
		$accepted = $this->send(payload: $this->payload(group: $group));
		$this->saveStatus(memberIds: $group['memberIds'], accepted: $accepted);

		return [
			'idempotencyKey' => $group['idempotencyKey'],
			'memberIds'      => $group['memberIds'],
			'status'         => $this->status->statusFor(accepted: $accepted),
		];
	}//end deliver()

	/**
	 * The payload of one group: its key values, the mapped members, their ids and the key.
	 *
	 * @param array<string, mixed> $group The group.
	 *
	 * @return array<string, mixed> The payload.
	 */
	private function payload(array $group): array {
		return [
			'group'          => $group['group'],
			'members'        => array_map(callback: fn (array $member): array => $this->mapped(member: $member), array: $group['members']),
			'memberIds'      => $group['memberIds'],
			'idempotencyKey' => $group['idempotencyKey'],
		];
	}//end payload()

	/**
	 * One member mapped with the entry's mapping.
	 *
	 * @param array<string, mixed> $member The member's data.
	 *
	 * @return array<string, mixed> The mapped fields.
	 */
	private function mapped(array $member): array {
		$source = new HandoffMappingSource(data: $member, provenance: ['id' => ($member['id'] ?? $member['uuid'] ?? null)]);

		return $this->evaluator->evaluate(mapping: $this->aggregate->mapping, source: $source);
	}//end mapped()

	/**
	 * Hand one payload to the port; a throw is a refusal.
	 *
	 * @param array<string, mixed> $payload The payload.
	 *
	 * @return bool True when the receiver accepted it.
	 */
	private function send(array $payload): bool {
		try {
			return $this->port->deliver(payload: $payload);
		} catch (\Throwable) {
			return false;
		}
	}//end send()

	/**
	 * Write one status to every member of a group.
	 *
	 * @param list<string> $memberIds The members.
	 * @param bool|null    $accepted  The outcome; null before sending.
	 *
	 * @return void
	 */
	private function saveStatus(array $memberIds, ?bool $accepted): void {
		$set = $this->status->set(aggregate: $this->aggregate, accepted: $accepted);
		if ($set === []) {
			return;
		}

		foreach ($memberIds as $memberId) {
			$this->port->saveStatus(memberId: $memberId, set: $set);
		}
	}//end saveStatus()
}//end class
