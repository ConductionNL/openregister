<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rules
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rules;

use OCA\OpenRegister\Service\Calculation\CalculationEvaluatorInterface;
use OCA\OpenRegister\Service\Rules\ExpressionDefaultEvaluation;
use OCA\OpenRegister\Service\Rules\ExpressionDefaultException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * An expression default either gives a value or refuses the create with the property named; it is never written empty.
 */
class ExpressionDefaultEvaluationTest extends TestCase {
	/**
	 * The value is evaluated over the object's data and returned as is.
	 *
	 * @return void
	 */
	public function testAValueIsReturnedAsEvaluatedOverTheData(): void {
		$evaluator = $this->createMock(originalClassName: CalculationEvaluatorInterface::class);
		$evaluator->expects($this->once())
			->method('evaluate')
			->with(['amount' => 10], ['*' => ['@amount', 2]])
			->willReturn(20);

		$value = (new ExpressionDefaultEvaluation(evaluator: $evaluator, data: ['amount' => 10]))
			->valueOf(name: 'total', expression: ['*' => ['@amount', 2]]);

		$this->assertSame(expected: 20, actual: $value);
	}//end testAValueIsReturnedAsEvaluatedOverTheData()

	/**
	 * A falsy value that is not null (0, false, empty string) is still a value.
	 *
	 * @return void
	 */
	public function testAFalsyValueIsStillAValue(): void {
		foreach ([0, false, ''] as $falsy) {
			$evaluator = $this->createMock(originalClassName: CalculationEvaluatorInterface::class);
			$evaluator->method('evaluate')->willReturn($falsy);

			$this->assertSame(expected: $falsy, actual: (new ExpressionDefaultEvaluation(evaluator: $evaluator, data: []))
				->valueOf(name: 'p', expression: 'x'));
		}
	}//end testAFalsyValueIsStillAValue()

	/**
	 * Nothing is refused with a 422 that names the property.
	 *
	 * @return void
	 */
	public function testNothingRefusesTheCreate(): void {
		$evaluator = $this->createMock(originalClassName: CalculationEvaluatorInterface::class);
		$evaluator->method('evaluate')->willReturn(null);

		try {
			(new ExpressionDefaultEvaluation(evaluator: $evaluator, data: []))->valueOf(name: 'dueDate', expression: 'x');
			$this->fail(message: 'An empty default must refuse the create.');
		} catch (ExpressionDefaultException $refusal) {
			$this->assertSame(expected: 'dueDate', actual: $refusal->getProperty());
			$this->assertSame(expected: 422, actual: $refusal->getCode());
			$this->assertStringContainsString(needle: 'evaluated to nothing', haystack: $refusal->getMessage());
			$this->assertStringContainsString(needle: 'not created', haystack: $refusal->getMessage());
		}
	}//end testNothingRefusesTheCreate()

	/**
	 * An evaluator failure is refused the same way, with its own message carried.
	 *
	 * @return void
	 */
	public function testAnEvaluatorFailureRefusesWithItsMessage(): void {
		$evaluator = $this->createMock(originalClassName: CalculationEvaluatorInterface::class);
		$evaluator->method('evaluate')->willThrowException(new RuntimeException(message: 'unknown operator "**"'));

		try {
			(new ExpressionDefaultEvaluation(evaluator: $evaluator, data: []))->valueOf(name: 'total', expression: 'x');
			$this->fail(message: 'A failing default must refuse the create.');
		} catch (ExpressionDefaultException $refusal) {
			$this->assertSame(expected: 'total', actual: $refusal->getProperty());
			$this->assertStringContainsString(needle: 'could not be evaluated: unknown operator "**"', haystack: $refusal->getMessage());
		}
	}//end testAnEvaluatorFailureRefusesWithItsMessage()
}//end class
