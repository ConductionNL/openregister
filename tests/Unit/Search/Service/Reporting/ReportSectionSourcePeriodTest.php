<?php

/**
 * ReportSectionSource::inPeriod: the source carries the period SUMEXPR's MONTHS_IN_PERIOD reads.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.MissingReturn -- PHPUnit tests; the signature IS the contract.

use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\TestCase;

final class ReportSectionSourcePeriodTest extends TestCase {
	public function testInPeriodIsACopyThatCarriesThePeriod(): void {
		$source = new ReportSectionSource(['dataSource' => ['register' => 'hr', 'schema' => 'trips']], ['filters' => ['status' => 'approved']]);
		$year   = new ReportPeriod('2026-01-01', '2026-12-31');

		$inYear = $source->inPeriod($year);

		$this->assertNull($source->period, 'the original source is left without a period');
		$this->assertSame($year, $inYear->period);
		$this->assertSame(['hr', 'trips', $source->filter], [$inYear->register, $inYear->schema, $inYear->filter]);
	}
}
