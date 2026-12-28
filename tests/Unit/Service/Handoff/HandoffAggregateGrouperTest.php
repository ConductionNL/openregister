<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Handoff
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Handoff;

use OCA\OpenRegister\Service\Handoff\HandoffAggregate;
use OCA\OpenRegister\Service\Handoff\HandoffAggregateGrouper;
use PHPUnit\Framework\TestCase;

/**
 * The members of an aggregate handoff are selected, grouped, and keyed by their sorted ids.
 */
class HandoffAggregateGrouperTest extends TestCase {

	/**
	 * Approved, un-billed time entries grouped by client and period.
	 *
	 * @return HandoffAggregate
	 */
	private function aggregate(): HandoffAggregate {
		return new HandoffAggregate(
			select: ['status' => 'approved', 'billed' => false],
			groupBy: ['client', 'period'],
			statusField: 'deliveryStatus'
		);
	}//end aggregate()

	/**
	 * Five time entries over two clients, one of them not approved and one billed.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function entries(): array {
		return [
			['id' => 'e-3', 'client' => 'anker', 'period' => '2026-10', 'status' => 'approved', 'billed' => false, 'minutes' => 120],
			['id' => 'e-1', 'client' => 'anker', 'period' => '2026-10', 'status' => 'approved', 'billed' => false, 'minutes' => 60],
			['id' => 'e-2', 'client' => 'kade', 'period' => '2026-10', 'status' => 'approved', 'billed' => false, 'minutes' => 30],
			['id' => 'e-4', 'client' => 'anker', 'period' => '2026-10', 'status' => 'draft', 'billed' => false, 'minutes' => 15],
			['id' => 'e-5', 'client' => 'anker', 'period' => '2026-10', 'status' => 'approved', 'billed' => true, 'minutes' => 45],
		];
	}//end entries()

	/**
	 * Scenario: An aggregate is delivered as one payload. Each group holds all its selected members.
	 *
	 * @return void
	 */
	public function testEachGroupHoldsAllItsMembers(): void {
		$groups = (new HandoffAggregateGrouper())->group(handoffId: 'time-to-invoice', aggregate: $this->aggregate(), objects: $this->entries());

		self::assertCount(expectedCount: 2, haystack: $groups);
		self::assertSame(expected: ['client' => 'anker', 'period' => '2026-10'], actual: $groups[0]['group']);
		self::assertSame(expected: ['e-1', 'e-3'], actual: $groups[0]['memberIds']);
		self::assertSame(expected: [120, 60], actual: array_column(array: $groups[0]['members'], column_key: 'minutes'));
		self::assertSame(expected: ['client' => 'kade', 'period' => '2026-10'], actual: $groups[1]['group']);
		self::assertSame(expected: ['e-2'], actual: $groups[1]['memberIds']);
	}//end testEachGroupHoldsAllItsMembers()

	/**
	 * Scenario: A repeated delivery is idempotent. The same members give the same key, whatever their order.
	 *
	 * @return void
	 */
	public function testTheSameMembersGiveTheSameKeyInAnyOrder(): void {
		$grouper  = new HandoffAggregateGrouper();
		$first    = $grouper->group(handoffId: 'time-to-invoice', aggregate: $this->aggregate(), objects: $this->entries());
		$repeated = $grouper->group(handoffId: 'time-to-invoice', aggregate: $this->aggregate(), objects: array_reverse(array: $this->entries()));

		self::assertSame(expected: $first[0]['idempotencyKey'], actual: $repeated[1]['idempotencyKey']);
		self::assertSame(expected: hash(algo: 'sha256', data: "time-to-invoice\ne-1\ne-3"), actual: $first[0]['idempotencyKey']);
		self::assertNotSame(expected: $first[0]['idempotencyKey'], actual: $first[1]['idempotencyKey']);
	}//end testTheSameMembersGiveTheSameKeyInAnyOrder()

	/**
	 * Another member set, or another handoff over the same members, gives another key.
	 *
	 * @return void
	 */
	public function testAnotherBatchGivesAnotherKey(): void {
		$grouper = new HandoffAggregateGrouper();
		$key     = $grouper->idempotencyKey(handoffId: 'time-to-invoice', memberIds: ['e-1', 'e-3']);

		self::assertNotSame(expected: $key, actual: $grouper->idempotencyKey(handoffId: 'time-to-invoice', memberIds: ['e-1', 'e-3', 'e-6']));
		self::assertNotSame(expected: $key, actual: $grouper->idempotencyKey(handoffId: 'hours-to-ledger', memberIds: ['e-1', 'e-3']));
	}//end testAnotherBatchGivesAnotherKey()

	/**
	 * A member without a grouping property groups under null; an object without an id is skipped.
	 *
	 * @return void
	 */
	public function testAMissingGroupValueGroupsUnderNull(): void {
		$aggregate = new HandoffAggregate(select: [], groupBy: ['client']);
		$groups    = (new HandoffAggregateGrouper())->group(handoffId: 'h', aggregate: $aggregate, objects: [['uuid' => 'u-1'], ['client' => 'kade']]);

		self::assertCount(expectedCount: 1, haystack: $groups);
		self::assertSame(expected: ['client' => null], actual: $groups[0]['group']);
		self::assertSame(expected: ['u-1'], actual: $groups[0]['memberIds']);
	}//end testAMissingGroupValueGroupsUnderNull()
}//end class
