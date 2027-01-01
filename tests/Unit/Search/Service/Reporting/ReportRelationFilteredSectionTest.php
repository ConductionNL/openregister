<?php

/**
 * Tests for ReportRelationFilteredSection: each section type read through a relation path.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportRelationFilteredSection;
use OCA\OpenRegister\Search\Service\Reporting\ReportRelationGroups;
use OCA\OpenRegister\Search\Service\Reporting\ReportRelationRowFilter;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\ReportRelationFilteredSection::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportPeriod::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportRelationRowFilter::class)]
class ReportRelationFilteredSectionTest extends TestCase {
	private ReportRelationGroups&MockObject $groups;

	private ReportRelationFilteredSection $section;

	protected function setUp(): void {
		parent::setUp();
		$this->groups  = $this->createMock(type: ReportRelationGroups::class);
		$this->section = new ReportRelationFilteredSection(groups: $this->groups);
	}//end setUp()

	/**
	 * @param array<string, mixed> $section The report section.
	 *
	 * @return array<string, mixed> The call the section reads.
	 */
	private function call(array $section): array {
		return [
			'section' => $section,
			'period'  => new ReportPeriod(from: '2026-01-01', to: '2026-03-31'),
			'rows'    => ReportRelationRowFilter::split(filter: ['status' => 'open'], dateField: 'createdAt'),
		];
	}//end call()

	private function source(): ReportSectionSource {
		return new ReportSectionSource(
			template: ['dataSource' => ['type' => 'objects', 'register' => 'crm', 'schema' => 'lead']],
			section: []
		);
	}//end source()

	public function testATotalIsOneGroupNamedByTheSectionTitle(): void {
		$this->groups->method('total')->willReturn(5);

		$result = $this->section->data(source: $this->source(), call: $this->call(section: ['type' => 'total', 'title' => 'All leads']));

		self::assertSame(expected: ['groups' => [['key' => 'All leads', 'value' => 5]]], actual: $result);
	}//end testATotalIsOneGroupNamedByTheSectionTitle()

	public function testATotalWithoutATitleIsCalledTotal(): void {
		$this->groups->method('total')->willReturn(0);

		$result = $this->section->data(source: $this->source(), call: $this->call(section: ['type' => 'total']));

		self::assertSame(expected: 'Total', actual: $result['groups'][0]['key']);
		self::assertSame(expected: 0, actual: $result['groups'][0]['value']);
	}//end testATotalWithoutATitleIsCalledTotal()

	public function testASingleMetricIsRoundedToItsDecimals(): void {
		$this->groups->method('metricValue')->willReturn(2.34567);

		$result = $this->section->data(source: $this->source(), call: $this->call(section: ['type' => 'metric', 'title' => 'Average', 'decimals' => 2, 'unit' => 'days']));

		self::assertSame(expected: 2.35, actual: $result['groups'][0]['value']);
		self::assertSame(expected: 'Average', actual: $result['groups'][0]['key']);
		self::assertSame(expected: 2.35, actual: $result['metric']['value']);
		self::assertSame(expected: 'days', actual: $result['metric']['unit']);
	}//end testASingleMetricIsRoundedToItsDecimals()

	public function testAMetricWithoutAValueStaysEmptyAndIsCalledMetric(): void {
		$this->groups->method('metricValue')->willReturn(null);

		$result = $this->section->data(source: $this->source(), call: $this->call(section: ['type' => 'metric']));

		self::assertNull(actual: $result['groups'][0]['value']);
		self::assertSame(expected: 'Metric', actual: $result['groups'][0]['key']);
		self::assertNull(actual: $result['metric']['value']);
	}//end testAMetricWithoutAValueStaysEmptyAndIsCalledMetric()

	public function testAMetricGroupedByAFieldReturnsItsGroups(): void {
		$groups = [['key' => 'a', 'value' => 1.5]];
		$this->groups->expects($this->once())->method('metricGroups')->willReturn($groups);
		$this->groups->expects($this->never())->method('metricValue');

		$result = $this->section->data(source: $this->source(), call: $this->call(section: ['type' => 'metric', 'groupBy' => 'org.name']));

		self::assertSame(expected: $groups, actual: $result['groups']);
		self::assertNull(actual: $result['metric']['value']);
	}//end testAMetricGroupedByAFieldReturnsItsGroups()

	public function testASeriesFillsEveryBucketOfThePeriodAndCountsTheMissingOnesAsZero(): void {
		$this->groups->method('seriesCounts')->willReturnCallback(
			static fn (ReportSectionSource $source, array $call): array => ['2026-02' => 4, '2026-02-01' => 4]
		);

		$result = $this->section->data(source: $this->source(), call: $this->call(section: ['type' => 'series', 'interval' => 'month']));

		self::assertCount(expectedCount: 3, haystack: $result['groups']);
		self::assertSame(expected: [0, 4, 0], actual: array_column($result['groups'], 'value'));
	}//end testASeriesFillsEveryBucketOfThePeriodAndCountsTheMissingOnesAsZero()

	public function testAGroupedSectionShapesTheGroupsTheSourceCounted(): void {
		$this->groups->method('groups')->willReturn([['key' => 'a', 'value' => 2], ['key' => 'b', 'value' => 7]]);

		$result = $this->section->data(
			source: $this->source(),
			call: $this->call(section: ['type' => 'grouped', 'groupBy' => 'org.name', 'orderBy' => 'value', 'direction' => 'desc'])
		);

		self::assertSame(expected: ['b', 'a'], actual: array_column($result['groups'], 'key'));
	}//end testAGroupedSectionShapesTheGroupsTheSourceCounted()

	public function testAPivotCarriesItsRowTotalsAsTheGroups(): void {
		$pivot = ['rowTotals' => [['key' => 'a', 'value' => 3]], 'columns' => [], 'rows' => []];
		$this->groups->expects($this->once())->method('pivot')->willReturn($pivot);

		$result = $this->section->data(
			source: $this->source(),
			call: $this->call(section: ['type' => 'grouped', 'groupBy' => 'org.name', 'columnBy' => 'status'])
		);

		self::assertSame(expected: $pivot['rowTotals'], actual: $result['groups']);
		self::assertSame(expected: $pivot, actual: $result['pivot']);
		self::assertArrayHasKey(key: 'table', array: $result);
	}//end testAPivotCarriesItsRowTotalsAsTheGroups()

	public function testAGroupedSectionWithoutAGroupByIsRefused(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'supported in a series, a total, a grouped and a metric section');

		$this->section->data(source: $this->source(), call: $this->call(section: ['type' => 'grouped']));
	}//end testAGroupedSectionWithoutAGroupByIsRefused()

	public function testAnUnsupportedTypeIsRefused(): void {
		$this->expectException(exception: InvalidArgumentException::class);

		$this->section->data(source: $this->source(), call: $this->call(section: ['type' => 'table', 'groupBy' => 'org.name']));
	}//end testAnUnsupportedTypeIsRefused()
}//end class
