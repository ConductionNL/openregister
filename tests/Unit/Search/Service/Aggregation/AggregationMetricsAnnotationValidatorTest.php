<?php

/**
 * Tests for AggregationMetricsAnnotationValidator: a declared `metrics` list, checked entry by entry.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Aggregation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Aggregation;

use OCA\OpenRegister\Search\Service\Aggregation\AggregationMetricsAnnotationValidator;
use OCA\OpenRegister\Search\Service\Aggregation\MetricEntrySite;
use OCA\OpenRegister\Search\Service\Aggregation\MetricsDeclaration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AggregationMetricsAnnotationValidator::class)]
#[UsesClass(MetricsDeclaration::class)]
#[UsesClass(MetricEntrySite::class)]
class AggregationMetricsAnnotationValidatorTest extends TestCase {

	/**
	 * The error codes for a metrics list on a schema declaring `amount` and `status`.
	 *
	 * @param mixed $metrics The declared metrics.
	 *
	 * @return array<int, string>
	 */
	private function codes(mixed $metrics): array {
		$errors = (new AggregationMetricsAnnotationValidator())->validate(new MetricsDeclaration('totals', $metrics, ['amount', 'status']));

		return array_column($errors, 'code');
	}//end codes()

	public function testAWellFormedListHasNoErrors(): void {
		$this->assertSame(
			[],
			$this->codes(
				[
					['metric' => 'count'],
					['metric' => 'sum', 'field' => 'amount', 'as' => 'total', 'condition' => ['status' => 'paid']],
					['metric' => 'expression', 'expression' => 'total / 2', 'as' => 'half'],
				]
			)
		);
	}//end testAWellFormedListHasNoErrors()

	public function testAListThatIsNotANonEmptyListIsMalformed(): void {
		$this->assertSame(['aggregation-metrics-malformed'], $this->codes([]));
		$this->assertSame(['aggregation-metrics-malformed'], $this->codes('count'));
		$this->assertSame(['aggregation-metrics-malformed'], $this->codes(['a' => ['metric' => 'count']]));
	}//end testAListThatIsNotANonEmptyListIsMalformed()

	public function testEveryBadEntryIsReportedNotOnlyTheFirst(): void {
		$this->assertSame(
			['aggregation-metrics-entry-malformed', 'aggregation-metrics-bad-metric', 'aggregation-metrics-field-missing'],
			$this->codes(['count', ['metric' => 'median'], ['metric' => 'sum']])
		);
	}//end testEveryBadEntryIsReportedNotOnlyTheFirst()

	public function testAFieldMustBeDeclared(): void {
		$this->assertSame(['aggregation-metrics-field-not-in-schema'], $this->codes([['metric' => 'avg', 'field' => 'price']]));
	}//end testAFieldMustBeDeclared()

	public function testAnAliasAndAConditionAreChecked(): void {
		$this->assertSame(['aggregation-metrics-alias-malformed'], $this->codes([['metric' => 'count', 'as' => '']]));
		$this->assertSame(['aggregation-metrics-condition-malformed'], $this->codes([['metric' => 'count', 'condition' => 'status = paid']]));
		$this->assertSame(['aggregation-metrics-condition-not-in-schema'], $this->codes([['metric' => 'count', 'condition' => ['kind' => 'x']]]));
	}//end testAnAliasAndAConditionAreChecked()

	public function testADerivedMetricNeedsAnExpressionAndANameAndNoField(): void {
		$this->assertSame(['aggregation-metrics-expression-empty'], $this->codes([['metric' => 'expression', 'as' => 'x']]));
		$this->assertSame(['aggregation-metrics-expression-unnamed'], $this->codes([['metric' => 'expression', 'expression' => 'a + b']]));
		$this->assertSame(
			['aggregation-metrics-expression-has-field'],
			$this->codes([['metric' => 'expression', 'expression' => 'a + b', 'as' => 'x', 'field' => 'amount']])
		);
	}//end testADerivedMetricNeedsAnExpressionAndANameAndNoField()

	public function testAMessageNamesTheAggregationAndTheEntry(): void {
		$declaration = new MetricsDeclaration('totals', [['metric' => 'count'], ['metric' => 'sum']], []);
		$errors = (new AggregationMetricsAnnotationValidator())->validate($declaration);

		$this->assertStringStartsWith('Aggregation "totals" metrics[1] with metric "sum" requires a field.', $errors[0]['message']);
	}//end testAMessageNamesTheAggregationAndTheEntry()
}//end class
