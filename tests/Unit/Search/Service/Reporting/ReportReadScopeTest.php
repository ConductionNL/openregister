<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ReportReadScope directly: one group until it is grouped, no sections
 * rendered until it is told them, both set on a copy that leaves the scope
 * itself as it was, the source filter narrowed to the period on the source's
 * date field, and the period and render date of its window.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportReadScope;
use OCA\OpenRegister\Search\Service\Reporting\ReportReadWindow;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Search\Service\Reporting\ReportReadScope
 * @uses   \OCA\OpenRegister\Search\Service\Reporting\ReportPeriod
 * @uses   \OCA\OpenRegister\Search\Service\Reporting\ReportReadWindow
 * @uses   \OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource
 */
final class ReportReadScopeTest extends TestCase {

	private static function scope(array $template=[], array $section=[]): ReportReadScope {
		$source = new ReportSectionSource($template + ['dataSource' => ['register' => 'crm', 'schema' => 'lead']], $section);
		$window = new ReportReadWindow(new ReportPeriod('2026-01-01', '2026-03-31'), new DateTimeImmutable('2026-04-02'));

		return new ReportReadScope($source, $window);
	}

	public function testAFreshScopeIsOneGroupWithNoSectionsRendered(): void {
		$scope = self::scope();

		$this->assertNull($scope->groupBy());
		$this->assertSame([], $scope->sets());
	}

	public function testGroupingIsSetOnACopy(): void {
		$scope   = self::scope();
		$grouped = $scope->groupedBy('status');

		$this->assertNotSame($scope, $grouped);
		$this->assertSame('status', $grouped->groupBy());
		$this->assertNull($scope->groupBy());
		$this->assertNull($grouped->groupedBy(null)->groupBy());
	}

	public function testRenderedSectionsAreSetOnACopyAndKeepTheGrouping(): void {
		$sets  = ['won' => ['uuid-1', 'uuid-2']];
		$scope = self::scope()->groupedBy('owner');
		$known = $scope->withSets($sets);

		$this->assertSame($sets, $known->sets());
		$this->assertSame('owner', $known->groupBy());
		$this->assertSame([], $scope->sets());
	}

	public function testTheFilterIsTheSourceFilterNarrowedToThePeriodOnItsDateField(): void {
		$scope = self::scope(['dataSource' => ['register' => 'crm', 'schema' => 'lead', 'filters' => ['status' => 'open']], 'dateField' => 'created']);

		$this->assertSame(
			['status' => 'open', 'created' => ['gte' => '2026-01-01', 'lt' => '2026-04-01']],
			$scope->filter()
		);
	}

	public function testAnEqualityOnTheDateFieldIsKeptBesideThePeriod(): void {
		$scope = self::scope(['dateField' => 'closed'], ['filters' => ['closed' => '2026-02-01']]);

		$this->assertSame(['closed' => ['eq' => '2026-02-01', 'gte' => '2026-01-01', 'lt' => '2026-04-01']], $scope->filter());
	}

	public function testThePeriodAndRenderDateComeFromTheWindow(): void {
		$scope = self::scope();

		$this->assertSame($scope->window->period, $scope->period());
		$this->assertSame('2026-01-01', $scope->period()->from);
		$this->assertSame('2026-04-02', $scope->today()->format('Y-m-d'));
	}
}//end class
