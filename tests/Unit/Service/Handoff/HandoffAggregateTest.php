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
use PHPUnit\Framework\TestCase;

/**
 * The aggregate block is read from a handoff entry; an entry without it stays a single-object handoff.
 */
class HandoffAggregateTest extends TestCase {

	/**
	 * A well-formed block is read with its three parts.
	 *
	 * @return void
	 */
	public function testAWellFormedBlockIsRead(): void {
		$aggregate = HandoffAggregate::fromEntry(
			entry: [
				'id'        => 'time-to-invoice',
				'aggregate' => [
					'select'      => ['status' => 'approved', 'billed' => false],
					'groupBy'     => ['client', 'period'],
					'statusField' => 'deliveryStatus',
				],
			]
		);

		self::assertNotNull(actual: $aggregate);
		self::assertSame(expected: ['status' => 'approved', 'billed' => false], actual: $aggregate->select);
		self::assertSame(expected: ['client', 'period'], actual: $aggregate->groupBy);
		self::assertSame(expected: 'deliveryStatus', actual: $aggregate->statusField);
	}//end testAWellFormedBlockIsRead()

	/**
	 * Scenario: Single-object handoffs are unchanged. Without the block there is no aggregate.
	 *
	 * @return void
	 */
	public function testAnEntryWithoutAggregateIsSingleObject(): void {
		self::assertNull(actual: HandoffAggregate::fromEntry(entry: ['id' => 'to-case', 'mapping' => []]));
	}//end testAnEntryWithoutAggregateIsSingleObject()

	/**
	 * A block without a usable groupBy, or with a list as select, is not read.
	 *
	 * @return void
	 */
	public function testAMalformedBlockIsNotRead(): void {
		self::assertNull(actual: HandoffAggregate::fromEntry(entry: ['aggregate' => ['groupBy' => []]]));
		self::assertNull(actual: HandoffAggregate::fromEntry(entry: ['aggregate' => ['groupBy' => ['client', '']]]));
		self::assertNull(actual: HandoffAggregate::fromEntry(entry: ['aggregate' => ['groupBy' => ['a' => 'client']]]));
		self::assertNull(actual: HandoffAggregate::fromEntry(entry: ['aggregate' => ['select' => ['approved'], 'groupBy' => ['client']]]));
		self::assertNull(actual: HandoffAggregate::fromEntry(entry: ['aggregate' => ['groupBy' => ['client'], 'statusField' => '']]));
	}//end testAMalformedBlockIsNotRead()

	/**
	 * Select and statusField are optional.
	 *
	 * @return void
	 */
	public function testSelectAndStatusFieldAreOptional(): void {
		$aggregate = HandoffAggregate::fromEntry(entry: ['aggregate' => ['groupBy' => ['client']]]);

		self::assertNotNull(actual: $aggregate);
		self::assertSame(expected: [], actual: $aggregate->select);
		self::assertNull(actual: $aggregate->statusField);
	}//end testSelectAndStatusFieldAreOptional()
}//end class
