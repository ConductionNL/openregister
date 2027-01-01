<?php

/**
 * Unit test of the `last` option of a rows column.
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
use OCA\OpenRegister\Kernel\Contracts\Core\AggregationRunnerInterface;
use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator;
use OCA\OpenRegister\Search\Service\Reporting\HtmlReportWriter;
use OCA\OpenRegister\Search\Service\Reporting\ReportConditionCount;
use OCA\OpenRegister\Search\Service\Reporting\ReportContent;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportLastItem;
use OCA\OpenRegister\Search\Service\Reporting\ReportReadScope;
use OCA\OpenRegister\Search\Service\Reporting\ReportReadWindow;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowList;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowReader;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowSections;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Search\Service\Reporting\SpreadsheetReportWriter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A column with `last` shows a field of the last entry of a list.
 *
 * @spec openspec/changes/report-rows-last-item/specs/rapportage-bi-export/spec.md
 */
class ReportLastItemTest extends TestCase {

	/**
	 * Objects with a decision log: two entries, none, and one that is not a list.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const OBJECTS = [
		[
			'title' => 'Besluit A',
			'retentionDecisionLog' => [
				['decision' => 'extend', 'by' => 'anna', 'at' => '2026-03-01', 'note' => 'Lopend dossier'],
				['decision' => 'destroy', 'by' => 'bram', 'at' => '2026-11-02', 'note' => 'Termijn verstreken'],
			],
		],
		['title' => 'Besluit B', 'retentionDecisionLog' => []],
		['title' => 'Besluit C'],
		['title' => 'Besluit D', 'retentionDecisionLog' => 'not a list'],
		['title' => 'Besluit E', 'retentionDecisionLog' => [['decision' => 'keep', 'by' => 'carl'], 7]],
	];

	/**
	 * The section of the story's example: the title and four columns on the last decision.
	 *
	 * @return array<string, mixed>
	 */
	private static function section(): array {
		return [
			'type'    => 'rows',
			'columns' => [
				'title',
				['field' => 'retentionDecisionLog', 'last' => 'decision', 'title' => 'Action', 'otherwise' => 'pending'],
				['field' => 'retentionDecisionLog', 'last' => 'by', 'title' => 'By'],
				['field' => 'retentionDecisionLog', 'last' => 'at', 'title' => 'At'],
				['field' => 'retentionDecisionLog', 'last' => 'note', 'title' => 'Note'],
			],
		];
	}//end section()

	/**
	 * The table of the section over the objects.
	 *
	 * @param array<int, array<string, mixed>> $objects The objects.
	 *
	 * @return array{columns: array<int, string>, rows: array<int, array<int, mixed>>}
	 */
	private static function table(array $objects): array {
		return (new ReportRowList(self::section()))->table($objects, new DateTimeImmutable('2026-12-25'));
	}//end table()

	/**
	 * Each object is one row showing its last entry.
	 *
	 * @return void
	 */
	public function testAColumnReadsTheLastItemOfAList(): void {
		$table = self::table([self::OBJECTS[0]]);

		$this->assertSame(['title', 'Action', 'By', 'At', 'Note'], $table['columns']);
		$this->assertSame([['Besluit A', 'destroy', 'bram', '2026-11-02', 'Termijn verstreken']], $table['rows']);
	}//end testAColumnReadsTheLastItemOfAList()

	/**
	 * An empty, missing or non-list field shows `otherwise`, and empty cells where the column names none.
	 *
	 * @return void
	 */
	public function testNoEntryShowsTheOtherwiseValue(): void {
		$rows = self::table(array_slice(self::OBJECTS, 1, 3))['rows'];

		$this->assertSame(
			[
				['Besluit B', 'pending', null, null, null],
				['Besluit C', 'pending', null, null, null],
				['Besluit D', 'pending', null, null, null],
			],
			$rows
		);
	}//end testNoEntryShowsTheOtherwiseValue()

	/**
	 * A last entry that is not a record counts as no entry; a missing field of an entry is empty.
	 *
	 * @return void
	 */
	public function testALastEntryThatIsNotARecordIsNoEntry(): void {
		$this->assertSame([['Besluit E', 'pending', null, null, null]], self::table([self::OBJECTS[4]])['rows']);

		$partial = ['title' => 'Besluit F', 'retentionDecisionLog' => [['decision' => 'keep']]];
		$this->assertSame([['Besluit F', 'keep', null, null, null]], self::table([$partial])['rows']);
	}//end testALastEntryThatIsNotARecordIsNoEntry()

	/**
	 * The read guard is asked for the list field, not the entry fields.
	 *
	 * @return void
	 */
	public function testTheListFieldIsRead(): void {
		$this->assertSame(['title', 'retentionDecisionLog'], (new ReportRowList(self::section()))->fields());
	}//end testTheListFieldIsRead()

	/**
	 * The writers show the same values.
	 *
	 * @return void
	 */
	public function testEveryWriterRendersIt(): void {
		$reader = $this->createMock(ReportRowReader::class);
		$reader->method('pair')->willReturn([new Register(), new Schema()]);
		$reader->method('rows')->willReturnCallback(
			static function (): Generator {
				yield from array_slice(self::OBJECTS, 0, 2);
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
		$widgets = [['widget' => ['title' => 'Retention', 'subtitle' => '2026', 'type' => 'table'], 'data' => $data]];

		$html = (new HtmlReportWriter())->write(['titel' => 'Retention', 'widgets' => []], $widgets);
		$this->assertStringContainsString('<th>title</th><th>Action</th><th>By</th><th>At</th><th>Note</th>', $html);
		$this->assertStringContainsString('<td>destroy</td><td>bram</td>', $html);
		$this->assertStringContainsString('<td>pending</td>', $html);

		$content = new ReportContent(['titel' => 'Retention', 'widgets' => []], $widgets);
		$csv = (new SpreadsheetReportWriter())->write($content, 'csv');
		$this->assertStringContainsString('"Besluit A","destroy","bram","2026-11-02","Termijn verstreken"', $csv);
		$this->assertStringContainsString('"Besluit B","pending"', $csv);

		foreach (['xlsx', 'ods'] as $format) {
			$this->assertNotSame('', (new SpreadsheetReportWriter())->write($content, $format));
		}
	}//end testEveryWriterRendersIt()

	/**
	 * Malformed `last` and `otherwise` values.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function malformedColumns(): array {
		return [
			'last is empty'          => [['field' => 'log', 'last' => '']],
			'last is not a string'   => [['field' => 'log', 'last' => ['decision']]],
			'otherwise is not single' => [['field' => 'log', 'last' => 'decision', 'otherwise' => ['pending']]],
		];
	}//end malformedColumns()

	/**
	 * A malformed column is refused before anything is read.
	 *
	 * @param array<string, mixed> $column The column.
	 *
	 * @return void
	 */
	#[DataProvider('malformedColumns')]
	public function testAMalformedColumnIsRefused(array $column): void {
		$this->expectException(InvalidArgumentException::class);

		new ReportRowList(['type' => 'rows', 'columns' => [$column]]);
	}//end testAMalformedColumnIsRefused()

	/**
	 * A column without `last` has no option.
	 *
	 * @return void
	 */
	public function testAColumnWithoutLastHasNoOption(): void {
		$plain = new ReportLastItem('title');
		$this->assertFalse($plain->isSet());
		$this->assertSame(['a', 'b'], $plain->valueOf(['a', 'b']));
		$this->assertFalse((new ReportLastItem(['field' => 'title']))->isSet());

		$last = new ReportLastItem(['last' => 'x', 'otherwise' => 'pending']);
		$this->assertTrue($last->isSet());
		$this->assertSame('pending', $last->otherwise);
	}//end testAColumnWithoutLastHasNoOption()
}//end class
