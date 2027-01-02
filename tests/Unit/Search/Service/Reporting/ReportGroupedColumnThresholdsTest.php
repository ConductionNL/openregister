<?php

/**
 * Tests a grouped section's calculated column with thresholds: a level per row.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/report-grouped-column-thresholds/specs/rapportage-bi-export/spec.md#requirement-a-calculated-column-of-a-grouped-section-may-carry-a-threshold-level-per-row
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\HtmlReportWriter;
use OCA\OpenRegister\Search\Service\Reporting\ReportContent;
use OCA\OpenRegister\Search\Service\Reporting\ReportGroupedTable;
use OCA\OpenRegister\Search\Service\Reporting\ReportLevelColumns;
use OCA\OpenRegister\Search\Service\Reporting\SpreadsheetReportWriter;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportGroupedTable::class)]
#[CoversClass(ReportLevelColumns::class)]
#[CoversClass(HtmlReportWriter::class)]
#[CoversClass(SpreadsheetReportWriter::class)]
final class ReportGroupedColumnThresholdsTest extends TestCase {

	private const THRESHOLDS = [
		['level' => 'on-track'],
		['min' => 0.9, 'level' => 'non-compliant'],
		['min' => 0.75, 'level' => 'at-risk'],
	];

	/**
	 * A grouped section per programme with a count and a utilization column.
	 *
	 * @param mixed $thresholds The utilization column's thresholds.
	 *
	 * @return array<string, mixed>
	 */
	private static function section(mixed $thresholds): array {
		return [
			'groupBy' => 'programmeCode',
			'metrics' => [
				['metric' => 'count', 'field' => null, 'as' => 'mappings'],
				['expression' => 'SUM(spend) / SUM(budget)', 'decimals' => 2, 'as' => 'utilization', 'thresholds' => $thresholds],
			],
		];
	}

	/**
	 * Three programmes: under, between and over the thresholds, and one with no value.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function programmes(): array {
		return [
			['key' => 'P1', 'values' => ['mappings' => 2, 'utilization' => 0.5]],
			['key' => 'P2', 'values' => ['mappings' => 1, 'utilization' => 0.8]],
			['key' => 'P3', 'values' => ['mappings' => 3, 'utilization' => 0.95]],
			['key' => 'P4', 'values' => ['mappings' => 1, 'utilization' => null]],
		];
	}

	public function testEachRowCarriesTheLevelItsValueReaches(): void {
		$table = ReportGroupedTable::metricsTable(section: self::section(thresholds: self::THRESHOLDS), groups: self::programmes());

		$this->assertSame([['P1', 2, 0.5], ['P2', 1, 0.8], ['P3', 3, 0.95], ['P4', 1, null]], $table['rows']);
		$this->assertSame(
			[
				['utilization' => 'on-track'],
				['utilization' => 'at-risk'],
				['utilization' => 'non-compliant'],
				['utilization' => null],
			],
			$table['levels']
		);
	}

	public function testTheTableNamesTheColumnsThresholdsHighestFirst(): void {
		$table = ReportGroupedTable::metricsTable(section: self::section(thresholds: self::THRESHOLDS), groups: self::programmes());

		$this->assertSame(['utilization'], array_keys($table['thresholds']));
		$this->assertSame(['non-compliant', 'at-risk', 'on-track'], array_column($table['thresholds']['utilization'], 'level'));
	}

	public function testATableWithoutThresholdsIsAsBefore(): void {
		$table = ReportGroupedTable::metricsTable(section: self::section(thresholds: []), groups: self::programmes());

		$this->assertSame(['columns', 'rows'], array_keys($table));
	}

	public function testMalformedThresholdsAreRefusedNamingTheColumn(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The calculated column `utilization`');

		ReportGroupedTable::metrics(section: self::section(thresholds: [['min' => 'high', 'level' => 'red']]));
	}

	public function testAThresholdWithoutLevelIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The calculated column `utilization`');

		ReportGroupedTable::metrics(section: self::section(thresholds: [['min' => 0.5]]));
	}

	public function testTheWritersTableHasALevelColumnAfterEachLevelledColumn(): void {
		$table = (new ReportLevelColumns())->widen(
			table: ReportGroupedTable::metricsTable(section: self::section(thresholds: self::THRESHOLDS), groups: self::programmes())
		);

		$this->assertSame(['programmeCode', 'mappings', 'utilization', 'utilization level'], $table['columns']);
		$this->assertSame(['P2', 1, 0.8, 'at-risk'], $table['rows'][1]);
		$this->assertSame(['P4', 1, null, ''], $table['rows'][3]);
	}

	public function testAWritersTableWithoutLevelsIsUnchanged(): void {
		$table = ReportGroupedTable::metricsTable(section: self::section(thresholds: []), groups: self::programmes());

		$this->assertSame($table, (new ReportLevelColumns())->widen(table: $table));
	}

	public function testTheHtmlWriterShowsTheLevelNextToTheValue(): void {
		$table = ReportGroupedTable::metricsTable(section: self::section(thresholds: self::THRESHOLDS), groups: self::programmes());
		$html  = (new HtmlReportWriter())->write(['title' => 'BBV'], [['widget' => [], 'data' => ['table' => $table]]]);

		$this->assertStringContainsString('<th>utilization</th><th>utilization level</th>', $html);
		$this->assertStringContainsString('<td class="num">0.8</td><td>at-risk</td>', $html);
	}

	public function testTheSpreadsheetWriterShowsTheLevelNextToTheValue(): void {
		$table  = ReportGroupedTable::metricsTable(section: self::section(thresholds: self::THRESHOLDS), groups: self::programmes());
		$widget = [['widget' => ['title' => 'Utilization', 'type' => 'table'], 'data' => ['table' => $table]]];
		$bytes  = (new SpreadsheetReportWriter())->write(new ReportContent(['title' => 'BBV', 'widgets' => []], $widget), 'xlsx');
		$path   = tempnam(sys_get_temp_dir(), 'or-levels-').'.xlsx';
		file_put_contents($path, $bytes);
		try {
			$sheet = IOFactory::createReader('Xlsx')->load($path)->getSheet(1);
		} finally {
			unlink($path);
		}

		$row = static fn (int $number): array => array_map(
			static fn (string $column): mixed => $sheet->getCell($column.$number)->getValue(),
			['A', 'B', 'C', 'D']
		);

		$this->assertSame(['programmeCode', 'mappings', 'utilization', 'utilization level'], $row(4));
		$this->assertEquals(['P2', 1, 0.8, 'at-risk'], $row(6));
	}
}
