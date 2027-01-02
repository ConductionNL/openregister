<?php

/**
 * Unit test for HoldOrder: the order to place or release a legal hold.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use Error;
use OCA\OpenRegister\Service\HoldOrder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * What an order carries, and that it cannot change afterwards.
 */
#[CoversClass(\OCA\OpenRegister\Service\HoldOrder::class)]
final class HoldOrderTest extends TestCase {

	/**
	 * A manual hold has a reason and no owning matter.
	 *
	 * @return void
	 */
	public function testManualHoldHasNoOwnerKey(): void {
		$order = new HoldOrder(reason: 'Court request');

		$this->assertSame(expected: 'Court request', actual: $order->reason);
		$this->assertNull(actual: $order->ownerKey);
	}//end testManualHoldHasNoOwnerKey()

	/**
	 * A matter places its own hold with its key.
	 *
	 * @return void
	 */
	public function testMatterHoldKeepsItsOwnerKey(): void {
		$order = new HoldOrder(reason: 'Litigation', ownerKey: 'matter-42');

		$this->assertSame(expected: 'Litigation', actual: $order->reason);
		$this->assertSame(expected: 'matter-42', actual: $order->ownerKey);
	}//end testMatterHoldKeepsItsOwnerKey()

	/**
	 * An order cannot be altered after it is built.
	 *
	 * @return void
	 */
	public function testOrderIsReadonly(): void {
		$order = new HoldOrder(reason: 'Litigation', ownerKey: 'matter-42');

		$this->expectException(exception: Error::class);
		// phpcs:ignore Generic.PHP.ForbiddenFunctions
		(function () use ($order): void {
			$order->reason = 'Changed';
		})();
	}//end testOrderIsReadonly()
}//end class
