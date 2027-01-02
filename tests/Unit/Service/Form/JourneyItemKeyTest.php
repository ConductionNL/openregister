<?php

/**
 * JourneyItemKey: a journey write's name and the item a stamp is for.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Form\JourneyItemKey;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Form\JourneyItemKey
 */
final class JourneyItemKeyTest extends TestCase {

	/**
	 * A repeating write's item is its index, the first one included.
	 *
	 * @return void
	 */
	public function testAnItemIsItsIndex(): void {
		$this->assertSame('0', (new JourneyItemKey(name: 'line', index: 0))->item());
		$this->assertSame('7', (new JourneyItemKey(name: 'line', index: 7))->item());
	}//end testAnItemIsItsIndex()

	/**
	 * A write that does not repeat has no index and is stamped as `once`.
	 *
	 * @return void
	 */
	public function testAWriteWithoutAnIndexIsOnce(): void {
		$key = new JourneyItemKey(name: 'applicant');

		$this->assertSame('applicant', $key->name);
		$this->assertNull($key->index);
		$this->assertSame('once', $key->item());
	}//end testAWriteWithoutAnIndexIsOnce()
}//end class
