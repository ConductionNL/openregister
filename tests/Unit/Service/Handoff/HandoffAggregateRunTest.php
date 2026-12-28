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
use OCA\OpenRegister\Service\Handoff\HandoffAggregatePort;
use OCA\OpenRegister\Service\Handoff\HandoffAggregateRun;
use PHPUnit\Framework\TestCase;

/**
 * An aggregate run delivers one mapped payload per group and writes each member's status around it.
 */
class HandoffAggregateRunTest extends TestCase {

	/**
	 * The status writes the port received, as `id=status`.
	 *
	 * @var list<string>
	 */
	private array $writes = [];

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
	 * The aggregate block: approved entries per client, minutes copied, a constant note.
	 *
	 * @return HandoffAggregate
	 */
	private function aggregate(): HandoffAggregate {
		return new HandoffAggregate(
			select: ['status' => 'approved'],
			groupBy: ['client'],
			statusField: 'deliveryStatus',
			handoffId: 'time-to-invoice',
			mapping: ['minutes' => ['from' => 'minutes'], 'note' => ['const' => 'batch']]
		);
	}//end aggregate()

	/**
	 * A port over the given objects whose receiver is the given callable; status writes are recorded.
	 *
	 * @param list<array<string, mixed>> $objects The candidates.
	 * @param \Closure                   $deliver `fn(array $payload): bool`.
	 *
	 * @return HandoffAggregatePort
	 */
	private function port(array $objects, \Closure $deliver): HandoffAggregatePort {
		$writes = &$this->writes;

		return new class($objects, $deliver, $writes) implements HandoffAggregatePort {

			/**
			 * Constructor.
			 *
			 * @param list<array<string, mixed>> $objects The candidates.
			 * @param \Closure                   $receive The receiver.
			 * @param list<string>               $writes  The recorded writes.
			 */
			public function __construct(private array $objects, private \Closure $receive, private array &$writes) {
			}//end __construct()

			/**
			 * The candidates.
			 *
			 * @return list<array<string, mixed>>
			 */
			public function candidates(): array {
				return $this->objects;
			}//end candidates()

			/**
			 * Hand the payload to the receiver.
			 *
			 * @param array<string, mixed> $payload The payload.
			 *
			 * @return bool
			 */
			public function deliver(array $payload): bool {
				return ($this->receive)($payload);
			}//end deliver()

			/**
			 * Record a status write.
			 *
			 * @param string                $memberId The member.
			 * @param array<string, string> $set      The status.
			 *
			 * @return void
			 */
			public function saveStatus(string $memberId, array $set): void {
				$this->writes[] = $memberId.'='.$set['deliveryStatus'];
			}//end saveStatus()
		};
	}//end port()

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

		(new HandoffAggregateRun())->run(aggregate: $this->aggregate(), port: $this->port(objects: $this->entries(), deliver: $deliver));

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
		$deliver = static function (array $payload): bool {
			if ($payload['group']['client'] === 'kade') {
				throw new \RuntimeException('receiver unreachable');
			}

			return true;
		};

		$results = (new HandoffAggregateRun())->run(aggregate: $this->aggregate(), port: $this->port(objects: $this->entries(), deliver: $deliver));

		self::assertSame(
			expected: ['e-1=pending', 'e-2=pending', 'e-1=synced', 'e-2=synced', 'e-3=pending', 'e-3=failed'],
			actual: $this->writes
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
		$first  = $run->run(aggregate: $this->aggregate(), port: $this->port(objects: $this->entries(), deliver: static fn (): bool => false));
		$second = $run->run(
			aggregate: $this->aggregate(),
			port: $this->port(objects: array_reverse(array: $this->entries()), deliver: static fn (): bool => true)
		);

		self::assertSame(expected: 'failed', actual: $first[0]['status']);
		self::assertSame(expected: $first[0]['idempotencyKey'], actual: $second[1]['idempotencyKey']);
		self::assertSame(expected: 'synced', actual: $second[1]['status']);
	}//end testARefusedGroupKeepsItsKeyOnTheNextRun()

	/**
	 * Without a status field nothing is written back.
	 *
	 * @return void
	 */
	public function testNoStatusFieldWritesNothing(): void {
		$aggregate = new HandoffAggregate(select: [], groupBy: ['client'], handoffId: 'h');

		(new HandoffAggregateRun())->run(aggregate: $aggregate, port: $this->port(objects: $this->entries(), deliver: static fn (): bool => true));

		self::assertSame(expected: [], actual: $this->writes);
	}//end testNoStatusFieldWritesNothing()
}//end class
