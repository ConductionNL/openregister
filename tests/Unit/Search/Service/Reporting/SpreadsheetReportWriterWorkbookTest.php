<?php

/**
 * Direct test of a resolved dashboard written as a workbook.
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

use OCA\OpenRegister\Search\Service\Reporting\ReportContent;
use OCA\OpenRegister\Search\Service\Reporting\SpreadsheetReportWriter;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Reads the xlsx workbook SpreadsheetReportWriter writes back: the overview, one sheet per widget and their tables.
 */
#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\SpreadsheetReportWriter::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportContent::class)]
final class SpreadsheetReportWriterWorkbookTest extends TestCase {

	/**
	 * Write the content as xlsx and read the workbook back.
	 *
	 * @param ReportContent $content The report to write.
	 *
	 * @return Spreadsheet
	 */
	private function roundTrip(ReportContent $content): Spreadsheet {
		$bytes = (new SpreadsheetReportWriter())->write($content, 'xlsx');
		$path  = tempnam(sys_get_temp_dir(), 'srw');
		file_put_contents($path, $bytes);
		try {
			return IOFactory::load($path);
		} finally {
			unlink($path);
		}
	}

	/**
	 * The overview sheet names the dashboard, its category, the widget count and one row per widget.
	 *
	 * @return void
	 */
	public function testOverviewListsTheDashboardAndEveryWidget(): void {
		$content = new ReportContent(
			['titel' => 'Jaarcijfers 2026', 'beschrijving' => 'Per kanaal', 'category' => 'Gemeente Voorbeeld'],
			[
				[
					'widget' => [
						'title'      => 'Aanvragen',
						'type'       => 'kpi',
						'dataSource' => ['mode' => 'aggregation', 'register' => 'r', 'schema' => 's', 'aggregation' => 'count'],
					],
					'data'   => ['count' => 7],
				],
				[
					'widget' => ['title' => 'Kanalen', 'type' => 'bar', 'dataSource' => ['mode' => 'static']],
					'data'   => ['groups' => [['key' => 'a', 'count' => 1], ['key' => 'b', 'count' => 2]]],
				],
				[
					'widget' => ['title' => 'Stuk', 'type' => 'kpi'],
					'data'   => null,
				],
			]
		);

		$workbook = $this->roundTrip($content);
		$overview = $workbook->getSheetByName('Overview');

		$this->assertNotNull($overview);
		$this->assertSame('Jaarcijfers 2026', $overview->getCell('A1')->getValue());
		$this->assertSame('Per kanaal', $overview->getCell('A2')->getValue());
		$this->assertSame('Gemeente Voorbeeld', $overview->getCell('B5')->getValue());
		$this->assertEquals(3, $overview->getCell('B6')->getValue());
		$this->assertSame('Aanvragen', $overview->getCell('B9')->getValue());
		$this->assertSame('r/s/count', $overview->getCell('D9')->getValue());
		$this->assertEquals(7, $overview->getCell('E9')->getValue());
		$this->assertSame('static', $overview->getCell('D10')->getValue());
		$this->assertSame('2 group(s)', $overview->getCell('E10')->getValue());
		$this->assertSame('', (string)$overview->getCell('D11')->getValue());
		$this->assertSame('—', $overview->getCell('E11')->getValue());
		$this->assertSame(4, $workbook->getSheetCount());
	}

	/**
	 * A widget whose data did not resolve gets a sheet that says so.
	 *
	 * @return void
	 */
	public function testAnUnresolvedWidgetSaysSo(): void {
		$workbook = $this->roundTrip(new ReportContent(['titel' => 'T'], [['widget' => ['title' => 'Stuk'], 'data' => null]]));
		$sheet    = $workbook->getSheetByName('Stuk');

		$this->assertNotNull($sheet);
		$this->assertSame('No data available (data source did not resolve).', $sheet->getCell('A4')->getValue());
	}

	/**
	 * Sheet titles lose the characters Excel refuses, are cut at 31 characters, and fall back when blank.
	 *
	 * @return void
	 */
	public function testSheetTitlesAreMadeSafe(): void {
		$workbook = $this->roundTrip(
			new ReportContent(
				['titel' => 'T'],
				[
					['widget' => ['title' => 'A/B:C?D*[E]'], 'data' => []],
					['widget' => ['title' => str_repeat('x', 40)], 'data' => []],
					['widget' => ['title' => '   '], 'data' => []],
				]
			)
		);

		$this->assertSame(['Overview', 'A_B_C_D__E_', str_repeat('x', 31), 'Widget 3'], $workbook->getSheetNames());
	}

	/**
	 * Flat data becomes a Metric/Value table of the scalars it sets, in the documented order.
	 *
	 * @return void
	 */
	public function testScalarDataBecomesAMetricValueTable(): void {
		$data     = ['sum' => '12.5', 'count' => 3, 'avg' => null, 'name' => 'Totaal'];
		$widget   = ['title' => 'Som', 'subtitle' => 'Alle jaren'];
		$workbook = $this->roundTrip(new ReportContent(['titel' => 'T'], [['widget' => $widget, 'data' => $data]]));
		$sheet    = $workbook->getSheetByName('Som');

		$this->assertSame('Alle jaren', $sheet->getCell('A2')->getValue());
		$this->assertSame('Metric', $sheet->getCell('A4')->getValue());
		$this->assertSame('Value', $sheet->getCell('B4')->getValue());
		$this->assertSame('name', $sheet->getCell('A5')->getValue());
		$this->assertSame('Totaal', $sheet->getCell('B5')->getValue());
		$this->assertSame('count', $sheet->getCell('A6')->getValue());
		$this->assertEquals(3, $sheet->getCell('B6')->getValue());
		$this->assertSame('sum', $sheet->getCell('A7')->getValue());
		$this->assertEquals(12.5, $sheet->getCell('B7')->getValue());
		$this->assertSame('', (string)$sheet->getCell('A8')->getValue(), 'a null scalar is not listed');
	}

	/**
	 * Grouped data becomes a Key/Value table with indented levels and the forecast note last.
	 *
	 * @return void
	 */
	public function testGroupedDataBecomesAKeyValueTableWithTheForecastNote(): void {
		$workbook = $this->roundTrip(
			new ReportContent(
				['titel' => 'T'],
				[
					[
						'widget' => ['title' => 'Regio'],
						'data'   => [
							'groups'   => [
								['level' => 1, 'label' => 'Zuid', 'value' => 5],
								['level' => 2, 'label' => 'Noord', 'count' => 2],
							],
							'forecast' => ['note' => 'Naar verwachting stijgend'],
						],
					],
				]
			)
		);
		$sheet = $workbook->getSheetByName('Regio');

		$this->assertSame('Key', $sheet->getCell('A4')->getValue());
		$this->assertSame('Zuid', $sheet->getCell('A5')->getValue());
		$this->assertEquals(5, $sheet->getCell('B5')->getValue());
		$this->assertSame('  Noord', $sheet->getCell('A6')->getValue());
		$this->assertEquals(2, $sheet->getCell('B6')->getValue());
		$this->assertSame('Forecast', $sheet->getCell('A7')->getValue());
		$this->assertSame('Naar verwachting stijgend', $sheet->getCell('B7')->getValue());
	}

	/**
	 * A table with named columns is written header first, with numeric cells as numbers and a null as blank.
	 *
	 * @return void
	 */
	public function testNamedColumnTableIsWrittenHeaderFirst(): void {
		$table    = ['columns' => ['Onderwerp', 'Aantal', 'Toelichting'], 'rows' => [['Besluit', '4', null], ['Overig', 9, 'x']]];
		$workbook = $this->roundTrip(new ReportContent(['titel' => 'T'], [['widget' => ['title' => 'Woo'], 'data' => ['table' => $table]]]));
		$sheet = $workbook->getSheetByName('Woo');

		$this->assertSame('Onderwerp', $sheet->getCell('A4')->getValue());
		$this->assertSame('Toelichting', $sheet->getCell('C4')->getValue());
		$this->assertSame('Besluit', $sheet->getCell('A5')->getValue());
		$this->assertEquals(4, $sheet->getCell('B5')->getValue());
		$this->assertSame('', (string)$sheet->getCell('C5')->getValue());
		$this->assertEquals(9, $sheet->getCell('B6')->getValue());
		$this->assertSame('x', $sheet->getCell('C6')->getValue());
	}

	/**
	 * Csv carries the overview sheet; an unknown format falls back to a workbook.
	 *
	 * @return void
	 */
	public function testCsvCarriesTheOverviewAndAnUnknownFormatIsAWorkbook(): void {
		$content = new ReportContent(['titel' => 'Jaarcijfers 2026'], []);
		$writer  = new SpreadsheetReportWriter();

		$this->assertStringContainsString('Jaarcijfers 2026', $writer->write($content, 'csv'));
		$this->assertStringStartsWith('PK', $writer->write($content, 'whatever'), 'an xlsx workbook is a zip');
	}
}
