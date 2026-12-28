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
use OCA\OpenRegister\Service\Handoff\HandoffAggregateDelivery;
use OCA\OpenRegister\Service\Handoff\HandoffAggregatePort;
use PHPUnit\Framework\TestCase;

/**
 * One group is marked pending, delivered mapped, and marked with the receiver's answer.
 */
class HandoffAggregateDeliveryTest extends TestCase {

	/**
	 * A delivered group is synced on every member and its payload carries the mapped members.
	 *
	 * @return void
	 */
	public function testAnAcceptedGroupIsSynced(): void {
		$port = $this->createMock(originalClassName: HandoffAggregatePort::class);
		$port->expects($this->once())->method('deliver')->with(
			[
				'group'          => ['client' => 'anker'],
				'members'        => [['minutes' => 60]],
				'memberIds'      => ['e-1'],
				'idempotencyKey' => 'k-1',
			]
		)->willReturn(true);
		$writes = [];
		$port->method('saveStatus')->willReturnCallback(
			static function (string $memberId, array $set) use (&$writes): void {
				$writes[] = $memberId.'='.$set['status'];
			}
		);

		$aggregate = new HandoffAggregate(select: [], groupBy: ['client'], statusField: 'status', mapping: ['minutes' => ['from' => 'minutes']]);
		$result    = (new HandoffAggregateDelivery(aggregate: $aggregate, port: $port))->deliver(group: $this->group());

		self::assertSame(expected: ['e-1=pending', 'e-1=synced'], actual: $writes);
		self::assertSame(expected: ['idempotencyKey' => 'k-1', 'memberIds' => ['e-1'], 'status' => 'synced'], actual: $result);
	}//end testAnAcceptedGroupIsSynced()

	/**
	 * A receiver that throws leaves the members failed.
	 *
	 * @return void
	 */
	public function testAThrowingReceiverIsAFailure(): void {
		$port = $this->createMock(originalClassName: HandoffAggregatePort::class);
		$port->method('deliver')->willThrowException(new \RuntimeException('down'));

		$aggregate = new HandoffAggregate(select: [], groupBy: ['client']);
		$result    = (new HandoffAggregateDelivery(aggregate: $aggregate, port: $port))->deliver(group: $this->group());

		self::assertSame(expected: 'failed', actual: $result['status']);
	}//end testAThrowingReceiverIsAFailure()

	/**
	 * One group of one member.
	 *
	 * @return array<string, mixed>
	 */
	private function group(): array {
		return [
			'group'          => ['client' => 'anker'],
			'members'        => [['id' => 'e-1', 'client' => 'anker', 'minutes' => 60]],
			'memberIds'      => ['e-1'],
			'idempotencyKey' => 'k-1',
		];
	}//end group()
}//end class
