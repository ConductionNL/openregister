<?php

/**
 * Unit tests for ReportDateSpan: what one DATEDIFF in a calculated metric reads.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Search\Service\Reporting\ReportDateSpan;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The span keeps the source it was given and reads the filter and the dates from its read array.
 */
#[CoversClass(ReportDateSpan::class)]
#[UsesClass(ReportSectionSource::class)]
final class ReportDateSpanTest extends TestCase {

	private function source(): ReportSectionSource {
		return new ReportSectionSource(template: ['dataSource' => ['register' => 'zaken', 'schema' => 'meldingen']], section: []);
	}

	public function testTheSpanCarriesTheSourceFilterAndDates(): void {
		$source = $this->source();
		$dates  = ['later' => 'closedAt', 'earlier' => 'startedAt', 'unit' => 'workdays', 'calendar' => 'nl'];
		$span   = new ReportDateSpan(source: $source, read: ['filter' => ['status' => 'closed'], 'dates' => $dates]);

		$this->assertSame($source, $span->source);
		$this->assertSame(['status' => 'closed'], $span->filter);
		$this->assertSame($dates, $span->dates);
	}

	public function testAMissingFilterOrDatesReadsAsEmpty(): void {
		$span = new ReportDateSpan(source: $this->source(), read: []);

		$this->assertSame([[], []], [$span->filter, $span->dates]);
	}
}
