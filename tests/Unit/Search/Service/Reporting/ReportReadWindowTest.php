<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ReportReadWindow directly: it keeps the period and the render date, steps
 * back to the same calendar days a year earlier while the render date stays,
 * and hands each data source a read scope over this same window.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportReadWindow;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Search\Service\Reporting\ReportReadWindow
 * @uses   \OCA\OpenRegister\Search\Service\Reporting\ReportPeriod
 * @uses   \OCA\OpenRegister\Search\Service\Reporting\ReportReadScope
 * @uses   \OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource
 */
final class ReportReadWindowTest extends TestCase {

	private static function window(string $from, string $to, string $today='2026-07-15'): ReportReadWindow {
		return new ReportReadWindow(new ReportPeriod($from, $to), new DateTimeImmutable($today));
	}

	public function testTheWindowKeepsItsPeriodAndRenderDate(): void {
		$today  = new DateTimeImmutable('2026-07-15');
		$period = new ReportPeriod('2026-01-01', '2026-06-30');
		$window = new ReportReadWindow($period, $today);

		$this->assertSame($period, $window->period);
		$this->assertSame($today, $window->today);
	}

	public function testThePreviousYearCoversTheSameDaysAYearEarlierOnTheSameRenderDate(): void {
		$window   = self::window('2026-04-01', '2026-06-30');
		$previous = $window->previousYear();

		$this->assertNotSame($window, $previous);
		$this->assertSame('2025-04-01', $previous->period->from);
		$this->assertSame('2025-06-30', $previous->period->to);
		$this->assertSame($window->today, $previous->today);
	}

	public function testThePreviousYearLeavesTheWindowItselfUnchanged(): void {
		$window = self::window('2026-01-01', '2026-12-31');
		$window->previousYear();

		$this->assertSame('2026-01-01', $window->period->from);
		$this->assertSame('2026-12-31', $window->period->to);
	}

	public function testTwoStepsBackReachTwoYearsEarlier(): void {
		$previous = self::window('2026-03-01', '2026-03-31')->previousYear()->previousYear();

		$this->assertSame('2024-03-01', $previous->period->from);
		$this->assertSame('2024-03-31', $previous->period->to);
	}

	public function testALeapDayEndStepsBackToTheLastDayOfFebruary(): void {
		$previous = self::window('2024-02-01', '2024-02-29')->previousYear();

		$this->assertSame('2023-02-01', $previous->period->from);
		$this->assertSame('2023-02-28', $previous->period->to);
	}

	public function testTheScopeForASourceReadsThatSourceInThisWindow(): void {
		$window = self::window('2026-01-01', '2026-12-31');
		$source = new ReportSectionSource(['dataSource' => ['register' => 'crm', 'schema' => 'lead'], 'dateField' => 'created'], []);

		$scope = $window->scopeFor($source);

		$this->assertSame($source, $scope->source);
		$this->assertSame($window, $scope->window);
	}

	public function testEachSourceGetsItsOwnScope(): void {
		$window = self::window('2026-01-01', '2026-12-31');
		$leads  = new ReportSectionSource(['dataSource' => ['register' => 'crm', 'schema' => 'lead']], []);
		$deals  = new ReportSectionSource(['dataSource' => ['register' => 'crm', 'schema' => 'deal']], []);

		$this->assertSame('lead', $window->scopeFor($leads)->source->schema);
		$this->assertSame('deal', $window->scopeFor($deals)->source->schema);
		$this->assertNotSame($window->scopeFor($leads), $window->scopeFor($leads));
	}
}//end class
