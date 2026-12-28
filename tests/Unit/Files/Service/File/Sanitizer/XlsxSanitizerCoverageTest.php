<?php

/**
 * XlsxSanitizerCoverageTest
 *
 * Edge cases of {@see \OCA\OpenRegister\Files\Service\File\Sanitizer\XlsxSanitizer}
 * the fixture workbook of XlsxSanitizerTest does not reach: a package without
 * a workbook part, a workbook with nothing hidden, a sheet whose part is
 * empty, a sheet whose relationships hold no comments, and a workbook without
 * shared strings. Each package is built in-test with ZipArchive and the
 * sanitised package is read back.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File\Sanitizer;

use OCA\OpenRegister\Files\Service\File\Sanitizer\XlsxSanitizer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/**
 * A workbook with little or nothing to remove keeps what it has.
 *
 */
#[CoversClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\XlsxSanitizer::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\OoxmlPackage::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\OoxmlPackageReader::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\OoxmlPartNames::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\OoxmlCommonParts::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\OfficePartSurgery::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\MetadataMask::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\SanitizationHiddenCounts::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\SanitizationReport::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\SanitizationRevisionCounts::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\SanitizationStructureCounts::class)]
class XlsxSanitizerCoverageTest extends TestCase {

	private const NS = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';

	private const RELS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

	private const CONTENT_TYPES = '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/></Types>';

	/**
	 * Paths to delete after the test.
	 *
	 * @var list<string>
	 */
	private array $paths = [];

	/**
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ($this->paths as $path) {
			@unlink($path);
		}
	}//end tearDown()

	public function testAPackageWithoutAWorkbookIsWrittenWithNothingCounted(): void {
		[$out, $report] = $this->sanitise(parts: [
			'[Content_Types].xml' => self::CONTENT_TYPES,
			'xl/styles.xml' => '<?xml version="1.0"?><styleSheet ' . self::NS . '/>',
		]);

		$this->assertArrayHasKey('xl/styles.xml', $out, 'a part was lost from a package without a workbook');
		$this->assertArrayNotHasKey('xl/workbook.xml', $out);
		$this->assertArrayNotHasKey('xl/sharedStrings.xml', $out, 'shared strings appeared out of nowhere');
		$this->assertSame(0, $report['hiddenSheetsRemoved']);
		$this->assertSame(0, $report['hiddenRowsCleared']);
		$this->assertSame(0, $report['hiddenColumnsCleared']);
		$this->assertSame(0, $report['commentsRemoved']);
		$this->assertSame(0, $report['trackedChangesDropped']);
	}

	public function testAWorkbookWithNothingHiddenKeepsItsViewAndItsDrawings(): void {
		$rel = static fn (string $id, string $type, string $target): string => '<Relationship Id="' . $id . '" Type="' . $type . '" Target="' . $target . '"/>';
		$rels = static fn (string ...$items): string => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . implode('', $items) . '</Relationships>';

		[$out, $report] = $this->sanitise(parts: [
			'[Content_Types].xml' => self::CONTENT_TYPES,
			'xl/workbook.xml' => '<?xml version="1.0"?><workbook ' . self::NS . '><bookViews><workbookView activeTab="2" firstSheet="1"/></bookViews><sheets>'
				. '<sheet name="Een" sheetId="1" r:id="rId1"/><sheet name="Twee" sheetId="2" r:id="rId2"/><sheet name="Drie" sheetId="3" r:id="rId3"/></sheets></workbook>',
			'xl/_rels/workbook.xml.rels' => $rels(
				$rel('rId1', self::RELS . '/worksheet', 'worksheets/sheet1.xml'),
				$rel('rId2', self::RELS . '/worksheet', 'worksheets/sheet2.xml'),
				$rel('rId3', self::RELS . '/worksheet', 'worksheets/sheet3.xml'),
				$rel('rId4', self::RELS . '/worksheet', 'worksheets/missing.xml')
			),
			'xl/worksheets/sheet1.xml' => '<?xml version="1.0"?><worksheet ' . self::NS . '><sheetData><row r="1"><c r="A1"><v>42</v></c></row></sheetData><drawing r:id="rId1"/></worksheet>',
			'xl/worksheets/_rels/sheet1.xml.rels' => $rels($rel('rId1', self::RELS . '/drawing', '../drawings/drawing1.xml')),
			'xl/drawings/drawing1.xml' => '<?xml version="1.0"?><drawing>grafiek</drawing>',
			// An empty sheet part: present in the package, but nothing to parse.
			'xl/worksheets/sheet2.xml' => '   ',
			// An empty sheet part that still has a comments relationship.
			'xl/worksheets/sheet3.xml' => '',
			'xl/worksheets/_rels/sheet3.xml.rels' => $rels($rel('rId1', self::RELS . '/comments', '../comments3.xml')),
			'xl/comments3.xml' => '<?xml version="1.0"?><comments ' . self::NS . '><commentList><comment ref="A1"><text><t>Geheim commentaar</t></text></comment></commentList></comments>',
		]);

		$this->assertSame(0, $report['hiddenSheetsRemoved']);
		$this->assertStringContainsString('activeTab="2"', $out['xl/workbook.xml'], 'the view was reset although no sheet was removed');
		$this->assertStringContainsString('firstSheet="1"', $out['xl/workbook.xml']);
		$this->assertSame(3, substr_count($out['xl/workbook.xml'], '<sheet '));
		$this->assertSame('<?xml version="1.0"?><drawing>grafiek</drawing>', $out['xl/drawings/drawing1.xml'], 'a drawing that is not a comment drawing was removed');
		$this->assertStringContainsString('drawing1.xml', $out['xl/worksheets/_rels/sheet1.xml.rels']);
		$this->assertStringContainsString('<c r="A1"><v>42</v></c>', $out['xl/worksheets/sheet1.xml']);
		$this->assertSame('   ', $out['xl/worksheets/sheet2.xml'], 'an empty sheet part was rewritten');
		$this->assertSame('', $out['xl/worksheets/sheet3.xml']);
		$this->assertArrayNotHasKey('xl/comments3.xml', $out, 'the comments of an empty sheet stayed');
		$this->assertStringNotContainsString('comments3.xml', $out['xl/worksheets/_rels/sheet3.xml.rels']);
		$this->assertSame(1, $report['commentsRemoved']);
		$this->assertSame(0, $report['hiddenRowsCleared']);
		$this->assertSame(0, $report['hiddenColumnsCleared']);
	}

	public function testAHiddenSheetTakesItsLocalNamesAndShiftsTheScopesAfterIt(): void {
		$rel = static fn (string $id, string $target): string => '<Relationship Id="' . $id . '" Type="' . self::RELS . '/worksheet" Target="' . $target . '"/>';
		$sheet = '<?xml version="1.0"?><worksheet ' . self::NS . '><sheetData/></worksheet>';

		[$out, $report] = $this->sanitise(parts: [
			'[Content_Types].xml' => self::CONTENT_TYPES,
			'xl/workbook.xml' => '<?xml version="1.0"?><workbook ' . self::NS . '><sheets>'
				. '<sheet name="Eerste" sheetId="1" r:id="rId1"/><sheet name="Weg" sheetId="2" state="veryHidden" r:id="rId2"/><sheet name="Derde" sheetId="3" r:id="rId3"/></sheets><definedNames>'
				. '<definedName name="Op1" localSheetId="0">Eerste!$A$1</definedName>'
				. '<definedName name="OpWeg" localSheetId="1">$B$2</definedName>'
				. '<definedName name="Op3" localSheetId="2">Derde!$C$3</definedName>'
				. '<definedName name="NaarWeg">Weg!$A$1</definedName></definedNames></workbook>',
			'xl/_rels/workbook.xml.rels' => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
				. $rel('rId1', 'worksheets/sheet1.xml') . $rel('rId2', 'worksheets/sheet2.xml') . $rel('rId3', 'worksheets/sheet3.xml') . '</Relationships>',
			'xl/worksheets/sheet1.xml' => $sheet,
			'xl/worksheets/sheet2.xml' => $sheet,
			'xl/worksheets/sheet3.xml' => $sheet,
		]);

		$workbook = $out['xl/workbook.xml'];
		$this->assertSame(1, $report['hiddenSheetsRemoved']);
		$this->assertArrayNotHasKey('xl/worksheets/sheet2.xml', $out);
		$this->assertStringNotContainsString('OpWeg', $workbook, 'a name scoped to the removed sheet stayed');
		$this->assertStringNotContainsString('NaarWeg', $workbook, 'a name pointing at the removed sheet stayed');
		$this->assertStringContainsString('<definedName name="Op1" localSheetId="0">', $workbook, 'a scope before the removed sheet moved');
		$this->assertStringContainsString('<definedName name="Op3" localSheetId="1">', $workbook, 'a scope after the removed sheet did not shift down');
	}

	public function testHiddenColumnRangesAndTrueFlagsClearTheirCells(): void {
		$rels = '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			. '<Relationship Id="rId1" Type="' . self::RELS . '/worksheet" Target="worksheets/sheet1.xml"/></Relationships>';

		[$out, $report] = $this->sanitise(parts: [
			'[Content_Types].xml' => self::CONTENT_TYPES,
			'xl/workbook.xml' => '<?xml version="1.0"?><workbook ' . self::NS . '><sheets><sheet name="Een" sheetId="1" r:id="rId1"/></sheets></workbook>',
			'xl/_rels/workbook.xml.rels' => $rels,
			'xl/worksheets/sheet1.xml' => '<?xml version="1.0"?><worksheet ' . self::NS . '><cols><col min="2" max="3" hidden="true"/><col min="27" max="27" hidden="TRUE"/><col min="5" max="5" hidden="0"/></cols><sheetData>'
				. '<row r="1"><c r="A1"><v>1</v></c><c r="B1"><v>2</v></c><c r="C1"><v>3</v></c><c r="E1"><v>5</v></c><c r="AA1"><v>27</v></c><c r="AB1"><v>28</v></c></row>'
				. '<row r="2" hidden="true"><c r="A2"><v>9</v></c></row></sheetData></worksheet>',
		]);

		$sheet = $out['xl/worksheets/sheet1.xml'];
		$this->assertStringContainsString('<c r="A1"><v>1</v></c>', $sheet);
		$this->assertStringNotContainsString('r="B1"', $sheet);
		$this->assertStringNotContainsString('r="C1"', $sheet);
		$this->assertStringContainsString('<c r="E1"><v>5</v></c>', $sheet, 'a column with hidden="0" was cleared');
		$this->assertStringNotContainsString('r="AA1"', $sheet, 'a two-letter column reference was not resolved');
		$this->assertStringContainsString('<c r="AB1"><v>28</v></c>', $sheet);
		$this->assertStringNotContainsString('r="A2"', $sheet);
		$this->assertSame(1, $report['hiddenRowsCleared']);
		$this->assertSame(3, $report['hiddenColumnsCleared']);
	}

	public function testANumberInACellDoesNotKeepTheSharedStringAtThatIndex(): void {
		$rels = '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			. '<Relationship Id="rId1" Type="' . self::RELS . '/worksheet" Target="worksheets/sheet1.xml"/>'
			. '<Relationship Id="rId2" Type="' . self::RELS . '/sharedStrings" Target="sharedStrings.xml"/></Relationships>';

		[$out] = $this->sanitise(parts: [
			'[Content_Types].xml' => self::CONTENT_TYPES,
			'xl/workbook.xml' => '<?xml version="1.0"?><workbook ' . self::NS . '><sheets><sheet name="Een" sheetId="1" r:id="rId1"/></sheets></workbook>',
			'xl/_rels/workbook.xml.rels' => $rels,
			'xl/worksheets/sheet1.xml' => '<?xml version="1.0"?><worksheet ' . self::NS . '><sheetData><row r="1">'
				. '<c r="A1" t="s"><v>0</v></c><c r="B1"><v>1</v></c><c r="C1" t="s"/></row></sheetData></worksheet>',
			'xl/sharedStrings.xml' => '<?xml version="1.0"?><sst ' . self::NS . ' count="2" uniqueCount="2"><si><t>Openbare tekst</t></si><si><t>Jan Jansen</t></si></sst>',
		]);

		$this->assertStringContainsString('Openbare tekst', $out['xl/sharedStrings.xml'], 'a string a cell points to was emptied');
		$this->assertStringNotContainsString('Jan Jansen', $out['xl/sharedStrings.xml'], 'the number 1 in a plain cell kept shared string 1');
		$this->assertSame(2, substr_count($out['xl/sharedStrings.xml'], '<si'), 'the string indexes moved');
	}

	/**
	 * Zip the parts, sanitise them, and read the output back.
	 *
	 * @param array<string, string> $parts The parts.
	 *
	 * @return array{0: array<string, string>, 1: array<string, mixed>} The output parts and the report.
	 */
	private function sanitise(array $parts): array {
		$source = tempnam(sys_get_temp_dir(), 'xlsx_') . '.xlsx';
		$dest = tempnam(sys_get_temp_dir(), 'xlsx_out_') . '.xlsx';
		array_push($this->paths, $source, $dest);

		$zip = new ZipArchive();
		$zip->open($source, (ZipArchive::CREATE | ZipArchive::OVERWRITE));
		foreach ($parts as $name => $bytes) {
			$zip->addFromString($name, $bytes);
		}

		$zip->close();

		$report = (new XlsxSanitizer(sentinel: 'Geanonimiseerd'))->sanitize($source, $dest)->jsonSerialize();

		$out = [];
		$zip = new ZipArchive();
		$this->assertTrue($zip->open($dest), 'the output is not a zip package');
		for ($index = 0; $index < $zip->numFiles; $index++) {
			$out[(string) $zip->getNameIndex($index)] = (string) $zip->getFromIndex($index);
		}

		$zip->close();

		return [$out, $report];
	}//end sanitise()
}//end class
