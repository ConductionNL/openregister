<?php

/**
 * A pivot section renders as a cross table in every report writer.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.MissingReturn -- PHPUnit fixtures and tests; the signature IS the contract.

use OCA\OpenRegister\Kernel\Contracts\Search\HtmlPdfConverterInterface;
use OCA\OpenRegister\Search\Service\Reporting\HtmlReportWriter;
use OCA\OpenRegister\Search\Service\Reporting\PdfReportWriter;
use OCA\OpenRegister\Search\Service\Reporting\ReportContent;
use OCA\OpenRegister\Search\Service\Reporting\ReportPivotTable;
use OCA\OpenRegister\Search\Service\Reporting\SpreadsheetReportWriter;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\ReportPivotTable::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Reporting\HtmlReportWriter::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Reporting\PdfReportWriter::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportContent::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Reporting\SpreadsheetReportWriter::class)]
final class ReportPivotTableTest extends TestCase {
	/**
	 * Cases per type (rows) and month (columns); `b` has no case in February.
	 */
	private static function pivot(): array {
		return [
			'rows' => ['a', 'b'],
			'columns' => ['2026-01', '2026-02'],
			'cells' => [
				['row' => 'a', 'column' => '2026-01', 'value' => 2],
				['row' => 'a', 'column' => '2026-02', 'value' => 1],
				['row' => 'b', 'column' => '2026-01', 'value' => 4],
			],
			'rowTotals' => [['key' => 'a', 'value' => 3], ['key' => 'b', 'value' => 4]],
			'columnTotals' => [['key' => '2026-01', 'value' => 6], ['key' => '2026-02', 'value' => 1]],
		];
	}

	private static function table(array $section = ['groupBy' => 'type']): array {
		return (new ReportPivotTable())->table($section, self::pivot());
	}

	private static function widgets(): array {
		return [[
			'widget' => ['title' => 'Cases per type and month', 'type' => 'table'],
			'data' => ['groups' => self::pivot()['rowTotals'], 'pivot' => self::pivot(), 'table' => self::table()],
		]];
	}

	public function testThePivotIsARowPerGroupAColumnPerColumnValueAndTheTotals(): void {
		$table = self::table();

		$this->assertSame(['type', '2026-01', '2026-02', 'Total'], $table['columns']);
		$this->assertSame([['a', 2, 1, 3], ['b', 4, 0, 4], ['Total', 6, 1, null]], $table['rows']);
	}

	public function testAMissingPairIsEmptyForAMetricThatIsNotACountOrASum(): void {
		$table = self::table(['groupBy' => 'type', 'metric' => 'avg', 'field' => 'days']);

		$this->assertSame(['b', 4, null, 4], $table['rows'][1]);
	}

	public function testHtmlRendersTheCrossTable(): void {
		$html = (new HtmlReportWriter())->write(['titel' => 'Cases', 'widgets' => []], self::widgets());

		$this->assertStringContainsString('<th>type</th><th>2026-01</th><th>2026-02</th><th>Total</th>', $html);
		$this->assertStringContainsString('<tr><td>a</td><td class="num">2</td><td class="num">1</td><td class="num">3</td></tr>', $html);
		$this->assertStringContainsString('<tr><td>Total</td><td class="num">6</td><td class="num">1</td><td></td></tr>', $html);
	}

	public function testPdfRendersTheCrossTable(): void {
		$sent = '';
		$converter = $this->createMock(HtmlPdfConverterInterface::class);
		$converter->method('isAvailable')->willReturn(true);
		$converter->method('htmlToPdf')->willReturnCallback(
			static function (string $html) use (&$sent): string {
				$sent = $html;
				return '%PDF-1.7';
			}
		);

		$writer = new PdfReportWriter(htmlWriter: new HtmlReportWriter(), pdfConverter: $converter);
		$pdf = $writer->write(dashboard: ['titel' => 'Cases'], resolvedWidgets: self::widgets());

		$this->assertSame('%PDF-1.7', $pdf);
		$this->assertStringContainsString('<th>type</th><th>2026-01</th><th>2026-02</th><th>Total</th>', $sent);
		$this->assertStringContainsString('<tr><td>b</td><td class="num">4</td><td class="num">0</td><td class="num">4</td></tr>', $sent);
	}

	public function testCsvRendersTheCrossTable(): void {
		$csv = (new SpreadsheetReportWriter())->write(new ReportContent(['titel' => 'Cases', 'widgets' => []], self::widgets()), 'csv');

		$this->assertStringContainsString('"type","2026-01","2026-02","Total"', $csv);
		$this->assertStringContainsString('"a","2","1","3"', $csv);
		$this->assertStringContainsString('"Total","6","1",""', $csv);
	}

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function spreadsheets(): array {
		return ['xlsx' => ['xlsx', 'Xlsx'], 'ods' => ['ods', 'Ods']];
	}

	/**
	 * @param string $format The writer's format.
	 * @param string $reader The PhpSpreadsheet reader for it.
	 */
	#[DataProvider('spreadsheets')]
	public function testASpreadsheetRendersTheCrossTable(string $format, string $reader): void {
		$bytes = (new SpreadsheetReportWriter())->write(new ReportContent(['titel' => 'Cases', 'widgets' => []], self::widgets()), $format);
		$path = tempnam(sys_get_temp_dir(), 'or-pivot-') . '.' . $format;
		file_put_contents($path, $bytes);
		try {
			$sheet = IOFactory::createReader($reader)->load($path)->getSheet(1);
		} finally {
			unlink($path);
		}

		$row = static fn (int $number): array => array_map(
			static fn (string $column): mixed => $sheet->getCell($column . $number)->getValue(),
			['A', 'B', 'C', 'D']
		);

		$this->assertSame(['type', '2026-01', '2026-02', 'Total'], $row(4));
		$this->assertEquals(['a', 2, 1, 3], $row(5));
		$this->assertEquals(['b', 4, 0, 4], $row(6));
		$this->assertEquals(['Total', 6, 1, null], $row(7));
		$this->assertTrue($sheet->getStyle('D4')->getFont()->getBold());
	}
}//end class
