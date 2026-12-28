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
use OCA\OpenRegister\Service\Handoff\HandoffAggregateStatus;
use OCA\OpenRegister\Service\Handoff\HandoffAggregate;
use OCA\OpenRegister\Service\Handoff\HandoffAggregateRun;
use PHPUnit\Framework\TestCase;

/**
 * An aggregate run delivers one mapped payload per group and writes each member's status around it.
 */
class HandoffAggregateRunTest extends TestCase {

	/**
	 * The handoff entry: minutes and date copied from each time entry.
	 *
	 * @var array<string, mixed>
	 */
	private const ENTRY = [
		'id'      => 'time-to-invoice',
		'mapping' => ['minutes' => ['from' => 'minutes'], 'note' => ['const' => 'batch']],
	];

	/**
	 * Three approved time entries over two clients.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function entries(): array {
		return [
			['id' => 'e-2', 'client' => 'anker', 'status' => 'approved', 'minutes' => 30],
			['id' => 'e-1', 'client' => 'anker', 'status' => 'approved', 'minutes' => 60],
			['id' => 'e-3', 'client' => 'kade', 'status' => 'approved', 'minutes' => 15],
		];
	}//end entries()

	/**
	 * The aggregate block of the entry.
	 *
	 * @return HandoffAggregate
	 */
	private function aggregate(): HandoffAggregate {
		return new HandoffAggregate(select: ['status' => 'approved'], groupBy: ['client'], statusField: 'deliveryStatus');
	}//end aggregate()

	/**
	 * Scenario: An aggregate is delivered as one payload. Each group's members are mapped with the entry's mapping.
	 *
	 * @return void
	 */
	public function testEachGroupIsDeliveredAsOneMappedPayload(): void {
		$payloads = [];
		$deliver  = function (array $payload) use (&$payloads): bool {
			$payloads[] = $payload;
			return true;
		};

		(new HandoffAggregateRun())->run(
			handoffId: 'time-to-invoice',
			entry: self::ENTRY,
			aggregate: $this->aggregate(),
			objects: $this->entries(),
			deliver: $deliver,
			writeStatus: static function (): void {
			}
		);

		self::assertCount(expectedCount: 2, haystack: $payloads);
		self::assertSame(expected: ['client' => 'anker'], actual: $payloads[0]['group']);
		self::assertSame(
			expected: [['minutes' => 30, 'note' => 'batch'], ['minutes' => 60, 'note' => 'batch']],
			actual: $payloads[0]['members']
		);
		self::assertSame(expected: ['e-1', 'e-2'], actual: $payloads[0]['memberIds']);
		self::assertSame(expected: hash(algo: 'sha256', data: "time-to-invoice\ne-1\ne-2"), actual: $payloads[0]['idempotencyKey']);
	}//end testEachGroupIsDeliveredAsOneMappedPayload()

	/**
	 * Scenario: The delivery status is written back per member. Pending first, then the receiver's answer.
	 *
	 * @return void
	 */
	public function testMembersArePendingThenSyncedOrFailed(): void {
		$writes  = [];
		$deliver = static function (array $payload): bool {
			if ($payload['group']['client'] === 'kade') {
				throw new \RuntimeException('receiver unreachable');
			}

			return true;
		};

		$results = (new HandoffAggregateRun())->run(
			handoffId: 'time-to-invoice',
			entry: self::ENTRY,
			aggregate: $this->aggregate(),
			objects: $this->entries(),
			deliver: $deliver,
			writeStatus: function (string $memberId, array $set) use (&$writes): void {
				$writes[] = $memberId.'='.$set['deliveryStatus'];
			}
		);

		self::assertSame(
			expected: ['e-1=pending', 'e-2=pending', 'e-1=synced', 'e-2=synced', 'e-3=pending', 'e-3=failed'],
			actual: $writes
		);
		self::assertSame(expected: ['synced', 'failed'], actual: array_column(array: $results, column_key: 'status'));
	}//end testMembersArePendingThenSyncedOrFailed()

	/**
	 * A refusal is failed, and a repeated run of the same members carries the same key.
	 *
	 * @return void
	 */
	public function testARefusedGroupKeepsItsKeyOnTheNextRun(): void {
		$run    = new HandoffAggregateRun();
		$noop   = static function (): void {
		};
		$first  = $run->run(
			handoffId: 'time-to-invoice',
			entry: self::ENTRY,
			aggregate: $this->aggregate(),
			objects: $this->entries(),
			deliver: static fn (): bool => false,
			writeStatus: $noop
		);
		$second = $run->run(
			handoffId: 'time-to-invoice',
			entry: self::ENTRY,
			aggregate: $this->aggregate(),
			objects: array_reverse(array: $this->entries()),
			deliver: static fn (): bool => true,
			writeStatus: $noop
		);

		self::assertSame(expected: 'failed', actual: $first[0]['status']);
		self::assertSame(expected: $first[0]['idempotencyKey'], actual: $second[1]['idempotencyKey']);
		self::assertSame(expected: 'synced', actual: $second[1]['status']);
	}//end testARefusedGroupKeepsItsKeyOnTheNextRun()
}//end class
