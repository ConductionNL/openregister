<?php

/**
 * Direct test of the rules an aggregation query must meet before it runs.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Aggregation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Aggregation;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQueryRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins every rule in AggregationQueryRules, accepted and refused.
 */
class AggregationQueryRulesTest extends TestCase {

	/**
	 * Calls that must pass.
	 *
	 * @return array<string, array{callable}>
	 */
	public static function accepted(): array {
		$bucket = ['field' => 'created', 'start' => '2026-01-01', 'end' => '2026-12-31', 'gap' => 'month'];

		return [
			'count without a field' => [static fn () => AggregationQueryRules::assertValidMetric('count', null)],
			'sum with a field' => [static fn () => AggregationQueryRules::assertValidMetric('sum', 'amount')],
			'count_distinct with a field' => [static fn () => AggregationQueryRules::assertValidMetric('count_distinct', 'lessonSlug')],
			'no metrics list' => [static fn () => AggregationQueryRules::assertValidMetricsList(null, true)],
			'a metrics list' => [static fn () => AggregationQueryRules::assertValidMetricsList([['metric' => 'count'], ['metric' => 'avg', 'field' => 'x']], false)],
			'no groupBy' => [static fn () => AggregationQueryRules::assertValidGroupBy(null)],
			'groupBy list' => [static fn () => AggregationQueryRules::assertValidGroupBy(['status', 'type'])],
			'groupBy field' => [static fn () => AggregationQueryRules::assertValidGroupBy(['field' => 'status'])],
			'groupBy fields' => [static fn () => AggregationQueryRules::assertValidGroupBy(['fields' => ['status', 'type']])],
			'no dateBucket' => [static fn () => AggregationQueryRules::assertValidTimeBucketing(null, true)],
			'a dateBucket' => [static fn () => AggregationQueryRules::assertValidTimeBucketing($bucket, false)],
			'cumulative over time' => [static fn () => AggregationQueryRules::assertCumulativeIsTimeBucketed(true, true)],
			'not cumulative' => [static fn () => AggregationQueryRules::assertCumulativeIsTimeBucketed(false, false)],
		];
	}//end accepted()

	/**
	 * A valid query part passes without a refusal.
	 *
	 * @param callable $call The rule call.
	 *
	 * @return void
	 */
	#[DataProvider('accepted')]
	public function testAccepted(callable $call): void {
		$call();
		$this->addToAssertionCount(1);
	}//end testAccepted()

	/**
	 * Calls that must be refused, with the start of their message.
	 *
	 * @return array<string, array{callable, string}>
	 */
	public static function refused(): array {
		$bucket = ['field' => 'created', 'start' => '2026-01-01', 'end' => '2026-12-31', 'gap' => 'month'];

		return [
			'unknown metric' => [static fn () => AggregationQueryRules::assertValidMetric('median', 'x'), 'aggregation metric MUST be one of: count, sum, avg, min, max, count_distinct (got: median)'],
			'metric is case-sensitive' => [static fn () => AggregationQueryRules::assertValidMetric('SUM', 'x'), 'aggregation metric MUST be one of'],
			'sum without a field' => [static fn () => AggregationQueryRules::assertValidMetric('sum', null), 'aggregation metric "sum" MUST specify a field'],
			'max with an empty field' => [static fn () => AggregationQueryRules::assertValidMetric('max', ''), 'aggregation metric "max" MUST specify a field'],
			'empty metrics list' => [static fn () => AggregationQueryRules::assertValidMetricsList([], false), 'metrics list, when supplied, MUST NOT be empty'],
			'metrics entry not an array' => [static fn () => AggregationQueryRules::assertValidMetricsList(['count'], false), 'each metrics entry MUST be an array'],
			'metrics entry without metric' => [static fn () => AggregationQueryRules::assertValidMetricsList([['field' => 'x']], false), 'each metrics entry MUST be an array'],
			'count_distinct needs a field' => [static fn () => AggregationQueryRules::assertValidMetric('count_distinct', null), 'aggregation metric "count_distinct" MUST specify a field'],
			'metrics entry unknown' => [static fn () => AggregationQueryRules::assertValidMetricsList([['metric' => 'p95']], false), 'metrics entry has an invalid metric "p95"'],
			'metrics entry needs a field' => [static fn () => AggregationQueryRules::assertValidMetricsList([['metric' => 'avg']], false), 'metrics entry "avg" MUST specify a field'],
			'metrics list over time' => [static fn () => AggregationQueryRules::assertValidMetricsList([['metric' => 'count']], true), 'a multi-metric `metrics` list MUST NOT be combined'],
			'groupBy empty' => [static fn () => AggregationQueryRules::assertValidGroupBy([]), 'groupBy MUST include a non-empty `field` or a non-empty `fields` list'],
			'groupBy without field' => [static fn () => AggregationQueryRules::assertValidGroupBy(['other' => 'x']), 'groupBy MUST include a non-empty `field` or a non-empty `fields` list'],
			'groupBy empty field' => [static fn () => AggregationQueryRules::assertValidGroupBy(['field' => '']), 'groupBy MUST include a non-empty `field`; every group field MUST be a non-empty string'],
			'groupBy non-text field' => [static fn () => AggregationQueryRules::assertValidGroupBy(['fields' => ['status', 3]]), 'groupBy MUST include a non-empty `field`; every group field MUST be a non-empty string'],
			'groupBy duplicate' => [static fn () => AggregationQueryRules::assertValidGroupBy(['status', 'status']), 'groupBy fields MUST be distinct'],
			'dateBucket missing gap' => [static fn () => AggregationQueryRules::assertValidTimeBucketing(array_diff_key($bucket, ['gap' => true]), false), 'dateBucket MUST include non-empty'],
			'dateBucket empty start' => [static fn () => AggregationQueryRules::assertValidTimeBucketing(['start' => ''] + $bucket, false), 'dateBucket MUST include non-empty'],
			'dateBucket unknown gap' => [static fn () => AggregationQueryRules::assertValidTimeBucketing(['gap' => 'fortnight'] + $bucket, false), 'dateBucket gap MUST be one of'],
			'dateBucket with groupBy' => [static fn () => AggregationQueryRules::assertValidTimeBucketing($bucket, true), 'groupBy and dateBucket MUST NOT be combined'],
			'cumulative without time' => [static fn () => AggregationQueryRules::assertCumulativeIsTimeBucketed(true, false), 'cumulative MUST only be combined with a dateBucket'],
		];
	}//end refused()

	/**
	 * An invalid query part is refused with its own message.
	 *
	 * @param callable $call    The rule call.
	 * @param string   $message The start of the refusal.
	 *
	 * @return void
	 */
	#[DataProvider('refused')]
	public function testRefused(callable $call, string $message): void {
		try {
			$call();
			$this->fail('accepted');
		} catch (InvalidArgumentException $e) {
			$this->assertStringStartsWith($message, $e->getMessage());
		}
	}//end testRefused()
}//end class
