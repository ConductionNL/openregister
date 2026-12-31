<?php

/**
 * ExportRowCount: the number of exported objects in a CSV, JSON, XML or spreadsheet export.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ExportRowCount;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Controller\Support\ExportRowCount::class)]
class ExportRowCountTest extends TestCase {

	/**
	 * A CSV counts its non-blank lines after the header; a header alone or nothing counts none.
	 *
	 * @return void
	 */
	public function testACsvCountsItsLinesAfterTheHeader(): void {
		$count = new ExportRowCount();

		$this->assertSame(2, $count->csv("id,name\n1,Zaak\n\n2,Besluit\n   \n"));
		$this->assertSame(0, $count->csv("id,name\n"));
		$this->assertSame(0, $count->csv(''));
	}//end testACsvCountsItsLinesAfterTheHeader()

	/**
	 * A JSON export counts its `results` when it has them, else its top-level entries; anything else counts none.
	 *
	 * @return void
	 */
	public function testAJsonExportCountsItsResultsOrItsEntries(): void {
		$count = new ExportRowCount();

		$this->assertSame(3, $count->json('{"results": [{}, {}, {}], "total": 40}'));
		$this->assertSame(2, $count->json('[{"id": 1}, {"id": 2}]'));
		$this->assertSame(2, $count->json('{"results": "none", "total": 0}'));
		$this->assertSame(0, $count->json('"text"'));
		$this->assertSame(0, $count->json('not json'));
	}//end testAJsonExportCountsItsResultsOrItsEntries()

	/**
	 * An XML export counts only the `object` elements directly under its root; broken XML is counted quietly, as far as libxml reads it.
	 *
	 * @return void
	 */
	public function testAnXmlExportCountsTheObjectsUnderItsRoot(): void {
		$count = new ExportRowCount();
		$xml = '<objects><object><object>nested</object></object><meta/><object/><objectives/></objects>';

		$this->assertSame(2, $count->xml($xml));
		$this->assertSame(0, $count->xml('<objects></objects>'));

		$before = libxml_use_internal_errors(false);
		$this->assertLessThanOrEqual(1, $count->xml('<objects><object>'));
		$this->assertFalse(libxml_use_internal_errors($before), 'the caller\'s libxml error mode is restored');
		$this->assertSame([], libxml_get_errors());
	}//end testAnXmlExportCountsTheObjectsUnderItsRoot()

	/**
	 * A spreadsheet counts the rows after each sheet's header, over every sheet.
	 *
	 * @return void
	 */
	public function testASpreadsheetCountsTheRowsAfterEachHeader(): void {
		$spreadsheet = new Spreadsheet();
		$spreadsheet->getActiveSheet()->fromArray([['id', 'name'], [1, 'Zaak'], [2, 'Besluit']]);
		$spreadsheet->createSheet()->fromArray([['id'], [3]]);
		$spreadsheet->createSheet();

		$this->assertSame(3, (new ExportRowCount())->spreadsheet($spreadsheet));
	}//end testASpreadsheetCountsTheRowsAfterEachHeader()
}//end class
