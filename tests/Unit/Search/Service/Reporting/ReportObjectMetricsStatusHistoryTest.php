<?php

/**
 * Tests that ReportObjectMetrics hands a status history section to its reader, or refuses it without one.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportDateDifference;
use OCA\OpenRegister\Search\Service\Reporting\ReportFieldProduct;
use OCA\OpenRegister\Search\Service\Reporting\ReportObjectMetrics;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSpan;
use OCA\OpenRegister\Search\Service\Reporting\ReportStatusHistory;
use PHPUnit\Framework\TestCase;

final class ReportObjectMetricsStatusHistoryTest extends TestCase {
	private static function source(): ReportSectionSource {
		return new ReportSectionSource(
			template: ['dataSource' => ['register' => 'zaken', 'schema' => 'meldingen', 'statusHistory' => 'status']],
			section: []
		);
	}

	public function testAStatusHistorySectionGoesToTheHistoryReader(): void {
		$history = $this->createMock(ReportStatusHistory::class);
		$span    = new ReportSectionSpan(source: self::source(), period: new ReportPeriod(from: '2026-01-01', to: '2026-12-31'));
		$history->expects($this->once())->method('groups')
			->with($span, ['groupBy' => 'status'])
			->willReturn([['key' => 'nieuw', 'value' => 2]]);

		$metrics = new ReportObjectMetrics(
			$this->createMock(ReportDateDifference::class),
			$this->createMock(ReportFieldProduct::class),
			$history
		);

		self::assertSame(
			[['key' => 'nieuw', 'value' => 2]],
			$metrics->statusHistory(span: $span, section: ['groupBy' => 'status'])
		);
	}

	public function testWithoutAHistoryReaderTheSectionIsRefused(): void {
		$metrics = new ReportObjectMetrics($this->createMock(ReportDateDifference::class), $this->createMock(ReportFieldProduct::class));

		$this->expectException(InvalidArgumentException::class);
		$metrics->statusHistory(span: new ReportSectionSpan(source: self::source(), period: new ReportPeriod(from: '2026-01-01', to: '2026-12-31')), section: ['groupBy' => 'status']);
	}
}
