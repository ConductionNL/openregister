<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Kernel\Contracts\Core\CallerNotice;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteItem;
use PHPUnit\Framework\TestCase;

/**
 * An item tells whether its object's handover notifies the caller.
 *
 * @spec openspec/changes/flow-write-owner/specs/flow-object-write-node/spec.md
 */
final class ObjectWriteItemCallerNoticeTest extends TestCase {

	/**
	 * An object the run identity owned changes hands without telling the caller.
	 *
	 * @return void
	 */
	public function testAnObjectOfTheRunIdentitySkipsTheNotice(): void {
		$item = new ObjectWriteItem(item: ['json' => ['title' => 'A']], index: 0);
		$item->ownership->fromRunIdentity = true;

		$this->assertSame(CallerNotice::Skip, $item->callerNotice());
	}//end testAnObjectOfTheRunIdentitySkipsTheNotice()

	/**
	 * Any other object's previous owner is told.
	 *
	 * @return void
	 */
	public function testAnyOtherObjectSendsTheNotice(): void {
		$item = new ObjectWriteItem(item: ['json' => ['title' => 'A']], index: 0);

		$this->assertSame(CallerNotice::Send, $item->callerNotice());
	}//end testAnyOtherObjectSendsTheNotice()
}//end class
