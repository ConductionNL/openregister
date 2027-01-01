<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

use OCA\OpenRegister\Service\Form\JourneyListItem;
use OCA\OpenRegister\Service\Form\JourneyRepeatItem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * One item of a repeating journey write carries its write, the list item and the first commit's ids unchanged.
 */
#[CoversClass(\OCA\OpenRegister\Service\Form\JourneyRepeatItem::class)]
#[CoversClass(\OCA\OpenRegister\Service\Form\JourneyListItem::class)]
final class JourneyRepeatItemTest extends TestCase {
	/**
	 * The repeat item keeps what it was built with, the list item its index and values.
	 *
	 * @return void
	 */
	public function testTheItemKeepsItsWriteListItemAndIds(): void {
		$item = new JourneyListItem(index: 2, values: ['product' => 'paspoort']);
		$repeat = new JourneyRepeatItem(
			name: 'products',
			write: ['schema' => 'product', 'repeat' => 'products'],
			item: $item,
			ids: ['bundle' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa']
		);

		$this->assertSame(expected: 'products', actual: $repeat->name);
		$this->assertSame(expected: ['schema' => 'product', 'repeat' => 'products'], actual: $repeat->write);
		$this->assertSame(expected: $item, actual: $repeat->item);
		$this->assertSame(expected: 2, actual: $repeat->item->index);
		$this->assertSame(expected: ['product' => 'paspoort'], actual: $repeat->item->values);
		$this->assertSame(expected: ['bundle' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'], actual: $repeat->ids);
	}//end testTheItemKeepsItsWriteListItemAndIds()
}//end class
