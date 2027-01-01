<?php

/**
 * Unit test of the classify section: one label per object, counts and percentages.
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
use InvalidArgumentException;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator;
use OCA\OpenRegister\Search\Service\Reporting\ReportClassifier;
use OCA\OpenRegister\Search\Service\Reporting\ReportConditionCount;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowReader;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowSections;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Search\Service\Reporting\ReportReadScope;
use OCA\OpenRegister\Search\Service\Reporting\ReportReadWindow;
use OCA\OpenRegister\Kernel\Contracts\Core\AggregationRunnerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every object counts under the first rule it meets, or under `otherwise`.
 *
 * @spec openspec/changes/report-conditions-classify-rows/specs/rapportage-bi-export/spec.md
 */
class ReportClassifierTest extends TestCase {

	/**
	 * The publication rules of the example in the spec.
	 *
	 * @var array<string, mixed>
	 */
	private const SECTION = [
		'type' => 'classify',
		'rules' => [
			['label' => 'no deadline', 'condition' => 'deadline IS NULL'],
			['label' => 'on time', 'condition' => 'doneAt <= deadline'],
			['label' => 'late', 'condition' => 'doneAt > deadline'],
			['label' => 'overdue', 'condition' => 'deadline < TODAY'],
			['label' => 'not done', 'condition' => 'doneAt IS NULL'],
		],
		'otherwise' => 'unknown',
	];

	/**
	 * The objects the reader gives.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const ROWS = [
		['category' => 'a', 'deadline' => '2026-12-10', 'doneAt' => '2026-12-09'],
		['category' => 'a', 'deadline' => '2026-12-10', 'doneAt' => '2026-12-11'],
		['category' => 'a', 'deadline' => '2026-12-10', 'doneAt' => null],
		['category' => 'b', 'deadline' => '2027-01-10', 'doneAt' => null],
		['category' => 'b', 'deadline' => null, 'doneAt' => null],
		['category' => 'b', 'deadline' => '2027-01-10', 'doneAt' => 'soon'],
	];

	/**
	 * The render date.
	 *
	 * @return DateTimeImmutable
	 */
	private static function today(): DateTimeImmutable {
		return new DateTimeImmutable('2026-12-25 10:00:00', new DateTimeZone('Europe/Amsterdam'));
	}//end today()

	/**
	 * Each object gets the first label it meets.
	 *
	 * @return void
	 */
	public function testEachObjectGetsTheFirstLabelItMeets(): void {
		$classifier = new ReportClassifier(self::SECTION);
		$labels = array_map(fn (array $row): string => $classifier->labelOf($row, self::today()), self::ROWS);

		$this->assertSame(['on time', 'late', 'overdue', 'not done', 'no deadline', 'unknown'], $labels);
		$this->assertSame(['no deadline', 'on time', 'late', 'overdue', 'not done', 'unknown'], $classifier->labels());
		$this->assertSame(['deadline', 'doneAt'], $classifier->fields());
	}//end testEachObjectGetsTheFirstLabelItMeets()

	/**
	 * A section query over a reader that yields ROWS.
	 *
	 * @return ReportSectionQuery
	 */
	private function query(): ReportRowSections {
		$reader = $this->createMock(ReportRowReader::class);
		$reader->method('pair')->willReturn([new Register(), new Schema()]);
		$reader->method('rows')->willReturnCallback(
			static function (): Generator {
				yield from self::ROWS;
			}
		);
		$runner = $this->createMock(AggregationRunnerInterface::class);
		$runner->expects($this->never())->method('runAdhocByRef');

		return new ReportRowSections(
			new ReportSectionQuery(new AggregationControllerServices($runner, $this->createMock(TimeseriesRequestValidator::class))),
			new ReportConditionCount($reader)
		);
	}//end query()

	/**
	 * The section's data source.
	 *
	 * @return ReportSectionSource
	 */
	private static function source(): ReportSectionSource {
		return new ReportSectionSource(['dataSource' => ['register' => 'zaken', 'schema' => 'case']], []);
	}//end source()

	/**
	 * The label counts add up to the number of objects, with a percentage each.
	 *
	 * @return void
	 */
	public function testTheLabelCountsAddUpToTheObjects(): void {
		$data = $this->query()->data(
			new ReportReadScope(self::source(), new ReportReadWindow(new ReportPeriod('2026-01-01', '2026-12-31'), self::today())),
			self::SECTION
		);

		$this->assertSame(count(self::ROWS), array_sum(array_column($data['groups'], 'value')));
		$this->assertSame(['Label', 'Count', '%'], $data['table']['columns']);
		$this->assertSame(['on time', 1, 16.7], $data['table']['rows'][1]);
		$this->assertSame(['unknown', 1, 16.7], $data['table']['rows'][5]);
	}//end testTheLabelCountsAddUpToTheObjects()

	/**
	 * Grouped, each group carries a count and a percentage per label and its total.
	 *
	 * @return void
	 */
	public function testGroupedGivesTheLabelCountsPerGroup(): void {
		$section = (self::SECTION + ['groupBy' => 'category']);
		$data = $this->query()->data(
			new ReportReadScope(self::source(), new ReportReadWindow(new ReportPeriod('2026-01-01', '2026-12-31'), self::today())),
			$section
		);

		$this->assertSame('category', $data['table']['columns'][0]);
		$this->assertSame('on time (%)', $data['table']['columns'][4]);
		$this->assertSame('Total', $data['table']['columns'][13]);
		$this->assertSame(['a', 0, 0.0, 1, 33.3, 1, 33.3, 1, 33.3, 0, 0.0, 0, 0.0, 3], $data['table']['rows'][0]);
		$this->assertSame(['b', 1, 33.3, 0, 0.0, 0, 0.0, 0, 0.0, 1, 33.3, 1, 33.3, 3], $data['table']['rows'][1]);
	}//end testGroupedGivesTheLabelCountsPerGroup()

	/**
	 * With no objects, counts are zero and percentages empty.
	 *
	 * @return void
	 */
	public function testNoObjectsGiveZeroCountsAndNoPercentages(): void {
		$table = (new ReportClassifier(self::SECTION))->table(['' => []], null);

		$this->assertSame(['on time', 0, null], $table['rows'][1]);
	}//end testNoObjectsGiveZeroCountsAndNoPercentages()

	/**
	 * Malformed rules are refused.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function malformed(): array {
		return [
			'no rules' => [['type' => 'classify']],
			'rule without condition' => [['rules' => [['label' => 'x']]]],
			'rule not an object' => [['rules' => ['x']]],
			'repeated label' => [['rules' => [['label' => 'x', 'condition' => 'a = 1'], ['label' => 'x', 'condition' => 'a = 2']]]],
			'otherwise repeats a label' => [['rules' => [['label' => 'x', 'condition' => 'a = 1']], 'otherwise' => 'x']],
		];
	}//end malformed()

	/**
	 * A malformed classify section is refused.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return void
	 */
	#[DataProvider('malformed')]
	public function testMalformedRulesAreRefused(array $section): void {
		$this->expectException(InvalidArgumentException::class);

		new ReportClassifier($section);
	}//end testMalformedRulesAreRefused()
}//end class
