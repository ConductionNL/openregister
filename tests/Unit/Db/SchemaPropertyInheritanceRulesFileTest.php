<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use Exception;
use OCA\OpenRegister\Db\SchemaPropertyInheritance;
use PHPUnit\Framework\TestCase;

/**
 * The relaxation rules SchemaPropertyInheritance reads from its JSON file.
 */
final class SchemaPropertyInheritanceRulesFileTest extends TestCase {
	/**
	 * The rules file holds the fixed-value messages and the bound relaxations the class used to keep as constants.
	 *
	 * @return void
	 */
	public function testTheRulesFileHoldsBothTables(): void {
		$file  = dirname(__DIR__, 3) . '/lib/Db/schema-property-relaxation-rules.json';
		$rules = json_decode((string) file_get_contents($file), true, 4, JSON_THROW_ON_ERROR);

		$this->assertSame(expected: ['format', 'pattern'], actual: array_keys($rules['fixedValueMessages']));
		$this->assertSame(
			expected: "Schema '%s': Property '%s' cannot change format from '%s' to '%s'",
			actual: $rules['fixedValueMessages']['format']
		);
		foreach (['minimum', 'minLength', 'minItems', 'minProperties'] as $bound) {
			$this->assertSame(expected: ['decreased', -1], actual: $rules['boundRelaxations'][$bound]);
		}

		foreach (['maximum', 'maxLength', 'maxItems', 'maxProperties'] as $bound) {
			$this->assertSame(expected: ['increased', 1], actual: $rules['boundRelaxations'][$bound]);
		}
	}//end testTheRulesFileHoldsBothTables()

	/**
	 * A changed pattern is refused with the message from the file.
	 *
	 * @return void
	 */
	public function testAChangedPatternIsRefusedWithTheFileMessage(): void {
		$this->expectException(exception: Exception::class);
		$this->expectExceptionMessage(message: "Schema 'child': Property 'code' pattern cannot be changed from '^a' to '^b'");

		$this->merge(parent: ['type' => 'string', 'pattern' => '^a'], child: ['type' => 'string', 'pattern' => '^b']);
	}//end testAChangedPatternIsRefusedWithTheFileMessage()

	/**
	 * A raised maximum is refused as a relaxation, a lowered one is accepted.
	 *
	 * @return void
	 */
	public function testARaisedMaximumIsRefused(): void {
		$this->merge(parent: ['type' => 'integer', 'maximum' => 10], child: ['type' => 'integer', 'maximum' => 5]);

		$this->expectException(exception: Exception::class);
		$this->expectExceptionMessage(message: "Schema 'child': Property 'code' maximum cannot be increased from 10 to 20 (relaxes constraint)");

		$this->merge(parent: ['type' => 'integer', 'maximum' => 10], child: ['type' => 'integer', 'maximum' => 20]);
	}//end testARaisedMaximumIsRefused()

	/**
	 * Merge one property `code` of a child schema over its parent's.
	 *
	 * @param array $parent The parent's property.
	 * @param array $child  The child's property.
	 *
	 * @return array The merged properties.
	 */
	private function merge(array $parent, array $child): array {
		return (new SchemaPropertyInheritance(schemaId: 'child'))->mergeProperties(
			parentProperties: ['code' => $parent],
			childProperties: ['code' => $child]
		);
	}//end merge()
}//end class
