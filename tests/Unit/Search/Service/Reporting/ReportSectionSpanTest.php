<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSpan;
use PHPUnit\Framework\TestCase;

/**
 * ReportSectionSpan: the source and period of a section, and the filter they give together.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md
 */
final class ReportSectionSpanTest extends TestCase {

	public function testTheFilterIsNarrowedToThePeriodOnTheSourceDateField(): void {
		$source = new ReportSectionSource(['dataSource' => ['register' => 'zaken', 'schema' => 'case'], 'dateField' => 'ingediend'], ['filters' => ['status' => 'open']]);
		$span   = new ReportSectionSpan($source, new ReportPeriod('2026-01-01', '2026-03-31'));

		$this->assertSame($source, $span->source);
		$this->assertSame(
			['status' => 'open', 'ingediend' => ['gte' => '2026-01-01', 'lt' => '2026-04-01']],
			$span->narrowedFilter()
		);
	}//end testTheFilterIsNarrowedToThePeriodOnTheSourceDateField()

	public function testACumulativeSectionKeepsItsOwnStartAndIsCappedAtThePeriodEnd(): void {
		$template = ['dataSource' => ['register' => 'shillinq', 'schema' => 'GLLine'], 'dateField' => 'postingDate', 'cumulative' => true];
		$period   = new ReportPeriod('2026-01-01', '2026-09-30');

		$balance = new ReportSectionSpan(new ReportSectionSource($template, ['filters' => ['accountClass' => 'balance']]), $period);
		$this->assertSame(
			['accountClass' => 'balance', 'postingDate' => ['lt' => '2026-10-01']],
			$balance->narrowedFilter()
		);

		$running = new ReportSectionSpan(new ReportSectionSource($template, ['filters' => ['postingDate' => ['gte' => '2026-04-01']]]), $period);
		$this->assertSame(['postingDate' => ['gte' => '2026-04-01', 'lt' => '2026-10-01']], $running->narrowedFilter());

		$halfYear = new ReportSectionSpan(new ReportSectionSource($template, ['filters' => ['postingDate' => ['lt' => '2026-07-01']]]), $period);
		$this->assertSame(['postingDate' => ['lt' => '2026-07-01']], $halfYear->narrowedFilter());
	}//end testACumulativeSectionKeepsItsOwnStartAndIsCappedAtThePeriodEnd()
}//end class
