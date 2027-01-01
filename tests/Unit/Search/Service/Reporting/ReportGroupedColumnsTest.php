<?php

/**
 * Tests a multi-metric grouped section with calculated columns, ordered and cut on its columns.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportGroupedSection;
use PHPUnit\Framework\TestCase;

final class ReportGroupedColumnsTest extends TestCase {
	/**
	 * The objects the scenarios read.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const ROWS = [
		['query' => 'a', 'clicks' => 3, 'impressions' => 10, 'position' => 2, 'page' => '/x'],
		['query' => 'a', 'clicks' => 1, 'impressions' => 30, 'position' => 8, 'page' => '/y'],
		['query' => 'b', 'clicks' => 0, 'impressions' => 5, 'position' => 4, 'page' => '/x'],
	];

	/**
	 * The columns of the search-query section.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function columns(): array {
		return [
			['metric' => 'sum', 'field' => 'clicks', 'as' => 'clicks'],
			['metric' => 'sum', 'field' => 'impressions', 'as' => 'impressions'],
			['expression' => 'SUM(clicks) / SUM(impressions)', 'decimals' => 4, 'as' => 'ctr'],
			['expression' => 'SUMPRODUCT(position, impressions) / SUM(impressions)', 'decimals' => 1, 'as' => 'position'],
			['expression' => 'COUNT_DISTINCT(page)', 'decimals' => 0, 'as' => 'pages'],
		];
	}

	/**
	 * A section over the objects, answering as the aggregation runner does.
	 *
	 * @param array<int, array<string, mixed>> $rows The objects the caller may read.
	 *
	 * @return ReportGroupedSection
	 */
	private static function section(array $rows): ReportGroupedSection {
		$run = static function (AggregationQuery $query) use ($rows): array {
			$groupBy = (string)$query->groupBy['field'];
			$byKey   = [];
			foreach ($rows as $row) {
				$byKey[(string)$row[$groupBy]][] = $row;
			}

			$groups = [];
			foreach ($byKey as $key => $members) {
				$entries = ($query->metrics ?? [['metric' => $query->metric, 'field' => $query->field, 'as' => 'value']]);
				$values  = [];
				foreach ($entries as $entry) {
					$values[$entry['as']] = self::measure(metric: $entry['metric'], field: $entry['field'], members: $members);
				}

				$group = ['key' => (string)$key];
				if ($query->metrics === null) {
					$group['value'] = $values['value'];
				} else {
					$group['values'] = $values;
				}

				$groups[] = $group;
			}

			return ['groups' => $groups];
		};
		$products = static function (array $factors, array $filter, string $groupBy) use ($rows): array {
			$sums = [];
			foreach ($rows as $row) {
				$sums[(string)$row[$groupBy]] = (($sums[(string)$row[$groupBy]] ?? 0.0) + ($row[$factors[0]] * $row[$factors[1]]));
			}

			return $sums;
		};

		return new ReportGroupedSection(run: $run, products: $products);
	}

	/**
	 * One metric over a group's objects.
	 *
	 * @param string                           $metric  The metric.
	 * @param string|null                      $field   Its field.
	 * @param array<int, array<string, mixed>> $members The group's objects.
	 *
	 * @return int|float
	 */
	private static function measure(string $metric, ?string $field, array $members): int|float {
		return match ($metric) {
			'sum' => array_sum(array_column($members, (string)$field)),
			'count_distinct' => count(array_unique(array_column($members, (string)$field))),
			default => count($members),
		};
	}

	/**
	 * The table's rows by group key.
	 *
	 * @param array<string, mixed> $data The section's data.
	 *
	 * @return array<string, array<int, mixed>>
	 */
	private static function rows(array $data): array {
		$rows = [];
		foreach ($data['table']['rows'] as $row) {
			$rows[(string)$row[0]] = array_slice($row, 1);
		}

		return $rows;
	}

	public function testCalculatedColumnsAreListedPerGroupInTheConfiguredOrder(): void {
		$data = self::section(rows: self::ROWS)->data(section: ['groupBy' => 'query', 'metrics' => self::columns()], filter: []);

		$this->assertSame(expected: ['query', 'clicks', 'impressions', 'ctr', 'position', 'pages'], actual: $data['table']['columns']);
		$this->assertEquals(expected: ['a' => [4, 40, 0.1, 6.5, 2.0], 'b' => [0, 5, 0.0, 4.0, 1.0]], actual: self::rows(data: $data));
		$this->assertSame(expected: 2, actual: $data['groupCount']);
	}

	public function testGroupsAreOrderedOnColumnsCutAndTheUncutCountReported(): void {
		$section = ['groupBy' => 'query', 'metrics' => self::columns(), 'orderBy' => [['as' => 'clicks'], ['as' => 'impressions']], 'limit' => 1];
		$data    = self::section(rows: self::ROWS)->data(section: $section, filter: []);

		$this->assertSame(expected: ['a'], actual: array_keys(self::rows(data: $data)));
		$this->assertSame(expected: 2, actual: $data['groupCount']);
	}

	public function testATieFallsToTheNextColumnAndThenTheGroupKey(): void {
		$rows    = [
			['query' => 'z', 'clicks' => 1, 'impressions' => 9, 'position' => 1, 'page' => '/x'],
			['query' => 'm', 'clicks' => 1, 'impressions' => 9, 'position' => 1, 'page' => '/x'],
			['query' => 'k', 'clicks' => 1, 'impressions' => 2, 'position' => 1, 'page' => '/x'],
		];
		$section = ['groupBy' => 'query', 'metrics' => self::columns(), 'orderBy' => ['clicks', ['as' => 'impressions', 'direction' => 'desc']]];
		$data    = self::section(rows: $rows)->data(section: $section, filter: []);

		$this->assertSame(expected: ['m', 'z', 'k'], actual: array_keys(self::rows(data: $data)));
	}

	public function testAnAscendingEntrySortsTheLowestValueFirst(): void {
		$section = ['groupBy' => 'query', 'metrics' => self::columns(), 'orderBy' => [['as' => 'clicks', 'direction' => 'asc']]];
		$data    = self::section(rows: self::ROWS)->data(section: $section, filter: []);

		$this->assertSame(expected: ['b', 'a'], actual: array_keys(self::rows(data: $data)));
	}

	public function testALimitBelowOneIsRefused(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: '`limit` MUST be a whole number of 1 or more');

		self::section(rows: [])->assertValid(section: ['groupBy' => 'query', 'metrics' => self::columns(), 'orderBy' => ['clicks'], 'limit' => 0]);
	}

	public function testOnlyTheObjectsTheCallerMayReadCountInEveryColumn(): void {
		$readable = array_slice(self::ROWS, 1);
		$data     = self::section(rows: $readable)->data(section: ['groupBy' => 'query', 'metrics' => self::columns()], filter: []);

		$this->assertEquals(expected: ['a' => [1, 30, 0.0333, 8.0, 1.0], 'b' => [0, 5, 0.0, 4.0, 1.0]], actual: self::rows(data: $data));
	}

	public function testARatioOverAnEmptyDenominatorReadsZero(): void {
		$rows = [['query' => 'a', 'clicks' => 0, 'impressions' => 0, 'position' => 3, 'page' => '/x']];
		$data = self::section(rows: $rows)->data(section: ['groupBy' => 'query', 'metrics' => self::columns()], filter: []);

		$this->assertEquals(expected: ['a' => [0, 0, 0.0, 0.0, 1.0]], actual: self::rows(data: $data));
	}

	public function testOnlyCalculatedColumnsAreEnoughForATable(): void {
		$section = ['groupBy' => 'query', 'metrics' => [['expression' => 'SUM(clicks)', 'decimals' => 0, 'as' => 'clicks']]];
		$data    = self::section(rows: self::ROWS)->data(section: $section, filter: []);

		$this->assertEquals(expected: ['a' => [4.0], 'b' => [0.0]], actual: self::rows(data: $data));
		$this->assertEquals(expected: [['key' => 'a', 'value' => 4.0], ['key' => 'b', 'value' => 0.0]], actual: $data['groups']);
	}

	public function testAnOrderingOnAColumnTheSectionDoesNotListIsRefused(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'names the column `bounces`');

		self::section(rows: [])->assertValid(section: ['groupBy' => 'query', 'metrics' => self::columns(), 'orderBy' => ['bounces']]);
	}

	public function testABadExpressionIsRefusedBeforeAnythingIsRead(): void {
		$this->expectException(exception: InvalidArgumentException::class);

		self::section(rows: [])->assertValid(section: ['groupBy' => 'query', 'metrics' => [['expression' => 'SUM(', 'as' => 'x']]]);
	}

	public function testACalculatedColumnWithoutAnExpressionTextIsRefused(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'MUST have an `expression`');

		self::section(rows: [])->assertValid(section: ['groupBy' => 'query', 'metrics' => [['expression' => '  ']]]);
	}
}
