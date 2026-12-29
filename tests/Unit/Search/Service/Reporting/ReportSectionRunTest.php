<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ReportSectionRun directly: it carries the section, its source and the
 * period; a section without a type is `grouped`; a series interval defaults
 * to `month` and is read case-insensitively.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionRun;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Search\Service\Reporting\ReportSectionRun
 * @uses   \OCA\OpenRegister\Search\Service\Reporting\ReportPeriod
 * @uses   \OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource
 */
final class ReportSectionRunTest extends TestCase {

	private static function sectionRun(array $section): ReportSectionRun {
		return new ReportSectionRun(
			new ReportSectionSource(['dataSource' => ['register' => 'crm', 'schema' => 'lead']], $section),
			$section,
			new ReportPeriod('2026-01-01', '2026-12-31')
		);
	}

	public function testItCarriesTheSectionSourceAndPeriod(): void {
		$source  = new ReportSectionSource(['dataSource' => ['register' => 'crm', 'schema' => 'lead']], []);
		$period  = new ReportPeriod('2026-01-01', '2026-03-31');
		$section = ['key' => 'status', 'type' => 'grouped', 'groupBy' => 'status'];
		$run     = new ReportSectionRun($source, $section, $period);

		$this->assertSame($source, $run->source);
		$this->assertSame($section, $run->section);
		$this->assertSame($period, $run->period);
	}

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function types(): array {
		return [
			'no type is grouped' => [[], 'grouped'],
			'named type'         => [['type' => 'series'], 'series'],
			'metric'             => [['type' => 'metric'], 'metric'],
		];
	}

	#[DataProvider('types')]
	public function testTheTypeDefaultsToGrouped(array $section, string $expected): void {
		$this->assertSame($expected, self::sectionRun($section)->type());
	}

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function intervals(): array {
		return [
			'no interval is month' => [['type' => 'series'], 'month'],
			'week'                 => [['type' => 'series', 'interval' => 'week'], 'week'],
			'read in lower case'   => [['type' => 'series', 'interval' => 'Quarter'], 'quarter'],
		];
	}

	#[DataProvider('intervals')]
	public function testTheIntervalDefaultsToMonthInLowerCase(array $section, string $expected): void {
		$this->assertSame($expected, self::sectionRun($section)->interval());
	}
}//end class
