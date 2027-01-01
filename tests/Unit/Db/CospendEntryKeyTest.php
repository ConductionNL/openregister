<?php

/**
 * CospendEntryKeyTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\CospendEntryKey;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A Cospend entry key names a project entry, and a copy of it can carry a bill without changing the original.
 */
#[CoversClass(\OCA\OpenRegister\Db\CospendEntryKey::class)]
class CospendEntryKeyTest extends TestCase {

	public function testANewKeyHasNoBill(): void {
		$key = new CospendEntryKey(entryType: 'bill', projectId: 'household');

		$this->assertSame('bill', $key->entryType);
		$this->assertSame('household', $key->projectId);
		$this->assertNull($key->billId());
	}//end testANewKeyHasNoBill()

	public function testWithBillGivesACopyAndLeavesTheOriginal(): void {
		$key  = new CospendEntryKey(entryType: 'bill', projectId: 'household');
		$copy = $key->withBill(billId: 42);

		$this->assertNotSame($key, $copy);
		$this->assertSame(42, $copy->billId());
		$this->assertSame('household', $copy->projectId);
		$this->assertNull($key->billId());
	}//end testWithBillGivesACopyAndLeavesTheOriginal()
}//end class
