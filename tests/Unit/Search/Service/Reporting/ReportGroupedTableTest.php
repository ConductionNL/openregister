<?php

/**
 * Tests the declaration and table shape of a pivot or multi-metric grouped section.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportGroupedTable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReportGroupedTableTest extends TestCase {

	public function testAPlainGroupedSectionNeedsNoTable(): void {
		$this->assertFalse(ReportGroupedTable::applies(section: ['groupBy' => 'status']));
		$this->assertFalse(ReportGroupedTable::applies(section: ['groupBy' => ['status'], 'metric' => 'count']));
	}

	public function testTwoFieldsOrAMetricListNeedATable(): void {
		$this->assertTrue(ReportGroupedTable::applies(section: ['groupBy' => ['type', 'month']]));
		$this->assertTrue(ReportGroupedTable::applies(section: ['groupBy' => 'type', 'metrics' => [['metric' => 'count']]]));
	}

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function refusals(): array {
		return [
			'three fields'          => [['groupBy' => ['a', 'b', 'c']], 'one or two field names'],
			'empty field name'      => [['groupBy' => ['a', '']], 'one or two field names'],
			'unknown metric'        => [['groupBy' => 'a', 'metrics' => [['metric' => 'median']]], 'MUST be one of'],
			'sum without field'     => [['groupBy' => 'a', 'metrics' => [['metric' => 'sum']]], 'MUST name its `field`'],
			'empty metric list'     => [['groupBy' => 'a', 'metrics' => []], 'non-empty list'],
			'pivot with two metrics' => [['groupBy' => ['a', 'b'], 'metrics' => [['metric' => 'count'], ['metric' => 'avg', 'field' => 'x']]], 'list one metric'],
		];
	}

	/**
	 * @param array<string, mixed> $section The section.
	 * @param string               $message Part of the message.
	 */
	#[DataProvider('refusals')]
	public function testAMalformedSectionIsRefused(array $section, string $message): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($message);

		ReportGroupedTable::applies(section: $section);
		ReportGroupedTable::metrics(section: $section);
	}

	public function testMetricsKeepTheConfiguredOrderAndNameTheirColumns(): void {
		$metrics = ReportGroupedTable::metrics(section: ['groupBy' => 'channel', 'metrics' => [
			['metric' => 'count', 'label' => 'Cases'],
			['metric' => 'avg', 'field' => 'duration'],
			['metric' => 'sum', 'field' => 'amount', 'as' => 'total'],
		]]);

		$this->assertSame(['count', 'avg_duration', 'total'], array_column($metrics, 'as'));
		$this->assertSame(['Cases', 'avg_duration', 'total'], array_column($metrics, 'label'));
	}

	public function testSeveralMetricsPerGroupAreOneRowWithOneColumnPerMetric(): void {
		$section = ['groupBy' => 'channel', 'rowLabel' => 'Channel'];
		$metrics = ReportGroupedTable::metrics(section: $section + ['metrics' => [['metric' => 'count'], ['metric' => 'avg', 'field' => 'duration']]]);
		$table = ReportGroupedTable::metricsTable(section: $section, metrics: $metrics, groups: [
			['key' => 'mail', 'values' => ['count' => 4, 'avg_duration' => 2.5]],
			['key' => 'web', 'values' => ['count' => 1]],
		]);

		$this->assertSame(['Channel', 'count', 'avg_duration'], $table['columns']);
		$this->assertSame([['mail', 4, 2.5], ['web', 1, null]], $table['rows']);
	}

	public function testAPivotHasACellPerPairAndRowAndColumnTotals(): void {
		$section = ['groupBy' => ['type', 'month']];
		$cells = [
			['keys' => ['type' => 'a', 'month' => '2026-01'], 'value' => 2],
			['keys' => ['type' => 'a', 'month' => '2026-02'], 'value' => 1],
			['keys' => ['type' => 'b', 'month' => '2026-02'], 'value' => 5],
		];
		$totals = [
			'rows'    => [['key' => 'a', 'value' => 3], ['key' => 'b', 'value' => 5]],
			'columns' => [['key' => '2026-01', 'value' => 2], ['key' => '2026-02', 'value' => 6]],
			'all'     => 8,
		];

		$table = ReportGroupedTable::pivotTable(section: $section, metric: 'count', cells: $cells, totals: $totals);

		$this->assertSame(['type', '2026-01', '2026-02', 'Total'], $table['columns']);
		$this->assertSame(
			[['a', 2, 1, 3], ['b', 0, 5, 5], ['Total', 2, 6, 8]],
			$table['rows']
		);
	}

	public function testAnEmptyPivotCellOfAnAverageIsNotZero(): void {
		$cells  = [['keys' => ['a' => 'x', 'b' => 'p'], 'value' => 1.5], ['keys' => ['a' => 'y', 'b' => 'q'], 'value' => 2.0]];
		$totals = ['rows' => [['key' => 'x', 'value' => 1.5], ['key' => 'y', 'value' => 2.0]], 'columns' => [['key' => 'p', 'value' => 1.5], ['key' => 'q', 'value' => 2.0]], 'all' => 1.75];

		$table = ReportGroupedTable::pivotTable(section: ['groupBy' => ['a', 'b']], metric: 'avg', cells: $cells, totals: $totals);

		$this->assertSame(['x', 1.5, null, 1.5], $table['rows'][0]);
		$this->assertSame(['Total', 1.5, 2.0, 1.75], $table['rows'][2]);
	}
}
