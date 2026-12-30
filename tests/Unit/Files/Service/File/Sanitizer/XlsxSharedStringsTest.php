<?php

/**
 * XlsxSharedStrings unit tests.
 *
 * A shared string no remaining cell points to is emptied in place, keeping the indexes of the others.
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
use OCA\OpenRegister\Files\Service\File\Sanitizer\XlsxSharedStrings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Empties the shared strings no remaining cell points to.
 */
#[CoversClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\XlsxSharedStrings::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\OoxmlPackage::class)]
final class XlsxSharedStringsTest extends TestCase {

	/**
	 * The SpreadsheetML and relationship namespaces of a part's root.
	 */
	private const NS = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';

	/**
	 * Only the strings a remaining sheet's string cells point to keep their text; the item count stays.
	 *
	 * @return void
	 */
	public function testUnreferencedStringsAreEmptiedInPlace(): void {
		$sheet   = 'xl/worksheets/sheet1.xml';
		$package = new OoxmlPackage(
			parts: [
				$sheet => '<?xml version="1.0"?><worksheet ' . self::NS . '><sheetData><row r="1"><c r="A1" t="s"><v>2</v></c><c r="B1"><v>0</v></c></row></sheetData></worksheet>',
				'xl/sharedStrings.xml' => '<?xml version="1.0"?><sst ' . self::NS . '><si><t>geheim</t></si><si><r><t>ook</t></r></si><si><t>openbaar</t></si></sst>',
			]
		);

		(new XlsxSharedStrings())->emptyUnreferenced(package: $package, sheets: [$sheet]);
		$xml = (string) $package->get(name: 'xl/sharedStrings.xml');

		$this->assertStringContainsString('openbaar', $xml);
		$this->assertStringNotContainsString('geheim', $xml);
		$this->assertStringNotContainsString('ook', $xml);
		$this->assertSame(3, substr_count($xml, '<si>'));
	}//end testUnreferencedStringsAreEmptiedInPlace()

	/**
	 * A workbook without shared strings is left alone.
	 *
	 * @return void
	 */
	public function testAWorkbookWithoutSharedStringsIsLeftAlone(): void {
		$package = new OoxmlPackage(parts: ['xl/workbook.xml' => '<workbook/>']);

		(new XlsxSharedStrings())->emptyUnreferenced(package: $package, sheets: []);

		$this->assertFalse($package->has(name: 'xl/sharedStrings.xml'));
	}//end testAWorkbookWithoutSharedStringsIsLeftAlone()
}//end class
