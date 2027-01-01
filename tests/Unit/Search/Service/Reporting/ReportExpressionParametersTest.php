<?php

/**
 * Tests that number parameters of a report template are written into its
 * metric expressions, and that other parameters are refused there.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportExpressionParameters;
use OCA\OpenRegister\Search\Service\Reporting\ReportParameters;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportExpressionParameters::class)]
#[CoversClass(ReportParameters::class)]
final class ReportExpressionParametersTest extends TestCase {

	/**
	 * A loyalty template: a liability metric that multiplies outstanding points by a point value.
	 *
	 * @param array<string, mixed> $pointValue The declaration of `pointValue`.
	 *
	 * @return array<string, mixed>
	 */
	private function template(array $pointValue = ['name' => 'pointValue', 'type' => 'number', 'required' => true]): array {
		return [
			'parameters' => [$pointValue, ['name' => 'label', 'type' => 'string', 'default' => 'x']],
			'sections'   => [
				[
					'type'    => 'grouped',
					'metrics' => [
						['metric' => 'sum', 'field' => 'points'],
						['label' => 'Liability', 'expression' => 'SUM(points) * $param.pointValue'],
					],
				],
				['type' => 'expression', 'expression' => '$param.pointValue * 100 + COUNT(*)'],
			],
		];
	}//end template()

	/**
	 * A bound number lands in every expression that names it, as a decimal literal.
	 *
	 * @return void
	 */
	public function testANumberParameterIsWrittenIntoTheMetricExpressions(): void {
		$bound = (new ReportParameters())->bind(template: $this->template(), values: ['pointValue' => '0.05']);

		$this->assertSame(expected: 'SUM(points) * 0.05', actual: $bound['sections'][0]['metrics'][1]['expression']);
		$this->assertSame(expected: '0.05 * 100 + COUNT(*)', actual: $bound['sections'][1]['expression']);
		$this->assertSame(expected: ['metric' => 'sum', 'field' => 'points'], actual: $bound['sections'][0]['metrics'][0]);
	}//end testANumberParameterIsWrittenIntoTheMetricExpressions()

	/**
	 * Whole numbers have no decimals, and an integer parameter is accepted too.
	 *
	 * @return void
	 */
	public function testAWholeNumberIsWrittenWithoutDecimals(): void {
		$expressions = new ReportExpressionParameters(
			declared: ['n' => ['name' => 'n', 'type' => 'integer'], 'f' => ['name' => 'f', 'type' => 'number']],
			bound: ['n' => 12, 'f' => 2.0]
		);

		$this->assertSame(expected: 'SUM(x) / 12 - 2', actual: $expressions->expression(expression: 'SUM(x) / $param.n - $param.f'));
	}//end testAWholeNumberIsWrittenWithoutDecimals()

	/**
	 * A required number parameter without a value fails binding as a missing filter parameter does.
	 *
	 * @return void
	 */
	public function testAMissingRequiredNumberFailsBinding(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'Parameter `pointValue` is required.');

		(new ReportParameters())->bind(template: $this->template(), values: []);
	}//end testAMissingRequiredNumberFailsBinding()

	/**
	 * A string parameter named in an expression is refused with its name.
	 *
	 * @return void
	 */
	public function testAStringParameterInAnExpressionIsRefused(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'Parameter `pointValue` is used in an expression but is not a number.');

		(new ReportParameters())->bind(
			template: $this->template(pointValue: ['name' => 'pointValue', 'type' => 'string', 'default' => 'a']),
			values: []
		);
	}//end testAStringParameterInAnExpressionIsRefused()

	/**
	 * An expression that names an undeclared parameter is refused with its name.
	 *
	 * @return void
	 */
	public function testAnUndeclaredParameterInAnExpressionIsRefused(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'Parameter `rate` is used in an expression but not declared.');

		(new ReportExpressionParameters(declared: [], bound: []))->expression(expression: 'SUM(x) * $param.rate');
	}//end testAnUndeclaredParameterInAnExpressionIsRefused()
}//end class
