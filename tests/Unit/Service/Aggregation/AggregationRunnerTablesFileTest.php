<?php

/**
 * The fixed tables AggregationRunner reads from aggregation-runner-tables.json.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Aggregation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Aggregation;

use OCA\OpenRegister\Service\Aggregation\AggregationRunner;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Each bucket gap formats to its start in both engines, an unknown gap buckets by day, and the
 * join metrics and SQL comparisons are the closed sets the constants held.
 */
#[CoversClass(\OCA\OpenRegister\Service\Aggregation\AggregationRunner::class)]
class AggregationRunnerTablesFileTest extends TestCase {
	private static function call(string $method, mixed ...$args): mixed {
		return (new ReflectionMethod(AggregationRunner::class, $method))->invoke(null, ...$args);
	}

	/**
	 * @return array<string, array{string, string, string}>
	 */
	public static function gaps(): array {
		return [
			'minute'     => ['minute', '2027-03-10T09:41:00Z', '%Y-%m-%dT%H:%M:00Z'],
			'hour'       => ['hour', '2027-03-10T09:00:00Z', '%Y-%m-%dT%H:00:00Z'],
			'day'        => ['day', '2027-03-10T00:00:00Z', '%Y-%m-%dT00:00:00Z'],
			'month'      => ['month', '2027-03-01T00:00:00Z', '%Y-%m-01T00:00:00Z'],
			'year'       => ['year', '2027-01-01T00:00:00Z', '%Y-01-01T00:00:00Z'],
			'an unknown' => ['fortnight', '2027-03-10T00:00:00Z', '%Y-%m-%dT00:00:00Z'],
		];
	}

	#[DataProvider('gaps')]
	public function testEachGapFormatsToItsStart(string $gap, string $start, string $sqlite): void {
		$moment = gmmktime(9, 41, 27, 3, 10, 2027);

		$this->assertSame($start, gmdate(self::call('bucketFormat', 'gmdate', $gap), $moment));
		$this->assertSame($sqlite, self::call('bucketFormat', 'sqlite', $gap));
	}

	public function testTheJoinMetricsAndComparisonsAreTheClosedSets(): void {
		$tables = self::call('tables');

		$this->assertSame(['count', 'sum', 'avg', 'min', 'max', 'count_distinct'], $tables['joinSelectMetrics']);
		$this->assertSame(['gt' => '>', 'gte' => '>=', 'lt' => '<', 'lte' => '<=', 'ne' => '<>'], $tables['nativeComparisons']);
		$this->assertSame(['gmdate', 'sqlite'], array_keys($tables['bucketFormats']));
		$this->assertSame(array_keys($tables['bucketFormats']['gmdate']), array_keys($tables['bucketFormats']['sqlite']));
	}
}
