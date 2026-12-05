<?php

/**
 * The report writers render a table with named columns (the Woo annual report).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/rapportage-bi-export/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.MissingReturn -- PHPUnit fixtures and tests; the signature IS the contract.

use OCA\OpenRegister\Search\Service\Reporting\HtmlReportWriter;
use OCA\OpenRegister\Search\Service\Reporting\ReportContent;
use OCA\OpenRegister\Search\Service\Reporting\SpreadsheetReportWriter;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\TestCase;

final class ReportColumnTableTest extends TestCase {
	private static function widgets(): array {
		return [[
			'widget' => ['title' => 'Documenten per informatiecategorie', 'subtitle' => '2025', 'type' => 'table'],
			'data' => ['table' => ['columns' => ['Informatiecategorie', 'Totaal', 'Tijdig (%)'], 'rows' => [['Adviezen <b>', 4, 75.0], ['Totaal', 4, null]]]],
		]];
	}

	public function testHtmlRendersTheColumnsAndEscapesTheCells(): void {
		$html = (new HtmlReportWriter())->write(['titel' => 'Woo-jaarrapportage 2025', 'widgets' => []], self::widgets());

		$this->assertStringContainsString('<th>Informatiecategorie</th><th>Totaal</th><th>Tijdig (%)</th>', $html);
		$this->assertStringContainsString('<tr><td>Adviezen &lt;b&gt;</td><td class="num">4</td><td class="num">75</td></tr>', $html);
		$this->assertStringContainsString('<tr><td>Totaal</td><td class="num">4</td><td></td></tr>', $html);
	}

	public function testTheSpreadsheetWritesTheHeaderAndTheRows(): void {
		$bytes = (new SpreadsheetReportWriter())->write(new ReportContent(['titel' => 'Woo', 'widgets' => []], self::widgets()), 'xlsx');
		$path = tempnam(sys_get_temp_dir(), 'or-table-').'.xlsx';
		file_put_contents($path, $bytes);
		try {
			$sheet = IOFactory::createReader('Xlsx')->load($path)->getSheet(1);
		} finally {
			unlink($path);
		}

		$row = static fn (int $number): array => array_map(
			static fn (string $column): mixed => $sheet->getCell($column.$number)->getValue(),
			['A', 'B', 'C']
		);

		$this->assertSame(['Informatiecategorie', 'Totaal', 'Tijdig (%)'], $row(4));
		$this->assertEquals(['Adviezen <b>', 4, 75], $row(5));
		$this->assertTrue($sheet->getStyle('C4')->getFont()->getBold());
	}
}//end class
