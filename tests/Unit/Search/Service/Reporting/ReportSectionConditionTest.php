<?php

/**
 * Unit test of a metric or grouped report section with a `condition`.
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
use InvalidArgumentException;
use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Kernel\Contracts\Core\AggregationRunnerInterface;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator;
use OCA\OpenRegister\Search\Service\Reporting\ReportCondition;
use OCA\OpenRegister\Search\Service\Reporting\ReportConditionCount;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportReadScope;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowSections;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Search\Service\Reporting\ReportReadWindow;
use PHPUnit\Framework\TestCase;

/**
 * A section's `condition` counts through the condition counter, never the aggregation query.
 *
 * @spec openspec/changes/report-conditions-classify-rows/specs/rapportage-bi-export/spec.md
 */
class ReportSectionConditionTest extends TestCase {

	/**
	 * A section query whose aggregation runner must not be called.
	 *
	 * @param ReportConditionCount|null $conditions The condition counter.
	 *
	 * @return ReportSectionQuery
	 */
	private function query(?ReportConditionCount $conditions): ReportRowSections {
		$runner = $this->createMock(AggregationRunnerInterface::class);
		$runner->expects($this->never())->method('runAdhocByRef');

		return new ReportRowSections(
			new ReportSectionQuery(new AggregationControllerServices($runner, $this->createMock(TimeseriesRequestValidator::class))),
			$conditions
		);
	}//end query()

	/**
	 * The section's data source.
	 *
	 * @return ReportSectionSource
	 */
	private static function source(): ReportSectionSource {
		return new ReportSectionSource(['dataSource' => ['register' => 'zaken', 'schema' => 'case'], 'dateField' => 'ingediend'], []);
	}//end source()

	/**
	 * A metric with a condition is the number of objects meeting it, in the period, on the render date.
	 *
	 * @return void
	 */
	public function testAMetricWithAConditionCountsTheObjectsMeetingIt(): void {
		$today = new DateTimeImmutable('2026-12-25');
		$counter = $this->createMock(ReportConditionCount::class);
		$counter->expects($this->once())->method('count')->willReturnCallback(
			function (ReportReadScope $scope, ReportCondition $condition) use ($today): int {
				$this->assertSame(['ingediend' => ['gte' => '2026-01-01', 'lt' => '2026-04-01']], $scope->filter());
				$this->assertSame(['doneAt', 'deadline'], $condition->fields());
				$this->assertSame($today, $scope->today());
				return 7;
			}
		);

		$section = ['type' => 'metric', 'title' => 'Overdue', 'condition' => 'doneAt IS NULL AND deadline < TODAY'];
		$data = $this->query($counter)->data(
			new ReportReadScope(self::source(), new ReportReadWindow(new ReportPeriod('2026-01-01', '2026-03-31'), $today)),
			$section
		);

		$this->assertSame([['key' => 'Overdue', 'value' => 7]], $data['groups']);
		$this->assertSame(7, $data['metric']['value']);
		$this->assertSame(0, $data['metric']['decimals']);
	}//end testAMetricWithAConditionCountsTheObjectsMeetingIt()

	/**
	 * A grouped section with a condition lists the counts per group, listed rows first.
	 *
	 * @return void
	 */
	public function testAGroupedSectionWithAConditionCountsPerGroup(): void {
		$counter = $this->createMock(ReportConditionCount::class);
		$counter->expects($this->once())->method('groupCounts')->willReturn(['b' => 2, 'a' => 1]);

		$section = ['type' => 'grouped', 'groupBy' => 'category', 'rows' => ['a', 'c'], 'condition' => 'doneAt <= deadline'];
		$data = $this->query($counter)->data(
			new ReportReadScope(self::source(), new ReportReadWindow(new ReportPeriod('2026-01-01', '2026-03-31'), new DateTimeImmutable('2026-12-25'))),
			$section
		);

		$this->assertSame(
			['groups' => [['key' => 'a', 'value' => 1], ['key' => 'c', 'value' => 0], ['key' => 'b', 'value' => 2]]],
			$data
		);
	}//end testAGroupedSectionWithAConditionCountsPerGroup()

	/**
	 * A grouped section with a condition is ordered and cut like every grouped path, the rest summed in one row.
	 *
	 * @return void
	 */
	public function testAGroupedSectionWithAConditionIsRankedAndCut(): void {
		$counter = $this->createMock(ReportConditionCount::class);
		$counter->expects($this->once())->method('groupCounts')->willReturn(['a' => 1, 'b' => 5, 'c' => 3]);

		$section = ['type' => 'grouped', 'groupBy' => 'category', 'orderBy' => 'value', 'direction' => 'desc', 'limit' => 1, 'other' => 'Rest', 'condition' => 'doneAt <= deadline'];
		$data = $this->query($counter)->data(
			new ReportReadScope(self::source(), new ReportReadWindow(new ReportPeriod('2026-01-01', '2026-03-31'), new DateTimeImmutable('2026-12-25'))),
			$section
		);

		$this->assertSame('b', $data['groups'][0]['key']);
		$this->assertSame(5, $data['groups'][0]['value']);
		$this->assertCount(2, $data['groups']);
		$this->assertSame(4, $data['groups'][1]['value']);
	}//end testAGroupedSectionWithAConditionIsRankedAndCut()

	/**
	 * Without a counter a condition is refused rather than ignored.
	 *
	 * @return void
	 */
	public function testAConditionWithoutACounterIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);

		$this->query(null)->data(
			new ReportReadScope(self::source(), new ReportReadWindow(new ReportPeriod('2026-01-01', '2026-01-31'), new DateTimeImmutable('2026-12-25'))),
			['type' => 'metric', 'condition' => 'a = 1']
		);
	}//end testAConditionWithoutACounterIsRefused()

	/**
	 * With `conditionalShare` each group carries its objects, those meeting the condition and their share.
	 *
	 * @return void
	 */
	public function testConditionalShareGivesEachGroupItsCountsAndShare(): void {
		$counter = $this->createMock(ReportConditionCount::class);
		$counter->method('groupCounts')->willReturn(['a' => 1, 'b' => 3]);
		$counter->expects($this->once())->method('groupTotals')->willReturn([
			'a' => ['count' => 4, 'matching' => 1],
			'b' => ['count' => 3, 'matching' => 3],
			'c' => ['count' => 5, 'matching' => 0],
		]);

		$section = [
			'type' => 'grouped',
			'groupBy' => 'category',
			'rows' => ['a', 'b', 'd'],
			'condition' => 'doneAt <= deadline',
			'conditionalShare' => true,
		];
		$data = $this->query($counter)->data(
			new ReportReadScope(self::source(), new ReportReadWindow(new ReportPeriod('2026-01-01', '2026-03-31'), new DateTimeImmutable('2026-12-25'))),
			$section
		);

		$this->assertSame(
			[
				['key' => 'a', 'value' => 1, 'count' => 4, 'conditionalCount' => 1, 'conditionalShare' => 0.25],
				['key' => 'b', 'value' => 3, 'count' => 3, 'conditionalCount' => 3, 'conditionalShare' => 1.0],
				['key' => 'd', 'value' => 0, 'count' => 0, 'conditionalCount' => 0, 'conditionalShare' => 0.0],
			],
			$data['groups']
		);
	}//end testConditionalShareGivesEachGroupItsCountsAndShare()

	/**
	 * Without `conditionalShare` the groups keep only their key and value, and the totals are not read.
	 *
	 * @return void
	 */
	public function testWithoutConditionalShareTheTotalsAreNotRead(): void {
		$counter = $this->createMock(ReportConditionCount::class);
		$counter->method('groupCounts')->willReturn(['a' => 1]);
		$counter->expects($this->never())->method('groupTotals');

		$data = $this->query($counter)->data(
			new ReportReadScope(self::source(), new ReportReadWindow(new ReportPeriod('2026-01-01', '2026-03-31'), new DateTimeImmutable('2026-12-25'))),
			['type' => 'grouped', 'groupBy' => 'category', 'condition' => 'doneAt <= deadline', 'conditionalShare' => false]
		);

		$this->assertSame([['key' => 'a', 'value' => 1]], $data['groups']);
	}//end testWithoutConditionalShareTheTotalsAreNotRead()

	/**
	 * `conditionalShare` is refused where a group has no counts of its own.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param string               $message A part of the refusal.
	 *
	 * @return void
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('refusedSections')]
	public function testConditionalShareIsRefusedWhereItCannotBeGiven(array $section, string $message): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($message);

		$this->query($this->createMock(ReportConditionCount::class))->assertConfig($section);
	}//end testConditionalShareIsRefusedWhereItCannotBeGiven()

	/**
	 * The sections `conditionalShare` is refused on.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function refusedSections(): array {
		return [
			'without a condition' => [
				['key' => 'late', 'type' => 'grouped', 'conditionalShare' => true],
				'needs a grouped section with a condition',
			],
			'on a metric' => [
				['key' => 'late', 'type' => 'metric', 'condition' => 'a = 1', 'conditionalShare' => true],
				'needs a grouped section with a condition',
			],
			'with a limit' => [
				['key' => 'late', 'condition' => 'a = 1', 'limit' => 3, 'conditionalShare' => true],
				'cannot be combined with emptyLabel or limit',
			],
			'with an empty label' => [
				['key' => 'late', 'condition' => 'a = 1', 'emptyLabel' => 'None', 'conditionalShare' => true],
				'cannot be combined with emptyLabel or limit',
			],
			'not a boolean' => [['key' => 'late', 'condition' => 'a = 1', 'conditionalShare' => 'yes'], 'true or false'],
		];
	}//end refusedSections()
}//end class
