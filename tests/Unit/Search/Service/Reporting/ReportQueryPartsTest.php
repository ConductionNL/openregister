<?php

/**
 * Report Query Parts tests
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportQueryParts;
use PHPUnit\Framework\TestCase;

/**
 * The query helpers of a report section.
 */
class ReportQueryPartsTest extends TestCase {
	/**
	 * Rows are counted per value of the group field.
	 *
	 * @return void
	 */
	public function testRowsAreCountedPerGroupValue(): void {
		$rows = [['status' => 'open'], ['status' => 'done'], ['status' => 'open']];

		$this->assertSame(
			[['key' => 'open', 'value' => 2], ['key' => 'done', 'value' => 1]],
			(new ReportQueryParts())->counted(rows: $rows, groupBy: 'status')
		);
	}//end testRowsAreCountedPerGroupValue()

	/**
	 * A scalar result reads its value, then its count, and keeps the number type.
	 *
	 * @return void
	 */
	public function testScalarReadsValueThenCount(): void {
		$parts = new ReportQueryParts();

		$this->assertSame(4, $parts->scalar(result: ['value' => 4, 'count' => 9]));
		$this->assertSame(9, $parts->scalar(result: ['count' => 9]));
		$this->assertSame(2.5, $parts->scalar(result: ['value' => '2.5']));
		$this->assertSame(0, $parts->scalar(result: []));
	}//end testScalarReadsValueThenCount()

	/**
	 * Only a non-count metric over a named field reads a field.
	 *
	 * @return void
	 */
	public function testMetricFieldIsOnlyReadForNonCountMetrics(): void {
		$parts = new ReportQueryParts();

		$this->assertNull($parts->metricField(section: ['field' => 'amount'], metric: AggregationQuery::METRIC_COUNT));
		$this->assertNull($parts->metricField(section: [], metric: AggregationQuery::METRIC_SUM));
		$this->assertSame('amount', $parts->metricField(section: ['field' => 'amount'], metric: AggregationQuery::METRIC_SUM));
	}//end testMetricFieldIsOnlyReadForNonCountMetrics()
}//end class
