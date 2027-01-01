<?php

/**
 * ReportReadScopeTest
 *
 * Unit tests for the report read scope and window.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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

use DateTimeImmutable;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportReadScope;
use OCA\OpenRegister\Search\Service\Reporting\ReportReadWindow;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\ReportReadScope::class)]
#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\ReportReadWindow::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportPeriod::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource::class)]
final class ReportReadScopeTest extends TestCase {

	private function source(array $filters = []): ReportSectionSource {
		return new ReportSectionSource(
			template: ['dataSource' => ['register' => 'zaken', 'schema' => 'cases']],
			section: ['filters' => $filters]
		);
	}

	private function window(): ReportReadWindow {
		return new ReportReadWindow(period: new ReportPeriod('2026-01-01', '2026-03-31'), today: new DateTimeImmutable('2026-12-29'));
	}

	public function testTheWindowKeepsItsPeriodAndToday(): void {
		$window = $this->window();

		$this->assertSame('2026-01-01', $window->period->from);
		$this->assertSame('2026-12-29', $window->today->format('Y-m-d'));
	}

	public function testThePreviousYearWindowStepsThePeriodBackAndKeepsToday(): void {
		$previous = $this->window()->previousYear();

		$this->assertSame(['2025-01-01', '2025-03-31'], [$previous->period->from, $previous->period->to]);
		$this->assertSame('2026-12-29', $previous->today->format('Y-m-d'));
	}

	public function testAScopeIsBuiltFromTheWindowForASource(): void {
		$source = $this->source();
		$scope  = $this->window()->scopeFor(source: $source);

		$this->assertSame($source, $scope->source);
		$this->assertSame('2026-01-01', $scope->period()->from);
		$this->assertSame('2026-12-29', $scope->today()->format('Y-m-d'));
		$this->assertNull($scope->groupBy());
		$this->assertSame([], $scope->sets());
	}

	public function testGroupedByAndWithSetsReturnCopiesAndLeaveTheOriginalAlone(): void {
		$scope   = $this->window()->scopeFor(source: $this->source());
		$grouped = $scope->groupedBy(groupBy: 'status');
		$withSet = $grouped->withSets(sets: [['name' => 'open']]);

		$this->assertNull($scope->groupBy());
		$this->assertSame('status', $grouped->groupBy());
		$this->assertSame([], $grouped->sets());
		$this->assertSame('status', $withSet->groupBy());
		$this->assertSame([['name' => 'open']], $withSet->sets());
		$this->assertNull($withSet->groupedBy(groupBy: null)->groupBy());
	}

	public function testTheFilterNarrowsTheSourceFilterToThePeriodOnTheDateField(): void {
		$scope  = $this->window()->scopeFor(source: $this->source(filters: ['status' => 'open']));
		$filter = $scope->filter();

		$this->assertSame('open', $filter['status']);
		$this->assertSame('2026-01-01', $filter[$scope->source->dateField]['gte']);
		$this->assertArrayHasKey('lt', $filter[$scope->source->dateField]);
		$this->assertSame('2026-04-01', $filter[$scope->source->dateField]['lt']);
	}

	public function testAConditionAlreadyOnTheDateFieldIsKeptBesideThePeriod(): void {
		$probe = $this->source();
		$field = $probe->dateField;
		$scope = $this->window()->scopeFor(source: $this->source(filters: [$field => ['ne' => '2026-02-02']]));

		$this->assertSame('2026-02-02', $scope->filter()[$field]['ne']);
		$this->assertSame('2026-01-01', $scope->filter()[$field]['gte']);
	}
}
