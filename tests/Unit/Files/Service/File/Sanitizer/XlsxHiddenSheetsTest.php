<?php

/**
 * XlsxHiddenSheets unit tests.
 *
 * A hidden sheet goes with the parts only it used, its defined names, and the scopes and active tab that pointed past it.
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
use OCA\OpenRegister\Files\Service\File\Sanitizer\XlsxHiddenSheets;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Removes the hidden and very hidden sheets of a workbook.
 */
#[CoversClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\XlsxHiddenSheets::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\OoxmlPackage::class)]
final class XlsxHiddenSheetsTest extends TestCase {

	/**
	 * The SpreadsheetML and relationship namespaces of a part's root.
	 */
	private const NS = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';

	/**
	 * The relationship type prefix.
	 */
	private const RELS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

	/**
	 * A workbook with a visible, a hidden and a very hidden sheet.
	 *
	 * @return OoxmlPackage
	 */
	private function workbook(): OoxmlPackage {
		$rel  = static fn (string $id, string $type, string $target): string => '<Relationship Id="' . $id . '" Type="' . self::RELS . '/' . $type . '" Target="' . $target . '"/>';
		$rels = static fn (string ...$items): string => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . implode('', $items) . '</Relationships>';

		return new OoxmlPackage(
			parts: [
				'xl/workbook.xml' => '<?xml version="1.0"?><workbook ' . self::NS . '><bookViews><workbookView activeTab="2"/></bookViews><sheets>'
					. '<sheet name="Open" sheetId="1" r:id="rId1"/><sheet name="Intern" sheetId="2" state="hidden" r:id="rId2"/>'
					. '<sheet name="Diep" sheetId="3" state="veryHidden" r:id="rId3"/></sheets><definedNames>'
					. '<definedName name="Totaal">Open!$A$1</definedName><definedName name="Geheim">Intern!$A$1</definedName>'
					. '<definedName name="Lokaal" localSheetId="1">$A$1</definedName></definedNames></workbook>',
				'xl/_rels/workbook.xml.rels' => $rels(
					$rel('rId1', 'worksheet', 'worksheets/sheet1.xml'),
					$rel('rId2', 'worksheet', 'worksheets/sheet2.xml'),
					$rel('rId3', 'worksheet', 'worksheets/sheet3.xml')
				),
				'xl/worksheets/sheet1.xml' => '<?xml version="1.0"?><worksheet ' . self::NS . '/>',
				'xl/worksheets/sheet2.xml' => '<?xml version="1.0"?><worksheet ' . self::NS . '/>',
				'xl/worksheets/_rels/sheet2.xml.rels' => $rels($rel('rId1', 'drawing', '../drawings/drawing2.xml')),
				'xl/drawings/drawing2.xml' => '<?xml version="1.0"?><drawing>intern</drawing>',
				'xl/worksheets/sheet3.xml' => '<?xml version="1.0"?><worksheet ' . self::NS . '/>',
			]
		);
	}//end workbook()

	/**
	 * Hidden and very hidden sheets go with their parts and names; the visible sheet and its name stay.
	 *
	 * @return void
	 */
	public function testHiddenSheetsGoWithTheirPartsAndNames(): void {
		$package = $this->workbook();

		$removed  = (new XlsxHiddenSheets())->remove(package: $package);
		$workbook = (string) $package->get(name: 'xl/workbook.xml');

		$this->assertSame(2, $removed);
		$this->assertTrue($package->has(name: 'xl/worksheets/sheet1.xml'));
		$this->assertFalse($package->has(name: 'xl/worksheets/sheet2.xml'));
		$this->assertFalse($package->has(name: 'xl/worksheets/sheet3.xml'));
		$this->assertFalse($package->has(name: 'xl/drawings/drawing2.xml'));
		$this->assertStringContainsString('name="Open"', $workbook);
		$this->assertStringNotContainsString('name="Intern"', $workbook);
		$this->assertStringContainsString('name="Totaal"', $workbook);
		$this->assertStringNotContainsString('name="Geheim"', $workbook);
		$this->assertStringNotContainsString('name="Lokaal"', $workbook);
		$this->assertStringNotContainsString('activeTab="2"', $workbook);
	}//end testHiddenSheetsGoWithTheirPartsAndNames()

	/**
	 * A workbook without hidden sheets is left as it is.
	 *
	 * @return void
	 */
	public function testAWorkbookWithoutHiddenSheetsRemovesNone(): void {
		$package = new OoxmlPackage(
			parts: ['xl/workbook.xml' => '<?xml version="1.0"?><workbook ' . self::NS . '><sheets><sheet name="Open" sheetId="1" r:id="rId1"/></sheets></workbook>']
		);

		$this->assertSame(0, (new XlsxHiddenSheets())->remove(package: $package));
		$this->assertStringContainsString('name="Open"', (string) $package->get(name: 'xl/workbook.xml'));
	}//end testAWorkbookWithoutHiddenSheetsRemovesNone()
}//end class
