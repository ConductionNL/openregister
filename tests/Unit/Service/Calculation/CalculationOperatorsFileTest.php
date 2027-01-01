<?php

/**
 * Tests for CalculationEvaluator::operators(): the operator catalogue as read from calculation-operators.json.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Calculation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\TestCase;

#[CoversMethod(\OCA\OpenRegister\Service\Calculation\CalculationEvaluator::class, 'operators')]
class CalculationOperatorsFileTest extends TestCase {

	/**
	 * Every operator carries the five fields the catalogue publishes, in order.
	 *
	 * @return void
	 */
	public function testEveryOperatorIsDescribed(): void {
		$operators = CalculationEvaluator::operators();

		self::assertGreaterThanOrEqual(40, count($operators));
		self::assertArrayHasKey('prop', $operators);
		self::assertSame('reference', $operators['prop']['category']);
		foreach ($operators as $op => $descriptor) {
			self::assertSame(['category', 'arity', 'operands', 'result', 'description'], array_keys($descriptor), (string) $op);
			self::assertTrue(array_is_list($descriptor['operands']), (string) $op);
			self::assertNotSame('', $descriptor['description'], (string) $op);
		}
	}//end testEveryOperatorIsDescribed()

	/**
	 * Every arithmetic alias names an operator the catalogue holds.
	 *
	 * @return void
	 */
	public function testEveryAliasPointsIntoTheCatalogue(): void {
		foreach (CalculationEvaluator::ARITHMETIC_ALIASES as $word => $symbol) {
			self::assertArrayHasKey($symbol, CalculationEvaluator::operators(), $word);
			self::assertArrayHasKey($word, CalculationEvaluator::operators(), $word);
		}
	}//end testEveryAliasPointsIntoTheCatalogue()
}//end class
