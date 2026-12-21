<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Schemas\RequiredWhenDeclaration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * What counts as "not given" for a conditionally required field: null, an
 * empty string and an empty list. Zero, false, whitespace and "0" are given.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
#[UsesClass(\OCA\OpenRegister\Service\Schemas\RequiredWhenComparison::class)]
#[CoversClass(RequiredWhenDeclaration::class)]
final class RequiredWhenEmptyValueTest extends TestCase {

	/**
	 * @return array<string, array{0: mixed}>
	 */
	public static function empties(): array {
		return [
			'null' => [null],
			'an empty string' => [''],
			'an empty list' => [[]],
		];
	}//end empties()

	#[DataProvider('empties')]
	public function testTheseAreEmpty(mixed $value): void {
		$this->assertTrue(RequiredWhenDeclaration::isEmpty(value: $value));
	}//end testTheseAreEmpty()

	/**
	 * @return array<string, array{0: mixed}>
	 */
	public static function given(): array {
		return [
			'zero' => [0],
			'zero as a float' => [0.0],
			'false' => [false],
			'the string zero' => ['0'],
			'a space' => [' '],
			'a newline' => ["\n"],
			'a list with a null' => [[null]],
			'a list with an empty string' => [['']],
			'an empty object' => [new stdClass()],
			'a word' => ['Jansen'],
		];
	}//end given()

	#[DataProvider('given')]
	public function testTheseAreGiven(mixed $value): void {
		$this->assertFalse(RequiredWhenDeclaration::isEmpty(value: $value));
	}//end testTheseAreGiven()
}//end class
