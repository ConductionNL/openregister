<?php

/**
 * XlsxHiddenCells unit tests.
 *
 * The cells of hidden rows and hidden columns are cleared; the rows and columns stay.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File\Sanitizer
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File\Sanitizer;

use OCA\OpenRegister\Files\Service\File\Sanitizer\OoxmlPackage;
use OCA\OpenRegister\Files\Service\File\Sanitizer\XlsxHiddenCells;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Clears the cells a reader of the visible cells does not see.
 */
#[CoversClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\XlsxHiddenCells::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\OoxmlPackage::class)]
final class XlsxHiddenCellsTest extends TestCase {

	/**
	 * The SpreadsheetML and relationship namespaces of a part's root.
	 */
	private const NS = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';

	/**
	 * A hidden row loses its cells, a hidden column range loses its cells in every row, and the rest stays.
	 *
	 * @return void
	 */
	public function testHiddenRowsAndColumnsLoseTheirCells(): void {
		$sheet   = 'xl/worksheets/sheet1.xml';
		$package = new OoxmlPackage(
			parts: [
				$sheet => '<?xml version="1.0"?><worksheet ' . self::NS . '><cols><col min="2" max="3" hidden="true"/><col min="5" max="5"/></cols><sheetData>'
					. '<row r="1"><c r="A1"><v>1</v></c><c r="B1"><v>2</v></c><c r="C1"><v>3</v></c><c r="AA1"><v>4</v></c></row>'
					. '<row r="2" hidden="1"><c r="A2"><v>5</v></c></row></sheetData></worksheet>',
			]
		);

		$counts = (new XlsxHiddenCells())->clear(package: $package, sheet: $sheet);
		$xml    = (string) $package->get(name: $sheet);

		$this->assertSame([1, 2], $counts);
		$this->assertStringContainsString('r="A1"', $xml);
		$this->assertStringContainsString('r="AA1"', $xml);
		$this->assertStringNotContainsString('r="B1"', $xml);
		$this->assertStringNotContainsString('r="C1"', $xml);
		$this->assertStringNotContainsString('r="A2"', $xml);
		$this->assertStringContainsString('<row r="2" hidden="1"', $xml);
	}//end testHiddenRowsAndColumnsLoseTheirCells()

	/**
	 * A missing sheet part clears nothing.
	 *
	 * @return void
	 */
	public function testAMissingSheetClearsNothing(): void {
		$this->assertSame([0, 0], (new XlsxHiddenCells())->clear(package: new OoxmlPackage(parts: []), sheet: 'xl/worksheets/none.xml'));
	}//end testAMissingSheetClearsNothing()
}//end class
