<?php

/**
 * Tests for ReportSectionRun: a section, its source and its period carried together.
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
 * @spec openspec/changes/report-audit-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-audit-trail
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionRun;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportSectionRun::class)]
#[UsesClass(ReportSectionSource::class)]
#[UsesClass(ReportPeriod::class)]
class ReportSectionRunTest extends TestCase {

	/**
	 * A run of the given section over 2026.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return ReportSectionRun
	 */
	private function sectionRun(array $section): ReportSectionRun {
		$template = ['dataSource' => ['register' => 'cases', 'schema' => 'case']];

		return new ReportSectionRun(
			source: new ReportSectionSource($template, $section),
			section: $section,
			period: new ReportPeriod('2026-01-01', '2026-12-31')
		);
	}//end sectionRun()

	public function testItCarriesTheSectionSourceAndPeriod(): void {
		$run = $this->sectionRun(['type' => 'total', 'key' => 'all']);

		$this->assertSame(['type' => 'total', 'key' => 'all'], $run->section);
		$this->assertSame('cases', $run->source->register);
		$this->assertSame('case', $run->source->schema);
		$this->assertSame('2026-01-01', $run->period->from);
	}//end testItCarriesTheSectionSourceAndPeriod()

	public function testTheTypeIsGroupedWhenTheSectionNamesNone(): void {
		$this->assertSame('grouped', $this->sectionRun(['groupBy' => 'status'])->type());
		$this->assertSame('series', $this->sectionRun(['type' => 'series'])->type());
	}//end testTheTypeIsGroupedWhenTheSectionNamesNone()

	public function testTheIntervalIsMonthByDefaultAndLowerCased(): void {
		$this->assertSame('month', $this->sectionRun(['type' => 'series'])->interval());
		$this->assertSame('quarter', $this->sectionRun(['type' => 'series', 'interval' => 'Quarter'])->interval());
	}//end testTheIntervalIsMonthByDefaultAndLowerCased()
}//end class
