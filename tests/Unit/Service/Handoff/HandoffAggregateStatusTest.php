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
use OCA\OpenRegister\Service\Handoff\HandoffAggregateStatus;
use PHPUnit\Framework\TestCase;

/**
 * Every member of a delivered group gets the delivery outcome written to the status field.
 */
class HandoffAggregateStatusTest extends TestCase {

	/**
	 * Scenario: The delivery status is written back per member.
	 *
	 * @return void
	 */
	public function testEveryMemberGetsTheOutcome(): void {
		$aggregate = new HandoffAggregate(select: [], groupBy: ['client'], statusField: 'deliveryStatus');
		$status    = new HandoffAggregateStatus();

		self::assertSame(
			expected: ['e-1' => ['deliveryStatus' => 'pending'], 'e-3' => ['deliveryStatus' => 'pending']],
			actual: $status->updates(aggregate: $aggregate, memberIds: ['e-1', 'e-3'], accepted: null)
		);
		self::assertSame(
			expected: ['e-1' => ['deliveryStatus' => 'synced'], 'e-3' => ['deliveryStatus' => 'synced']],
			actual: $status->updates(aggregate: $aggregate, memberIds: ['e-1', 'e-3'], accepted: true)
		);
		self::assertSame(
			expected: ['e-1' => ['deliveryStatus' => 'failed'], 'e-3' => ['deliveryStatus' => 'failed']],
			actual: $status->updates(aggregate: $aggregate, memberIds: ['e-1', 'e-3'], accepted: false)
		);
	}//end testEveryMemberGetsTheOutcome()

	/**
	 * Without a status field nothing is written.
	 *
	 * @return void
	 */
	public function testNoStatusFieldWritesNothing(): void {
		$aggregate = new HandoffAggregate(select: [], groupBy: ['client']);

		self::assertSame(expected: [], actual: (new HandoffAggregateStatus())->updates(aggregate: $aggregate, memberIds: ['e-1'], accepted: true));
	}//end testNoStatusFieldWritesNothing()
}//end class
