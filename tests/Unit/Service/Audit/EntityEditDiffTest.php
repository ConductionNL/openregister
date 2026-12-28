<?php

/**
 * Tests for EntityEditDiff: the changed paths between two serialised entities.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-history-schema-and-settings-edits-audited/design.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use OCA\OpenRegister\Service\Audit\EntityEditDiff;
use PHPUnit\Framework\TestCase;

/**
 * The diff rule on its own: derived fields, properties per keyword, keyed fields per key, masking.
 *
 * @covers \OCA\OpenRegister\Service\Audit\EntityEditDiff
 * @uses   \OCA\OpenRegister\Service\Audit\EditedValue
 * @uses   \OCA\OpenRegister\Service\Audit\AuditedValue
 */
class EntityEditDiffTest extends TestCase {

	/**
	 * Derived fields are skipped, and a scalar compares loosely ("1" equals 1).
	 *
	 * @return void
	 */
	public function testDerivedFieldsAreSkippedAndScalarsCompareLoosely(): void {
		$diff = new EntityEditDiff();

		$unchanged = $diff->diff(
			old: ['updated' => '1', 'version' => '1.0.0', 'order' => '1'],
			new: ['updated' => '2', 'version' => '1.0.1', 'order' => 1]
		);
		$this->assertSame(expected: [], actual: $unchanged);
		$this->assertSame(
			expected: [['path' => 'title', 'old' => 'A', 'new' => 'B']],
			actual: $diff->diff(old: ['title' => 'A', 'created' => 'x'], new: ['title' => 'B', 'created' => 'y'])
		);
	}//end testDerivedFieldsAreSkippedAndScalarsCompareLoosely()

	/**
	 * Properties are compared per keyword; an added property is one entry.
	 *
	 * @return void
	 */
	public function testPropertiesAreComparedPerKeyword(): void {
		$fields = (new EntityEditDiff())->diff(
			old: ['properties' => ['a' => ['type' => 'string', 'title' => 'A']]],
			new: ['properties' => ['a' => ['type' => 'integer', 'title' => 'A'], 'b' => ['type' => 'string']]]
		);

		$this->assertSame(
			expected: [
				['path' => 'properties.a.type', 'old' => 'string', 'new' => 'integer'],
				['path' => 'properties.b', 'old' => null, 'new' => ['type' => 'string']],
			],
			actual: $fields
		);
	}//end testPropertiesAreComparedPerKeyword()

	/**
	 * A keyed field is compared per key, key order ignored, and a credential is masked on both sides.
	 *
	 * @return void
	 */
	public function testAKeyedFieldIsComparedPerKeyAndCredentialsAreMasked(): void {
		$fields = (new EntityEditDiff())->diff(
			old: ['configuration' => ['a' => 1, 'b' => ['x' => 1, 'y' => 2]], 'apiKey' => 'k1'],
			new: ['configuration' => ['b' => ['y' => 2, 'x' => 1], 'a' => 2], 'apiKey' => 'k2']
		);

		$this->assertSame(
			expected: [
				['path' => 'configuration.a', 'old' => 1, 'new' => 2],
				['path' => 'apiKey', 'old' => '********', 'new' => '********'],
			],
			actual: $fields
		);
	}//end testAKeyedFieldIsComparedPerKeyAndCredentialsAreMasked()
}//end class
