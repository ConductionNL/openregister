<?php

/**
 * Unit tests for ReportMetricGroups: one expression evaluated per group.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportMetricExpression;
use OCA\OpenRegister\Search\Service\Reporting\ReportMetricGroups;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(ReportMetricGroups::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportMetricExpression::class)]
class ReportMetricGroupsTest extends TestCase {

	/**
	 * A grouped runner that answers from a table and records every call it gets.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $answers The groups to answer, by metric.
	 * @param array<int, array<int, mixed>>                   $calls   Receives each call's arguments.
	 *
	 * @return \Closure
	 */
	private function runner(array $answers, array &$calls): \Closure {
		return static function (string $metric, ?string $field, array $extra, string $groupBy) use ($answers, &$calls): array {
			$calls[] = [$metric, $field, $extra, $groupBy];
			return ($answers[$metric] ?? []);
		};
	}//end runner()

	/**
	 * Each group gets the expression's value, from the runner's value per key.
	 *
	 * @return void
	 */
	public function testTheExpressionIsEvaluatedOncePerGroup(): void {
		$calls  = [];
		$groups = new ReportMetricGroups(
			run: $this->runner(
				answers: [
					'sum'   => [['key' => 'open', 'value' => 30], ['key' => 'closed', 'value' => 10]],
					'count' => [['key' => 'open', 'count' => 3], ['key' => 'closed', 'count' => 5]],
				],
				calls: $calls
			),
			groupBy: 'status'
		);

		$values = $groups->values(expression: new ReportMetricExpression(expression: 'SUM(days) / COUNT(*)'), decimals: 1);

		$this->assertSame(expected: [['key' => 'open', 'value' => 10.0], ['key' => 'closed', 'value' => 2.0]], actual: $values);
	}//end testTheExpressionIsEvaluatedOncePerGroup()

	/**
	 * Every aggregation runs once, grouped by the configured field, even when the expression repeats it.
	 *
	 * @return void
	 */
	public function testAnAggregationIsRunOnceAndGroupedByTheField(): void {
		$calls  = [];
		$groups = new ReportMetricGroups(
			run: $this->runner(answers: ['count' => [['key' => 'a', 'count' => 4]]], calls: $calls),
			groupBy: 'category'
		);

		$values = $groups->values(expression: new ReportMetricExpression(expression: 'COUNT(*) + COUNT(*)'), decimals: 0);

		$this->assertSame(expected: [['key' => 'a', 'value' => 8.0]], actual: $values);
		$this->assertCount(expectedCount: 1, haystack: $calls);
		$this->assertSame(expected: 'count', actual: $calls[0][0]);
		$this->assertSame(expected: 'category', actual: $calls[0][3]);
	}//end testAnAggregationIsRunOnceAndGroupedByTheField()

	/**
	 * A group an aggregation did not answer counts as 0 for that aggregation.
	 *
	 * @return void
	 */
	public function testAGroupMissingFromOneAggregationReadsAsZero(): void {
		$calls  = [];
		$groups = new ReportMetricGroups(
			run: $this->runner(
				answers: [
					'sum'   => [['key' => 'x', 'value' => 9]],
					'count' => [['key' => 'x', 'count' => 3], ['key' => 'y', 'count' => 2]],
				],
				calls: $calls
			),
			groupBy: 'kind'
		);

		$values = $groups->values(expression: new ReportMetricExpression(expression: 'SUM(amount) + COUNT(*)'), decimals: 0);

		$this->assertSame(expected: [['key' => 'x', 'value' => 12.0], ['key' => 'y', 'value' => 2.0]], actual: $values);
	}//end testAGroupMissingFromOneAggregationReadsAsZero()

	/**
	 * A runner answer that is not a list of groups gives no groups at all.
	 *
	 * @return void
	 */
	public function testAnUnusableAnswerGivesNoGroups(): void {
		$groups = new ReportMetricGroups(run: static fn (): string => 'nothing', groupBy: 'kind');

		$this->assertSame(expected: [], actual: $groups->values(expression: new ReportMetricExpression(expression: 'COUNT(*)'), decimals: 2));
	}//end testAnUnusableAnswerGivesNoGroups()

	/**
	 * The values are rounded to the asked decimals.
	 *
	 * @return void
	 */
	public function testTheValuesAreRoundedToTheDecimals(): void {
		$calls  = [];
		$groups = new ReportMetricGroups(
			run: $this->runner(
				answers: [
					'sum'   => [['key' => 'a', 'value' => 10]],
					'count' => [['key' => 'a', 'count' => 3]],
				],
				calls: $calls
			),
			groupBy: 'kind'
		);

		$expression = new ReportMetricExpression(expression: 'SUM(amount) / COUNT(*)');

		$this->assertSame(expected: [['key' => 'a', 'value' => 3.33]], actual: $groups->values(expression: $expression, decimals: 2));
		$this->assertSame(expected: [['key' => 'a', 'value' => 3.0]], actual: $groups->values(expression: $expression, decimals: 0));
	}//end testTheValuesAreRoundedToTheDecimals()

	/**
	 * Calls that have no grouped form are refused, naming the call.
	 *
	 * @param string $expression The expression with an ungrouped call.
	 * @param string $name       The call's name in the message.
	 *
	 * @return void
	 */
	#[DataProvider('ungroupedExpressions')]
	public function testACallWithoutAGroupedFormIsRefused(string $expression, string $name): void {
		$groups = new ReportMetricGroups(run: static fn (): array => [], groupBy: 'kind');

		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: $name.' cannot be grouped; leave out groupBy');

		$groups->values(expression: new ReportMetricExpression(expression: $expression), decimals: 0);
	}//end testACallWithoutAGroupedFormIsRefused()

	/**
	 * Expressions that use a call with no grouped form.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function ungroupedExpressions(): array {
		return [
			'sumproduct' => ['SUMPRODUCT(position, impressions) / SUM(impressions)', 'SUMPRODUCT'],
		];
	}//end ungroupedExpressions()
}//end class
