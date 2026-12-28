<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\SchemaPropertyInheritance;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The field tables SchemaPropertyInheritance reads from schema-property-inheritance.json:
 * the metadata and validation fields keep their entries and do not overlap, every
 * fixed-value constraint has a four-placeholder message, and every bound relaxes
 * in the direction its name says.
 */
class SchemaPropertyInheritanceTablesFileTest extends TestCase {

	/**
	 * @return array<string, array<int|string, mixed>>
	 */
	private function tables(): array {
		return (new ReflectionMethod(SchemaPropertyInheritance::class, 'tables'))->invoke(null);
	}

	public function testTheFieldListsKeepTheirEntriesAndDoNotOverlap(): void {
		$tables = $this->tables();

		$this->assertCount(20, $tables['metadataFields']);
		$this->assertCount(24, $tables['validationFields']);
		$this->assertContains('ui:options', $tables['metadataFields']);
		$this->assertContains('additionalProperties', $tables['validationFields']);
		$this->assertSame([], array_intersect($tables['metadataFields'], $tables['validationFields']));
	}

	public function testEveryFixedValueConstraintHasAFourPlaceholderMessage(): void {
		$messages = $this->tables()['fixedValueMessages'];

		$this->assertSame(['format', 'pattern'], array_keys($messages));
		foreach ($messages as $constraint => $message) {
			$this->assertSame(4, substr_count($message, '%s'), $constraint);
		}
	}

	public function testEveryBoundRelaxesInTheDirectionItsNameSays(): void {
		$bounds = $this->tables()['boundRelaxations'];

		$this->assertCount(8, $bounds);
		foreach ($bounds as $bound => [$direction, $sign]) {
			$expected = ['increased', 1];
			if (str_starts_with($bound, 'min') === true) {
				$expected = ['decreased', -1];
			}

			$this->assertSame($expected, [$direction, $sign], $bound);
		}
	}
}//end class
