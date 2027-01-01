<?php

/**
 * Unit test of the rows section: columns, sort, limit and the cut note.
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
use Generator;
use InvalidArgumentException;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator;
use OCA\OpenRegister\Search\Service\Reporting\HtmlReportWriter;
use OCA\OpenRegister\Search\Service\Reporting\ReportConditionCount;
use OCA\OpenRegister\Search\Service\Reporting\ReportContent;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowList;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowReader;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowSections;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Search\Service\Reporting\SpreadsheetReportWriter;
use OCA\OpenRegister\Search\Service\Reporting\ReportReadScope;
use OCA\OpenRegister\Search\Service\Reporting\ReportReadWindow;
use OCA\OpenRegister\Kernel\Contracts\Core\AggregationRunnerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each object is one row with exactly the chosen columns, in order, cut at the limit.
 *
 * @spec openspec/changes/report-conditions-classify-rows/specs/rapportage-bi-export/spec.md
 */
class ReportRowListTest extends TestCase {

	/**
	 * The objects.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const ROWS = [
		['title' => 'B', 'category' => 'x', 'deadline' => '2026-12-10', 'doneAt' => '2026-12-09', 'secret' => 's'],
		['title' => 'A', 'category' => 'y', 'deadline' => '2026-12-10', 'doneAt' => null],
		['title' => 'C', 'category' => ['x', 'y'], 'deadline' => null, 'doneAt' => true],
	];

	/**
	 * The section of the spec's example.
	 *
	 * @param array<string, mixed> $extra Keys to add or replace.
	 *
	 * @return array<string, mixed>
	 */
	private static function section(array $extra = []): array {
		return array_merge(
			[
				'type' => 'rows',
				'columns' => [
					'title',
					['field' => 'category', 'title' => 'Category'],
					'deadline',
					'doneAt',
					[
						'title' => 'Status',
						'rules' => [
							['label' => 'on time', 'condition' => 'doneAt <= deadline'],
							['label' => 'overdue', 'condition' => 'doneAt IS NULL AND deadline < TODAY'],
						],
						'otherwise' => 'other',
					],
				],
				'sort' => ['field' => 'title', 'direction' => 'asc'],
			],
			$extra
		);
	}//end section()

	/**
	 * Each object is one row with exactly the chosen columns, sorted.
	 *
	 * @return void
	 */
	public function testEachObjectIsOneRowWithTheChosenColumns(): void {
		$list = new ReportRowList(self::section());
		$table = $list->table(self::ROWS, new DateTimeImmutable('2026-12-25'));

		$this->assertSame(['title', 'Category', 'deadline', 'doneAt', 'Status'], $table['columns']);
		$this->assertSame(
			[
				['A', 'y', '2026-12-10', null, 'overdue'],
				['B', 'x', '2026-12-10', '2026-12-09', 'on time'],
				['C', 'x, y', null, 'yes', 'other'],
			],
			$table['rows']
		);
		$this->assertSame(['title', 'category', 'deadline', 'doneAt'], $list->fields());
	}//end testEachObjectIsOneRowWithTheChosenColumns()

	/**
	 * Descending, and an empty sort value goes last.
	 *
	 * @return void
	 */
	public function testDescendingSortPutsEmptyValuesLast(): void {
		$list = new ReportRowList(self::section(['columns' => ['title'], 'sort' => ['field' => 'deadline', 'direction' => 'DESC']]));
		$rows = $list->table(self::ROWS, new DateTimeImmutable('2026-12-25'))['rows'];

		$this->assertSame('C', $rows[2][0]);
	}//end testDescendingSortPutsEmptyValuesLast()

	/**
	 * A cut list names its limit in a last row.
	 *
	 * @return void
	 */
	public function testACutListNamesItsLimit(): void {
		$list = new ReportRowList(self::section(['columns' => ['title'], 'sort' => 'title', 'limit' => 2]));
		$rows = $list->table(self::ROWS, new DateTimeImmutable('2026-12-25'))['rows'];

		$this->assertSame([['A'], ['B'], ['Showing the first 2 of 3 objects (limit 2).']], $rows);
	}//end testACutListNamesItsLimit()

	/**
	 * The section renders as a column table in html and in a spreadsheet.
	 *
	 * @return void
	 */
	public function testTheWritersRenderTheRows(): void {
		$reader = $this->createMock(ReportRowReader::class);
		$reader->method('pair')->willReturn([new Register(), new Schema()]);
		$reader->expects($this->once())->method('rows')->willReturnCallback(
			static function (): Generator {
				yield from self::ROWS;
			}
		);
		$query = new ReportRowSections(
			new ReportSectionQuery(
				new AggregationControllerServices($this->createMock(AggregationRunnerInterface::class), $this->createMock(TimeseriesRequestValidator::class))
			),
			new ReportConditionCount($reader)
		);
		$source = new ReportSectionSource(['dataSource' => ['register' => 'r', 'schema' => 's']], []);
		$data = $query->data(
			new ReportReadScope($source, new ReportReadWindow(new ReportPeriod('2026-01-01', '2026-12-31'), new DateTimeImmutable('2026-12-25'))),
			self::section()
		);
		$widgets = [['widget' => ['title' => 'Documents', 'subtitle' => '2026', 'type' => 'table'], 'data' => $data]];

		$html = (new HtmlReportWriter())->write(['titel' => 'Documents', 'widgets' => []], $widgets);
		$this->assertStringContainsString('<th>title</th><th>Category</th><th>deadline</th><th>doneAt</th><th>Status</th>', $html);
		$this->assertStringContainsString('<td>overdue</td>', $html);

		$csv = (new SpreadsheetReportWriter())->write(new ReportContent(['titel' => 'Documents', 'widgets' => []], $widgets), 'csv');
		$this->assertStringContainsString('"B","x","2026-12-10","2026-12-09","on time"', $csv);
	}//end testTheWritersRenderTheRows()

	/**
	 * Malformed sections are refused.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function malformed(): array {
		return [
			'no columns' => [['type' => 'rows']],
			'column without field' => [['columns' => [['title' => 'x']]]],
			'bad direction' => [['columns' => ['a'], 'sort' => ['field' => 'a', 'direction' => 'up']]],
			'limit zero' => [['columns' => ['a'], 'limit' => 0]],
			'limit too high' => [['columns' => ['a'], 'limit' => 50001]],
		];
	}//end malformed()

	/**
	 * A malformed rows section is refused.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return void
	 */
	#[DataProvider('malformed')]
	public function testAMalformedSectionIsRefused(array $section): void {
		$this->expectException(InvalidArgumentException::class);

		new ReportRowList($section);
	}//end testAMalformedSectionIsRefused()
}//end class
