<?php

/**
 * Unit test of the rows section that lists the items of a list inside each object.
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
use OCA\OpenRegister\Search\Service\Reporting\ReportReadScope;
use OCA\OpenRegister\Search\Service\Reporting\ReportReadWindow;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowItems;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowList;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowReader;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowSections;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Search\Service\Reporting\SpreadsheetReportWriter;
use OCA\OpenRegister\Kernel\Contracts\Core\AggregationRunnerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A rows section with `items` has one row per item of the list inside each object.
 *
 * @spec openspec/changes/report-rows-items/specs/rapportage-bi-export/spec.md
 */
class ReportRowItemsTest extends TestCase {

	/**
	 * Two objects that each hold a list of fixed assets.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const OBJECTS = [
		[
			'fiscalYear' => 2025,
			'fixedAssets' => [['name' => 'Gemeentehuis', 'bookValue' => 1200000], ['name' => 'Brug', 'bookValue' => 300000]],
		],
		[
			'fiscalYear' => 2026,
			'fixedAssets' => [['name' => 'School', 'bookValue' => 900000]],
		],
	];

	/**
	 * The section of the story's example.
	 *
	 * @param array<string, mixed> $extra Keys to add or replace.
	 *
	 * @return array<string, mixed>
	 */
	private static function section(array $extra = []): array {
		return array_merge(['type' => 'rows', 'items' => 'fixedAssets', 'columns' => ['name', 'bookValue']], $extra);
	}//end section()

	/**
	 * The rows of a section over the given objects.
	 *
	 * @param array<string, mixed>             $section The section.
	 * @param array<int, array<string, mixed>> $objects The objects.
	 *
	 * @return array{columns: array<int, string>, rows: array<int, array<int, mixed>>}
	 */
	private static function table(array $section, array $objects): array {
		return (new ReportRowList($section))->table($objects, new DateTimeImmutable('2026-12-25'));
	}//end table()

	/**
	 * One object gives one row per item, in the list's order.
	 *
	 * @return void
	 */
	public function testItemsOfOneObjectAreOneRowEach(): void {
		$table = self::table(self::section(), [self::OBJECTS[0]]);

		$this->assertSame(['name', 'bookValue'], $table['columns']);
		$this->assertSame([['Gemeentehuis', 1200000], ['Brug', 300000]], $table['rows']);
	}//end testItemsOfOneObjectAreOneRowEach()

	/**
	 * Several objects keep their items together, and a column may name a field of the object.
	 *
	 * @return void
	 */
	public function testSeveralObjectsAndAnObjectColumn(): void {
		$section = self::section(['columns' => [['object' => 'fiscalYear', 'title' => 'Year'], 'name']]);
		$table = self::table($section, self::OBJECTS);

		$this->assertSame(['Year', 'name'], $table['columns']);
		$this->assertSame([[2025, 'Gemeentehuis'], [2025, 'Brug'], [2026, 'School']], $table['rows']);
		$this->assertSame(['fixedAssets', 'fiscalYear'], (new ReportRowList($section))->fields());
	}//end testSeveralObjectsAndAnObjectColumn()

	/**
	 * The sort and the limit apply to the items, and the cut note counts items.
	 *
	 * @return void
	 */
	public function testSortAndLimitApplyToTheItems(): void {
		$sorted = self::table(self::section(['sort' => ['field' => 'bookValue', 'direction' => 'desc']]), self::OBJECTS);
		$this->assertSame(['Gemeentehuis', 'School', 'Brug'], array_column($sorted['rows'], 0));

		$cut = self::table(self::section(['sort' => 'name', 'limit' => 2]), self::OBJECTS);
		$this->assertSame([['Brug', 300000], ['Gemeentehuis', 1200000], ['Showing the first 2 of 3 items (limit 2).']], $cut['rows']);
	}//end testSortAndLimitApplyToTheItems()

	/**
	 * An object without a list, with an empty list or with entries that are no records adds no rows.
	 *
	 * @return void
	 */
	public function testMissingEmptyAndBareEntriesGiveNoRows(): void {
		$objects = [['fiscalYear' => 2024], ['fixedAssets' => []], ['fixedAssets' => 'x'], ['fixedAssets' => [5, ['name' => 'Kade', 'bookValue' => 1]]]];

		$this->assertSame([['Kade', 1]], self::table(self::section(), $objects)['rows']);
		$this->assertCount(1, (new ReportRowItems('fixedAssets', []))->expand($objects));
	}//end testMissingEmptyAndBareEntriesGiveNoRows()

	/**
	 * Without `items` a rows section still has one row per object.
	 *
	 * @return void
	 */
	public function testWithoutItemsEachObjectIsOneRow(): void {
		$table = self::table(['type' => 'rows', 'columns' => ['fiscalYear']], self::OBJECTS);

		$this->assertSame([[2025], [2026]], $table['rows']);
	}//end testWithoutItemsEachObjectIsOneRow()

	/**
	 * Every writer shows the item rows.
	 *
	 * @return void
	 */
	public function testTheWritersRenderTheItemRows(): void {
		$reader = $this->createMock(ReportRowReader::class);
		$reader->method('pair')->willReturn([new Register(), new Schema()]);
		$reader->expects($this->once())->method('rows')->with(
			$this->anything(),
			$this->anything(),
			$this->anything(),
			['fixedAssets', 'fiscalYear']
		)->willReturnCallback(
			static function (): Generator {
				yield from self::OBJECTS;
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
			self::section(['columns' => [['object' => 'fiscalYear', 'title' => 'Year'], 'name', 'bookValue']])
		);
		$widgets = [['widget' => ['title' => 'Assets', 'subtitle' => '2026', 'type' => 'table'], 'data' => $data]];

		$html = (new HtmlReportWriter())->write(['titel' => 'Assets', 'widgets' => []], $widgets);
		$this->assertStringContainsString('<th>Year</th><th>name</th><th>bookValue</th>', $html);
		$this->assertStringContainsString('<td>Brug</td>', $html);

		$csv = (new SpreadsheetReportWriter())->write(new ReportContent(['titel' => 'Assets', 'widgets' => []], $widgets), 'csv');
		$this->assertStringContainsString('"2026","School","900000"', $csv);
	}//end testTheWritersRenderTheItemRows()

	/**
	 * Malformed `items` configurations are refused.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function malformed(): array {
		return [
			'items is not a field name' => [self::section(['items' => 5])],
			'items is empty' => [self::section(['items' => ''])],
			'rules column with items' => [self::section(['columns' => [['title' => 'x', 'rules' => [['label' => 'a', 'condition' => 'b = 1']]]]])],
			'object column without items' => [['type' => 'rows', 'columns' => [['object' => 'fiscalYear']]]],
		];
	}//end malformed()

	/**
	 * A malformed section is refused before anything is read.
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
