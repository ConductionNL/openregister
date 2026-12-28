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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The constraint rules SchemaPropertyInheritance reads from
 * schema-property-constraint-rules.json: every fixed-value constraint has a
 * four-placeholder message, and every bound relaxes in the direction its name says.
 */
#[CoversClass(SchemaPropertyInheritance::class)]
class SchemaPropertyConstraintRulesFileTest extends TestCase {

	/**
	 * @return array<string, array<string, mixed>>
	 */
	private function rules(): array {
		return (new ReflectionMethod(SchemaPropertyInheritance::class, 'constraintRules'))->invoke(null);
	}

	public function testEveryFixedValueConstraintHasAFourPlaceholderMessage(): void {
		$messages = $this->rules()['fixedValueMessages'];

		$this->assertSame(['format', 'pattern'], array_keys($messages));
		foreach ($messages as $constraint => $message) {
			$this->assertSame(4, substr_count($message, '%s'), $constraint);
		}
	}

	public function testEveryBoundRelaxesInTheDirectionItsNameSays(): void {
		$bounds = $this->rules()['boundRelaxations'];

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
