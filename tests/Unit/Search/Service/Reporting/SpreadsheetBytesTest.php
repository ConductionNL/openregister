<?php

/**
 * Tests for the report spreadsheet bytes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Search\Service\Reporting\SpreadsheetBytes;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PHPUnit\Framework\TestCase;

/**
 * SpreadsheetBytes writes a workbook as xlsx or ods, and every sheet into one CSV with a heading per sheet.
 */
final class SpreadsheetBytesTest extends TestCase {

	/**
	 * A workbook with two titled sheets, each with one value.
	 *
	 * @return Spreadsheet
	 */
	private static function workbook(): Spreadsheet {
		$spreadsheet = new Spreadsheet();
		$spreadsheet->getActiveSheet()->setTitle(title: 'Cases');
		$spreadsheet->getActiveSheet()->setCellValue(coordinate: 'A1', value: 'open');
		$second = $spreadsheet->createSheet();
		$second->setTitle(title: 'Totals');
		$second->setCellValue(coordinate: 'A1', value: 42);
		return $spreadsheet;
	}//end workbook()

	/**
	 * Xlsx is the default and ods is chosen by name; both are zip packages, told apart by their manifest entries.
	 *
	 * @return void
	 */
	public function testWorkbookWritesXlsxOrOds(): void {
		$bytes = new SpreadsheetBytes();

		$xlsx = $bytes->workbook(spreadsheet: self::workbook(), format: 'xlsx');
		self::assertStringStartsWith(prefix: 'PK', string: $xlsx);
		self::assertStringContainsString(needle: '[Content_Types].xml', haystack: $xlsx);
		self::assertStringNotContainsString(needle: 'META-INF/manifest.xml', haystack: $xlsx);

		$ods = $bytes->workbook(spreadsheet: self::workbook(), format: 'ods');
		self::assertStringStartsWith(prefix: 'PK', string: $ods);
		self::assertStringContainsString(needle: 'META-INF/manifest.xml', haystack: $ods);
		self::assertStringNotContainsString(needle: '[Content_Types].xml', haystack: $ods);

		$other = $bytes->workbook(spreadsheet: self::workbook(), format: 'unknown');
		self::assertStringContainsString(needle: '[Content_Types].xml', haystack: $other);
	}//end testWorkbookWritesXlsxOrOds()

	/**
	 * Every sheet lands in the CSV, in order, under its own heading.
	 *
	 * @return void
	 */
	public function testCsvHoldsEverySheetUnderItsHeading(): void {
		$csv = (new SpreadsheetBytes())->csv(spreadsheet: self::workbook());

		$cases  = strpos($csv, "# Sheet: Cases\r\n");
		$totals = strpos($csv, "# Sheet: Totals\r\n");
		self::assertNotFalse(condition: $cases);
		self::assertNotFalse(condition: $totals);
		self::assertLessThan(expected: $totals, actual: $cases);
		self::assertStringContainsString(needle: '"open"', haystack: substr($csv, $cases, ($totals - $cases)));
		self::assertStringContainsString(needle: '"42"', haystack: substr($csv, $totals));
	}//end testCsvHoldsEverySheetUnderItsHeading()
}//end class
