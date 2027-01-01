<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportReadWindow;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\TestCase;

/**
 * ReportReadWindow: the period a report reads and the day it is read, and the windows they give.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md
 */
final class ReportReadWindowTest extends TestCase {

	public function testTheWindowKeepsThePeriodAndTheDayItWasMadeWith(): void {
		$period = new ReportPeriod('2026-01-01', '2026-03-31');
		$today  = new DateTimeImmutable('2026-12-29');

		$window = new ReportReadWindow(period: $period, today: $today);

		$this->assertSame($period, $window->period);
		$this->assertSame($today, $window->today);
	}//end testTheWindowKeepsThePeriodAndTheDayItWasMadeWith()

	public function testThePreviousYearMovesThePeriodBackAndKeepsTheDay(): void {
		$today  = new DateTimeImmutable('2026-12-29');
		$window = new ReportReadWindow(period: new ReportPeriod('2026-01-01', '2026-03-31'), today: $today);

		$previous = $window->previousYear();

		$this->assertSame('2025-01-01', $previous->period->from);
		$this->assertSame('2025-03-31', $previous->period->to);
		$this->assertSame($today, $previous->today);
		$this->assertSame('2026-01-01', $window->period->from, 'The original window is not changed.');
	}//end testThePreviousYearMovesThePeriodBackAndKeepsTheDay()

	public function testAPeriodGivesAWindowForTheDayItIsReadOn(): void {
		$today  = new DateTimeImmutable('2026-12-29');
		$period = new ReportPeriod('2026-04-01', '2026-06-30');

		$window = $period->readWindow($today);

		$this->assertSame($period, $window->period);
		$this->assertSame($today, $window->today);
	}//end testAPeriodGivesAWindowForTheDayItIsReadOn()

	public function testTheScopeForASourceCarriesTheSourceAndThisWindow(): void {
		$source = new ReportSectionSource(['dataSource' => ['register' => 'zaken', 'schema' => 'case'], 'dateField' => 'ingediend'], []);
		$window = new ReportReadWindow(period: new ReportPeriod('2026-01-01', '2026-03-31'), today: new DateTimeImmutable('2026-12-29'));

		$scope = $window->scopeFor($source);

		$this->assertSame($source, $scope->source);
		$this->assertSame($window, $scope->window);
	}//end testTheScopeForASourceCarriesTheSourceAndThisWindow()
}//end class
