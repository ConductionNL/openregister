<?php

/**
 * Unit tests for ObjectWriteItemOwner.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Kernel\Contracts\Core\CallerNotice;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteItem;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteItemOwner;
use PHPUnit\Framework\TestCase;

/**
 * A new item asks for no owner, and what its owner did is kept on the item.
 */
class ObjectWriteItemOwnerTest extends TestCase {

	/**
	 * A fresh owner record names nobody and moved nothing.
	 *
	 * @return void
	 */
	public function testAFreshOwnerRecordIsEmpty(): void {
		$owner = new ObjectWriteItemOwner();

		$this->assertNull($owner->uid);
		$this->assertFalse($owner->changed);
		$this->assertNull($owner->unresolved);
		$this->assertFalse($owner->fromRunIdentity);
	}//end testAFreshOwnerRecordIsEmpty()

	/**
	 * Every item gets its own owner record, and the item's caller notice reads it.
	 *
	 * @return void
	 */
	public function testEachItemHasItsOwnOwnerRecord(): void {
		$first  = new ObjectWriteItem(item: [], index: 0);
		$second = new ObjectWriteItem(item: [], index: 1);

		$first->ownership->uid = 'anna';
		$first->ownership->fromRunIdentity = true;

		$this->assertNotSame($first->ownership, $second->ownership);
		$this->assertNull($second->ownership->uid);
		$this->assertSame(CallerNotice::Skip, $first->callerNotice());
		$this->assertSame(CallerNotice::Send, $second->callerNotice());
	}//end testEachItemHasItsOwnOwnerRecord()
}//end class
