<?php

/**
 * ReportSectionQuery with a current-value filter wired: total and grouped output, and the refusal without one.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/report-current-value-match/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.MissingReturn -- PHPUnit fixtures and tests; the signature IS the contract.

use InvalidArgumentException;
use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator;
use OCA\OpenRegister\Search\Service\Reporting\ReportCurrentValueFilter;
use OCA\OpenRegister\Search\Service\Reporting\ReportRelatedReaders;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionReaders;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Kernel\Contracts\Core\AggregationRunnerInterface;
use PHPUnit\Framework\TestCase;

final class ReportSectionQueryCurrentValueTest extends TestCase {
	private const RULE = [
		'schema' => 'lesson',
		'match' => ['lessonSlug' => 'slug'],
		'compare' => ['field' => 'lessonVersion', 'relatedField' => 'version', 'operator' => '>='],
	];

	private function query(?ReportCurrentValueFilter $filter): ReportSectionQuery {
		$services = new AggregationControllerServices(
			$this->createMock(AggregationRunnerInterface::class),
			$this->createMock(TimeseriesRequestValidator::class)
		);

		return new ReportSectionQuery(services: $services, readers: new ReportSectionReaders(related: new ReportRelatedReaders(current: $filter)));
	}//end query()

	private function filter(): ReportCurrentValueFilter {
		$filter = $this->createMock(ReportCurrentValueFilter::class);
		$filter->method('rows')->willReturn([
			['userId' => 'anna', 'lessonSlug' => 'a'],
			['userId' => 'anna', 'lessonSlug' => 'b'],
			['userId' => 'bram', 'lessonSlug' => 'a'],
		]);

		return $filter;
	}//end filter()

	private static function source(): ReportSectionSource {
		return new ReportSectionSource(['dataSource' => ['register' => 'learning', 'schema' => 'completion'], 'dateField' => 'doneAt'], []);
	}//end source()

	public function testATotalCountsTheRowsThatMeetTheirRelatedObject(): void {
		$section = ['type' => 'total', 'title' => 'Current', 'currentValue' => self::RULE];
		$data = $this->query($this->filter())->data(self::source(), $section, new ReportPeriod('2026-01-01', '2026-03-31'));

		$this->assertSame(['groups' => [['key' => 'Current', 'value' => 3]]], $data);
	}//end testATotalCountsTheRowsThatMeetTheirRelatedObject()

	public function testAGroupedSectionCountsPerGroupAndKeepsListedRows(): void {
		$section = ['type' => 'grouped', 'groupBy' => 'userId', 'rows' => ['carl'], 'currentValue' => self::RULE];
		$data = $this->query($this->filter())->data(self::source(), $section, new ReportPeriod('2026-01-01', '2026-03-31'));

		$this->assertSame(
			[['key' => 'carl', 'value' => 0], ['key' => 'anna', 'value' => 2], ['key' => 'bram', 'value' => 1]],
			$data['groups']
		);
	}//end testAGroupedSectionCountsPerGroupAndKeepsListedRows()

	public function testAGroupedSectionIsOrderedAndCutAsItAsks(): void {
		$section = ['type' => 'grouped', 'groupBy' => 'userId', 'metric' => 'avg', 'limit' => 1, 'currentValue' => self::RULE];
		$data = $this->query($this->filter())->data(self::source(), $section, new ReportPeriod('2026-01-01', '2026-03-31'));

		// The figures are counts whatever metric the section names, so the rest row sums them.
		$this->assertSame(
			[['key' => 'anna', 'value' => 2], ['key' => 'other', 'value' => 1, 'other' => true]],
			$data['groups']
		);
	}//end testAGroupedSectionIsOrderedAndCutAsItAsks()

	public function testASectionWithoutAWiredFilterIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('not available here');
		$this->query(null)->data(self::source(), ['type' => 'total', 'currentValue' => self::RULE], new ReportPeriod('2026-01-01', '2026-03-31'));
	}//end testASectionWithoutAWiredFilterIsRefused()
}//end class
