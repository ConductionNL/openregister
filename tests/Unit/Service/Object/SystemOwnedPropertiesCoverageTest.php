<?php

/**
 * Tests for the system-owned property guard.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\WriteRuleRefusedException;
use OCA\OpenRegister\Service\Object\SystemOwnedProperties;
use PHPUnit\Framework\TestCase;

/**
 * SystemOwnedProperties names the flagged properties and refuses a client value that sets or changes one.
 */
final class SystemOwnedPropertiesCoverageTest extends TestCase {

	/**
	 * A schema with two system-owned properties and two that are not.
	 *
	 * @return Schema
	 */
	private static function schema(): Schema {
		$schema = new Schema();
		$schema->setProperties(
			[
				'title'      => ['type' => 'string'],
				'closedAt'   => ['type' => 'string', SystemOwnedProperties::KEYWORD => true],
				'reference'  => ['type' => 'string', SystemOwnedProperties::KEYWORD => 'yes'],
				'caseNumber' => ['type' => 'string', SystemOwnedProperties::KEYWORD => true],
			]
		);
		return $schema;
	}//end schema()

	/**
	 * Only a property whose keyword is exactly true is system-owned.
	 *
	 * @return void
	 */
	public function testOfNamesOnlyTheFlaggedProperties(): void {
		self::assertSame(expected: ['closedAt', 'caseNumber'], actual: (new SystemOwnedProperties())->of(schema: self::schema()));
		self::assertSame(expected: [], actual: (new SystemOwnedProperties())->of(schema: new Schema()));
	}//end testOfNamesOnlyTheFlaggedProperties()

	/**
	 * On create, a non-null value for a system-owned property is a violation; null and absent are not.
	 *
	 * @return void
	 */
	public function testCreateRefusesASetValue(): void {
		$violations = (new SystemOwnedProperties())->violations(
			schema: self::schema(),
			payload: ['title' => 'x', 'closedAt' => '2026-12-27', 'caseNumber' => null, 'reference' => 'r-1'],
			stored: null
		);

		self::assertCount(expectedCount: 1, haystack: $violations);
		self::assertSame(expected: 'closedAt', actual: $violations[0]['property']);
		self::assertSame(expected: WriteRuleRefusedException::RULE_SYSTEM_OWNED, actual: $violations[0]['rule']);
		self::assertStringContainsString(needle: "'closedAt' is system-owned", haystack: $violations[0]['message']);
	}//end testCreateRefusesASetValue()

	/**
	 * On update, sending the stored value back is fine; a changed or newly set value is refused.
	 *
	 * @return void
	 */
	public function testUpdateRefusesOnlyAChange(): void {
		$guard  = new SystemOwnedProperties();
		$stored = ['closedAt' => '2026-12-27', 'caseNumber' => 'Z-1'];

		self::assertSame(
			expected: [],
			actual: $guard->violations(schema: self::schema(), payload: ['closedAt' => '2026-12-27', 'title' => 'new'], stored: $stored)
		);

		$violations = $guard->violations(schema: self::schema(), payload: ['closedAt' => '2027-01-01', 'caseNumber' => 'Z-1'], stored: $stored);
		self::assertSame(expected: ['closedAt'], actual: array_column(array: $violations, column_key: 'property'));

		$fresh = $guard->violations(schema: self::schema(), payload: ['caseNumber' => 'Z-2'], stored: ['closedAt' => null]);
		self::assertSame(expected: ['caseNumber'], actual: array_column(array: $fresh, column_key: 'property'));
	}//end testUpdateRefusesOnlyAChange()
}//end class
