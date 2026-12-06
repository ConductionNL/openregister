<?php

/**
 * UnaryTestValueTest
 *
 * Direct tests of {@see \OCA\OpenRegister\Service\Dmn\UnaryTestValue}: equality
 * with a tolerance for numbers and dates, strict equality otherwise, and the
 * comparison operators of a DMN unary test.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Dmn;

use OCA\OpenRegister\Service\Dmn\DecisionEvaluationException;
use OCA\OpenRegister\Service\Dmn\UnaryTestValue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Equality and comparison of one unary-test value.
 */
final class UnaryTestValueTest extends TestCase {

	/**
	 * Numbers and dates are equal within 1e-9; other types only when identical.
	 *
	 * @return void
	 */
	public function testEquals(): void {
		$this->assertTrue((new UnaryTestValue(value: 0.1 + 0.2, type: 'number'))->equals(coerced: 0.3));
		$this->assertTrue((new UnaryTestValue(value: '5', type: 'number'))->equals(coerced: 5));
		$this->assertFalse((new UnaryTestValue(value: 5, type: 'number'))->equals(coerced: 5.001));
		$this->assertTrue((new UnaryTestValue(value: 1767225600, type: 'date'))->equals(coerced: 1767225600.0));
		$this->assertTrue((new UnaryTestValue(value: 'ja', type: 'string'))->equals(coerced: 'ja'));
		$this->assertFalse((new UnaryTestValue(value: '5', type: 'string'))->equals(coerced: 5), 'strings compare strictly');
		$this->assertFalse((new UnaryTestValue(value: true, type: 'boolean'))->equals(coerced: 1));
	}//end testEquals()

	/**
	 * Each operator against an input of 10.
	 *
	 * @return array<string, array{string, int, bool}> Operator, value, expected.
	 */
	public static function comparisons(): array {
		return [
			'< holds' => ['<', 5, true],
			'< at the bound' => ['<', 10, false],
			'<= at the bound' => ['<=', 10, true],
			'> holds' => ['>', 15, true],
			'> at the bound' => ['>', 10, false],
			'>= at the bound' => ['>=', 10, true],
			'= equal' => ['=', 10, true],
			'= different' => ['=', 11, false],
			'!= different' => ['!=', 11, true],
			'!= equal' => ['!=', 10, false],
		];
	}//end comparisons()

	/**
	 * The value is the left-hand side: `value <op> input`.
	 *
	 * @param string $operator The operator.
	 * @param int    $value    The test's value.
	 * @param bool   $expected Whether the test holds for 10.
	 *
	 * @return void
	 */
	#[DataProvider('comparisons')]
	public function testCompare(string $operator, int $value, bool $expected): void {
		$this->assertSame($expected, (new UnaryTestValue(value: $value, type: 'number'))->compare(operator: $operator, coerced: 10));
	}//end testCompare()

	/**
	 * An unknown operator is an invalid expression naming the operator.
	 *
	 * @return void
	 */
	public function testUnknownOperatorIsRefused(): void {
		try {
			(new UnaryTestValue(value: 1, type: 'number'))->compare(operator: '<>', coerced: 1);
			$this->fail('An unknown operator must be refused.');
		} catch (DecisionEvaluationException $exception) {
			$this->assertSame('invalid_expression', $exception->getErrorCode());
			$this->assertSame(['reason' => 'unknown_operator', 'operator' => '<>'], $exception->getDetails());
		}
	}//end testUnknownOperatorIsRefused()
}//end class
