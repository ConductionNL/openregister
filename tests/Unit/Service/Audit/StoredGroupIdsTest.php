<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Audit\StoredGroupIds;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A stored JSON list names the groups that may see read events.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-read-entries-are-shown-only-to-the-groups-named-for-them
 */
#[CoversClass(StoredGroupIds::class)]
class StoredGroupIdsTest extends TestCase {

	public function testTheNonEmptyStringsOfTheListAreKept(): void {
		$ids = new StoredGroupIds();
		$this->assertSame(['admin', 'auditors'], $ids->parse('["admin","auditors"]'));
		$this->assertSame(['admin', 'x'], $ids->parse('["admin","",null,3,["nested"],"x"]'));
		$this->assertSame(['a', 'b'], $ids->parse('{"first":"a","second":"b"}'));
	}//end testTheNonEmptyStringsOfTheListAreKept()

	public function testAValueThatIsNotAListNamesNoGroup(): void {
		$ids = new StoredGroupIds();
		foreach (['', 'admin', '"admin"', '3', 'null', '{broken'] as $raw) {
			$this->assertSame([], $ids->parse($raw), $raw);
		}
	}//end testAValueThatIsNotAListNamesNoGroup()
}//end class
