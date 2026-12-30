<?php

/**
 * The field name a `prop` operand reads.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Calculation
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

use OCA\OpenRegister\Service\Calculation\PropNameReading;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A `prop` operand names its field as a string or as the first entry of a list.
 *
 * @spec exclude Pins how a prop operand names its field; the evaluator goldens cover the scenarios.
 */
#[CoversClass(PropNameReading::class)]
final class PropNameReadingTest extends TestCase {

	/**
	 * Read the name through the trait's private method.
	 *
	 * @param mixed $args The `prop` operand.
	 *
	 * @return string
	 */
	private function read(mixed $args): string {
		$reader = new class {
			use PropNameReading;

			public function read(mixed $args): string {
				return $this->propName($args);
			}
		};

		return $reader->read($args);
	}//end read()

	/**
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function operands(): array {
		return [
			'a string is the name'             => ['price', 'price'],
			'a list names its first entry'     => [['price', 'ignored'], 'price'],
			'a numeric first entry is cast'    => [[42], '42'],
			'an empty list has no name'        => [[], ''],
			'a list with a null first entry'   => [[null], ''],
			'a number is not a name'           => [7, ''],
			'null is not a name'               => [null, ''],
			'a boolean is not a name'          => [true, ''],
		];
	}//end operands()

	#[DataProvider('operands')]
	public function testTheOperandNamesItsField(mixed $args, string $expected): void {
		$this->assertSame($expected, $this->read($args));
	}//end testTheOperandNamesItsField()
}//end class
