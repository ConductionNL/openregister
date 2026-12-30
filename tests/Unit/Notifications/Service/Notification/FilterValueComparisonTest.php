<?php

/**
 * Direct tests of FilterValueComparison: declared types, the type a bare filter value stands for, and
 * type-aware equality for numbers, booleans and text.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Notifications\Service\Notification\FilterValueComparison;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\FilterValueComparison::class)]
final class FilterValueComparisonTest extends TestCase {

	/**
	 * Only properties that declare a string `type` are listed.
	 *
	 * @return void
	 */
	public function testDeclaredTypesKeepOnlyStringTypes(): void {
		$this->assertSame(
			['amount' => 'number', '7' => 'string'],
			(new FilterValueComparison())->declaredTypes(
				[
					'amount' => ['type' => 'number'],
					'tags'   => ['type' => ['string', 'null']],
					'loose'  => 'string',
					'none'   => [],
					7        => ['type' => 'string'],
				]
			)
		);
	}

	/**
	 * A bare filter value stands for boolean, number or string.
	 *
	 * @return void
	 */
	public function testTypeOfABareValue(): void {
		$comparison = new FilterValueComparison();

		$this->assertSame('boolean', $comparison->typeOf(false));
		$this->assertSame('number', $comparison->typeOf(3));
		$this->assertSame('number', $comparison->typeOf(2.5));
		$this->assertSame('string', $comparison->typeOf('3'));
		$this->assertSame('string', $comparison->typeOf(null));
	}

	/**
	 * The comparison cases: actual, expected, type, outcome.
	 *
	 * @return array<string, array{mixed, mixed, string, bool}>
	 */
	public static function cases(): array {
		return [
			'numbers equal as numbers'       => ['3.0', 3, 'number', true],
			'integers differ'                => ['4', 3, 'integer', false],
			'non-numeric number falls to text' => ['abc', 'abc', 'number', true],
			'boolean true spellings'         => [' TRUE ', '1', 'boolean', true],
			'boolean false spellings'        => ['false', 0, 'boolean', true],
			'boolean false vs true'          => [false, 'true', 'boolean', false],
			'text false vs text true'        => ['false', 'true', 'boolean', false],
			'unreadable boolean falls to text' => ['yes', 'yes', 'boolean', true],
			'array boolean falls to text'    => [['x'], '', 'boolean', true],
			'text differs'                   => ['open', 'closed', 'string', false],
			'null is empty text'             => [null, '', 'string', true],
		];
	}

	/**
	 * Two values compare equal exactly as their type says.
	 *
	 * @param mixed  $actual   The object's value.
	 * @param mixed  $expected The filter's value.
	 * @param string $type     The type.
	 * @param bool   $same     The expected outcome.
	 *
	 * @return void
	 */
	#[DataProvider('cases')]
	public function testSame(mixed $actual, mixed $expected, string $type, bool $same): void {
		$this->assertSame($same, (new FilterValueComparison())->same(['actual' => $actual, 'type' => $type], $expected));
	}
}//end class
