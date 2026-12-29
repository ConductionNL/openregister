<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * Unit test for the metrics an audit trail section computes over recorded numbers.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportRecordedMetric;
use PHPUnit\Framework\TestCase;

/**
 * Metric names normalise, figures leave out missing numbers, and an unknown metric is refused.
 *
 * @covers \OCA\OpenRegister\Search\Service\Reporting\ReportRecordedMetric
 * @uses \OCA\OpenRegister\Search\Service\Reporting\ReportRecordedFields
 * @uses \OCA\OpenRegister\Search\Service\Reporting\ReportDistribution
 *
 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
 */
final class ReportRecordedMetricTest extends TestCase {

	public function testTheMetricNameNormalisesAndACountIsNoMetric(): void {
		$metric = new ReportRecordedMetric();

		$this->assertNull($metric->of(section: ['type' => 'total']));
		$this->assertNull($metric->of(section: ['metric' => 'count']));
		$this->assertSame('sum', $metric->of(section: ['metric' => 'SUM', 'field' => 'changed.usage.promptTokens']));
		$this->assertSame('MEDIAN', $metric->of(section: ['metric' => 'median', 'field' => 'changed.durationMs']));
		$this->assertSame('P95', $metric->of(section: ['metric' => 'p95', 'field' => 'changed.durationMs']));
	}

	public function testAnUnknownMetricIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		(new ReportRecordedMetric())->of(section: ['metric' => 'max', 'field' => 'changed.durationMs']);
	}

	public function testFiguresOverNumbersAndNullWithoutAny(): void {
		$metric = new ReportRecordedMetric();

		$this->assertSame(6.0, $metric->figure(metric: 'sum', values: [1.0, 2.0, 3.0]));
		$this->assertSame(2.0, $metric->figure(metric: 'avg', values: [1.0, 2.0, 3.0]));
		$this->assertSame(2.0, $metric->figure(metric: 'MEDIAN', values: [3.0, 1.0, 2.0]));
		$this->assertNull($metric->figure(metric: 'sum', values: []));
	}

	public function testOnlyARecordedNumberIsANumber(): void {
		$metric = new ReportRecordedMetric();
		$entry = ['changed' => ['ms' => 12, 'text' => '7.5', 'word' => 'fast', 'flag' => true]];

		$this->assertSame(12.0, $metric->number(entry: $entry, field: 'changed.ms'));
		$this->assertSame(7.5, $metric->number(entry: $entry, field: 'changed.text'));
		$this->assertNull($metric->number(entry: $entry, field: 'changed.word'));
		$this->assertNull($metric->number(entry: $entry, field: 'changed.flag'));
		$this->assertNull($metric->number(entry: $entry, field: 'changed.none'));
	}
}//end class
