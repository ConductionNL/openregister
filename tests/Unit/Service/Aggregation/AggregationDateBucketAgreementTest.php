<?php

/**
 * The two date-bucket paths of the aggregation runner give the same bucket.
 *
 * A date bucket is computed in PHP (`truncateTimestamp`, the polyfill used
 * when rows are bucketed in memory) or in SQL (`sqliteBucketExpression`, used
 * when SQLite groups natively). Neither the week nor the quarter branch ran in
 * any test. This runs the SQL on a real SQLite database and checks that, for
 * every gap and for dates on the edges that go wrong (a Sunday, a Monday, the
 * last second of a quarter, a leap day, New Year's Eve), both paths name the
 * same bucket, and that the bucket is the expected one.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Aggregation
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/retrofit-2026-05-24-annotate-openregister/tasks.md#task-19
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Aggregation;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Aggregation\AggregationRunner;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

final class AggregationDateBucketAgreementTest extends TestCase {
	/**
	 * Every gap, each with a moment and the bucket it belongs to.
	 *
	 * @return array<string, array{string, string, string}>
	 */
	public static function buckets(): array {
		return [
			'week of a Sunday starts the Monday before' => ['week', '2026-12-06 23:59:59', '2026-11-30T00:00:00Z'],
			'week of a Monday starts that Monday' => ['week', '2026-11-30 00:00:00', '2026-11-30T00:00:00Z'],
			'week across New Year' => ['week', '2027-01-01 12:00:00', '2026-12-28T00:00:00Z'],
			'week of a leap day' => ['week', '2028-02-29 08:00:00', '2028-02-28T00:00:00Z'],
			'quarter, last second of Q1' => ['quarter', '2026-03-31 23:59:59', '2026-01-01T00:00:00Z'],
			'quarter, first second of Q2' => ['quarter', '2026-04-01 00:00:00', '2026-04-01T00:00:00Z'],
			'quarter, June is Q2' => ['quarter', '2026-06-30 23:59:59', '2026-04-01T00:00:00Z'],
			'quarter, September is Q3' => ['quarter', '2026-09-30 10:00:00', '2026-07-01T00:00:00Z'],
			'quarter, New Year\'s Eve is Q4' => ['quarter', '2026-12-31 23:59:59', '2026-10-01T00:00:00Z'],
			'minute' => ['minute', '2026-12-07 02:07:45', '2026-12-07T02:07:00Z'],
			'hour' => ['hour', '2026-12-07 02:07:45', '2026-12-07T02:00:00Z'],
			'day' => ['day', '2026-12-07 23:59:59', '2026-12-07T00:00:00Z'],
			'month of a leap day' => ['month', '2028-02-29 08:00:00', '2028-02-01T00:00:00Z'],
			'year' => ['year', '2026-12-31 23:59:59', '2026-01-01T00:00:00Z'],
			'an unknown gap buckets by day' => ['fortnight', '2026-12-07 13:00:00', '2026-12-07T00:00:00Z'],
		];
	}//end buckets()

	private static function call(string $method, array $arguments): string {
		$runner = (new ReflectionClass(AggregationRunner::class))->newInstanceWithoutConstructor();

		return (string)(new ReflectionMethod(AggregationRunner::class, $method))->invokeArgs($runner, $arguments);
	}//end call()

	/**
	 * @spec openspec/specs/aggregation-api/spec.md#scenario-same-boundaries-on-every-dialect
	 */
	#[DataProvider('buckets')]
	public function testThePhpPolyfillNamesTheBucket(string $gap, string $moment, string $bucket): void {
		$timestamp = (int)strtotime($moment.' UTC');

		self::assertSame($bucket, self::call('truncateTimestamp', ['timestamp' => $timestamp, 'gap' => $gap]));
	}//end testThePhpPolyfillNamesTheBucket()

	/**
	 * @spec openspec/specs/aggregation-api/spec.md#scenario-same-boundaries-on-every-dialect
	 */
	#[DataProvider('buckets')]
	public function testSqliteNamesTheSameBucket(string $gap, string $moment, string $bucket): void {
		$expression = self::call('sqliteBucketExpression', ['column' => '"stamp"', 'gap' => $gap]);

		$pdo = new PDO('sqlite::memory:');
		$pdo->exec('CREATE TABLE t ("stamp" TEXT)');
		$insert = $pdo->prepare('INSERT INTO t ("stamp") VALUES (?)');
		$insert->execute([$moment]);

		$answer = $pdo->query('SELECT '.$expression.' FROM t')->fetchColumn();

		self::assertSame($bucket, $answer, 'SQLite and the PHP polyfill must agree, or a chart changes with the database');
	}//end testSqliteNamesTheSameBucket()
}//end class
