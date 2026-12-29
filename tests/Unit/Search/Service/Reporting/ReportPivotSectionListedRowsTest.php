<?php

/**
/**
 * A pivot's listed row nothing matched has no value for avg, min and max, and 0 for count and sum.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportPivotSection;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Search\Service\Reporting\ReportPivotSection
 * @uses \OCA\OpenRegister\Search\Service\Aggregation\AggregateReportEnvelope
 * @uses \OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery
 * @uses \OCA\OpenRegister\Search\Service\Aggregation\AggregationLayout
 * @uses \OCA\OpenRegister\Search\Service\Reporting\ReportPivotTable
 * @uses \OCA\OpenRegister\Search\Service\Reporting\ReportSectionRows
 * @uses \OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource
 */
final class ReportPivotSectionListedRowsTest extends TestCase {

	/**
	 * The row totals of a pivot that lists the rows `a` and `empty`, where only `a` has objects.
	 *
	 * @param string $metric The section's metric.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function rowTotals(string $metric): array {
		$run = static function (ReportSectionSource $source, AggregationQuery $query): array {
			$fields = $query->getGroupByFields();
			if (count($fields) === 1) {
				return ['groups' => [['key' => 'a', 'value' => 3]]];
			}

			return ['groups' => [['keys' => ['type' => 'a', 'month' => '2026-01'], 'value' => 3]]];
		};
		$section = ['groupBy' => 'type', 'columnBy' => 'month', 'rows' => ['a', 'empty'], 'metric' => $metric, 'field' => 'amount'];
		$source = new ReportSectionSource(['dataSource' => ['register' => 'cases', 'schema' => 'case']], $section);

		return (new ReportPivotSection(source: $source, run: $run))->data(section: $section, filter: [])['groups'];
	}//end rowTotals()

	/**
	 * Which metrics leave a listed row without objects empty.
	 *
	 * @return array<string, array{string, int|null}>
	 */
	public static function metrics(): array {
		return [
			'avg' => ['avg', null],
			'min' => ['min', null],
			'max' => ['max', null],
			'count' => ['count', 0],
			'sum' => ['sum', 0],
		];
	}//end metrics()

	#[DataProvider('metrics')]
	public function testAListedRowNothingMatchedShowsTheValueOfItsMetric(string $metric, ?int $expected): void {
		$totals = self::rowTotals($metric);

		$this->assertSame(['key' => 'a', 'value' => 3], $totals[0]);
		$this->assertSame(['key' => 'empty', 'value' => $expected], $totals[1]);
	}//end testAListedRowNothingMatchedShowsTheValueOfItsMetric()
}//end class
