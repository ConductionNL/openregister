<?php

/**
 * Unit test of counting a report section's objects that meet a condition.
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

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use DateTimeZone;
use Generator;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Service\Reporting\ReportCondition;
use OCA\OpenRegister\Search\Service\Reporting\ReportConditionCount;
use OCA\OpenRegister\Search\Service\Reporting\ReportReadScope;
use OCA\OpenRegister\Search\Service\Reporting\ReportReadWindow;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowReader;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use PHPUnit\Framework\TestCase;

/**
 * Counts the objects the row reader gives, which are the ones the caller may read.
 *
 * @spec openspec/changes/report-conditions-classify-rows/specs/rapportage-bi-export/spec.md
 */
class ReportConditionCountTest extends TestCase {

	/**
	 * The objects the reader gives: the caller's readable objects only.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const ROWS = [
		['category' => 'a', 'deadline' => '2026-12-01', 'doneAt' => null],
		['category' => 'a', 'deadline' => '2026-12-01', 'doneAt' => '2026-11-30'],
		['category' => 'b', 'deadline' => '2026-12-20', 'doneAt' => null],
		['category' => 'b', 'deadline' => '2027-01-20', 'doneAt' => null],
		['category' => ['not', 'scalar'], 'deadline' => '2026-12-02', 'doneAt' => null],
	];

	/**
	 * The fields the reader was asked for.
	 *
	 * @var array<int, string>
	 */
	private array $askedFields = [];

	/**
	 * A counter over a reader that yields ROWS for the source filter.
	 *
	 * @param array<string, mixed> $expectedFilter The filter the reader must receive.
	 *
	 * @return ReportConditionCount
	 */
	private function counter(array $expectedFilter): ReportConditionCount {
		$reader = $this->createMock(ReportRowReader::class);
		$reader->expects($this->once())->method('pair')->with('zaken', 'case')->willReturn([new Register(), new Schema()]);
		$reader->expects($this->once())->method('rows')->willReturnCallback(
			function (Register $register, Schema $schema, array $filter, array $fields) use ($expectedFilter): Generator {
				$this->assertSame($expectedFilter, $filter);
				$this->askedFields = $fields;
				yield from self::ROWS;
			}
		);

		return new ReportConditionCount(reader: $reader);
	}//end counter()

	/**
	 * The section's data source.
	 *
	 * @return ReportSectionSource
	 */
	private static function source(): ReportSectionSource {
		return new ReportSectionSource(['dataSource' => ['register' => 'zaken', 'schema' => 'case']], []);
	}//end source()

	/**
	 * The period the counts cover.
	 *
	 * @return ReportPeriod
	 */
	private static function period(): ReportPeriod {
		return new ReportPeriod('2026-01-01', '2026-12-31');
	}//end period()

	/**
	 * The render date.
	 *
	 * @return DateTimeImmutable
	 */
	private static function today(): DateTimeImmutable {
		return new DateTimeImmutable('2026-12-25 10:00:00', new DateTimeZone('Europe/Amsterdam'));
	}//end today()

	/**
	 * Overdue objects are counted from the reader's rows, with the source filter.
	 *
	 * @return void
	 */
	public function testCountsTheReadableObjectsThatMeetTheCondition(): void {
		$counter = $this->counter(expectedFilter: self::period()->narrow(filter: [], field: self::source()->dateField));

		$scope = new ReportReadScope(self::source(), new ReportReadWindow(self::period(), self::today()));
		$count = $counter->count($scope, new ReportCondition('doneAt IS NULL AND deadline < TODAY'));

		$this->assertSame(3, $count);
		$this->assertSame(['doneAt', 'deadline'], $this->askedFields);
	}//end testCountsTheReadableObjectsThatMeetTheCondition()

	/**
	 * Grouped counts carry one key per value of the group field.
	 *
	 * @return void
	 */
	public function testGroupedCountsPerValueOfTheGroupField(): void {
		$counter = $this->counter(expectedFilter: self::period()->narrow(filter: [], field: self::source()->dateField));

		$scope = (new ReportReadScope(self::source(), new ReportReadWindow(self::period(), self::today())))->groupedBy('category');
		$counts = $counter->groupCounts($scope, new ReportCondition('doneAt IS NULL AND deadline < TODAY'));

		$this->assertSame(['a' => 1, 'b' => 1, '' => 1], $counts);
		$this->assertSame(['doneAt', 'deadline', 'category'], $this->askedFields);
	}//end testGroupedCountsPerValueOfTheGroupField()

	/**
	 * Nothing meets the condition: zero, not an error.
	 *
	 * @return void
	 */
	public function testNoMatchIsZero(): void {
		$counter = $this->counter(expectedFilter: self::period()->narrow(filter: [], field: self::source()->dateField));

		$scope = new ReportReadScope(self::source(), new ReportReadWindow(self::period(), self::today()));
		$this->assertSame(0, $counter->count($scope, new ReportCondition("category = 'z'")));
	}//end testNoMatchIsZero()

	/**
	 * Each group's totals hold the readable objects and those meeting the condition.
	 *
	 * @return void
	 */
	public function testGroupTotalsCountTheReadableObjectsAndThoseMeetingTheCondition(): void {
		$counter = $this->counter(expectedFilter: self::period()->narrow(filter: [], field: self::source()->dateField));

		$scope = (new ReportReadScope(self::source(), new ReportReadWindow(self::period(), self::today())))->groupedBy('category');
		$totals = $counter->groupTotals($scope, new ReportCondition('doneAt IS NULL AND deadline < TODAY'));

		$this->assertSame(
			[
				'a' => ['count' => 2, 'matching' => 1],
				'b' => ['count' => 2, 'matching' => 1],
				'' => ['count' => 1, 'matching' => 1],
			],
			$totals
		);
	}//end testGroupTotalsCountTheReadableObjectsAndThoseMeetingTheCondition()

	/**
	 * A group nothing meets the condition in has a total but no conditional count, and stays out of the counts.
	 *
	 * @return void
	 */
	public function testAGroupWithoutAMatchKeepsItsTotalAndStaysOutOfTheCounts(): void {
		$scope = (new ReportReadScope(self::source(), new ReportReadWindow(self::period(), self::today())))->groupedBy('category');
		$filter = self::period()->narrow(filter: [], field: self::source()->dateField);

		$totals = $this->counter(expectedFilter: $filter)->groupTotals($scope, new ReportCondition("category = 'a'"));
		$this->assertSame(['count' => 2, 'matching' => 2], $totals['a']);
		$this->assertSame(['count' => 2, 'matching' => 0], $totals['b']);

		$counts = $this->counter(expectedFilter: $filter)->groupCounts($scope, new ReportCondition("category = 'a'"));
		$this->assertSame(['a' => 2], $counts);
	}//end testAGroupWithoutAMatchKeepsItsTotalAndStaysOutOfTheCounts()
}//end class
