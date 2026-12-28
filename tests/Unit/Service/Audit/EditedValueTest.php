<?php

/**
 * Tests for EditedValue: a value before and after an edit.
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

/**
 * A value before and after an edit, and the edit of one of its keys.
 *
 * @covers \OCA\OpenRegister\Service\Audit\EditedValue
 */
class EditedValueTest extends TestCase {

	/**
	 * The edit of one key reads the key on each side.
	 *
	 * @return void
	 */
	public function testAKeyIsReadOnEachSide(): void {
		$edit = new EditedValue(before: ['type' => 'string', 'title' => 'A'], after: ['type' => 'integer', 'title' => 'A']);

		$type = $edit->at(key: 'type');

		$this->assertSame(expected: 'string', actual: $type->before);
		$this->assertSame(expected: 'integer', actual: $type->after);
	}//end testAKeyIsReadOnEachSide()

	/**
	 * A key that one side lacks, or a side that is absent, reads as null there.
	 *
	 * @return void
	 */
	public function testAMissingKeyOrSideReadsAsNull(): void {
		$added = (new EditedValue(before: ['a' => 1], after: ['a' => 1, 'b' => 2]))->at(key: 'b');
		$this->assertNull(actual: $added->before);
		$this->assertSame(expected: 2, actual: $added->after);

		$fromNothing = (new EditedValue(before: null, after: ['b' => 2]))->at(key: 'b');
		$this->assertNull(actual: $fromNothing->before);
		$this->assertSame(expected: 2, actual: $fromNothing->after);
	}//end testAMissingKeyOrSideReadsAsNull()

	/**
	 * A stored null is kept as null, not mistaken for another value.
	 *
	 * @return void
	 */
	public function testANullValueStaysNull(): void {
		$edit = (new EditedValue(before: ['k' => null], after: ['k' => false]))->at(key: 'k');

		$this->assertNull(actual: $edit->before);
		$this->assertFalse(condition: $edit->after);
	}//end testANullValueStaysNull()
}//end class
