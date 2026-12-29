<?php

/**
 * An edited value reads its keys and entries on both sides.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-history-schema-and-settings-edits-audited/design.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use OCA\OpenRegister\Service\Audit\EditedValue;
use PHPUnit\Framework\TestCase;

final class EditedValueTest extends TestCase {

	public function testKeysListBeforeFirstThenNewOnesOnce(): void {
		$value = new EditedValue(before: ['a' => 1, 'b' => 2], after: ['b' => 3, 'c' => 4]);

		$this->assertSame(['a', 'b', 'c'], $value->keys());
	}

	public function testASideThatIsNotAnArrayHasNoKeys(): void {
		$this->assertSame(['x'], (new EditedValue(before: null, after: ['x' => 1]))->keys());
		$this->assertSame([], (new EditedValue(before: 'text', after: 5))->keys());
	}

	public function testAtReadsBothSidesAndNullWhereAbsent(): void {
		$entry = (new EditedValue(before: ['a' => 1], after: ['b' => 2]))->at(key: 'a');

		$this->assertSame(1, $entry->before);
		$this->assertNull($entry->after);
	}

	public function testAtOnAScalarSideIsNull(): void {
		$entry = (new EditedValue(before: 'text', after: ['a' => 'x']))->at(key: 'a');

		$this->assertNull($entry->before);
		$this->assertSame('x', $entry->after);
	}

	public function testBothMapsOnlyWhenNeitherSideIsAListOrScalar(): void {
		$this->assertTrue((new EditedValue(before: [], after: ['a' => 1]))->bothMaps());
		$this->assertFalse((new EditedValue(before: ['a' => 1], after: [1, 2]))->bothMaps());
		$this->assertFalse((new EditedValue(before: null, after: ['a' => 1]))->bothMaps());
	}
}
