<?php

declare(strict_types=1);

/**
 * WordTextReader scenario tests: the text-extraction-word Thens on built DOCX packages
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

use OCA\OpenRegister\Files\Service\TextExtraction\WordTextReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Each test builds a small DOCX package holding exactly the text a
 * text-extraction-word scenario names, and reads it the way extractWord()
 * reads a Word2007 document.
 *
 */
#[CoversClass(\OCA\OpenRegister\Files\Service\TextExtraction\WordTextReader::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\OoxmlPackage::class)]
class WordTextReaderScenarioTest extends TestCase {

	private const NS_W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

	private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

	/**
	 * A paragraph holding one run of text.
	 *
	 * @param string $text The run text.
	 *
	 * @return string
	 */
	private static function p(string $text): string {
		return '<w:p><w:r><w:t xml:space="preserve">' . htmlspecialchars($text, ENT_XML1) . '</w:t></w:r></w:p>';
	}//end p()

	/**
	 * A table with one row whose cells hold the given inner XML.
	 *
	 * @param string ...$cells The inner XML of each cell.
	 *
	 * @return string
	 */
	private static function table(string ...$cells): string {
		$row = '';
		foreach ($cells as $cell) {
			$row .= '<w:tc>' . $cell . '</w:tc>';
		}

		return '<w:tbl><w:tr>' . $row . '</w:tr></w:tbl>';
	}//end table()

	/**
	 * Build a DOCX package and read it as Word2007.
	 *
	 * @param string                $body      The inner XML of `w:body`.
	 * @param array<string, string> $sideParts Side parts by relationship kind (header, footer, footnotes, endnotes) => root XML.
	 *
	 * @return string|null
	 */
	private static function readDocx(string $body, array $sideParts = []): ?string {
		$path = (string) tempnam(sys_get_temp_dir(), 'or-docx');
		$zip = new \ZipArchive();
		$zip->open($path, \ZipArchive::OVERWRITE);
		$zip->addFromString(
			'_rels/.rels',
			'<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			. '<Relationship Id="rId1" Type="' . self::REL . '/officeDocument" Target="word/document.xml"/></Relationships>'
		);
		$zip->addFromString(
			'word/document.xml',
			'<?xml version="1.0" encoding="UTF-8"?><w:document xmlns:w="' . self::NS_W . '"><w:body>' . $body . '</w:body></w:document>'
		);

		$rels = '';
		$n = 1;
		foreach ($sideParts as $kind => $xml) {
			$rels .= '<Relationship Id="rId' . $n . '" Type="' . self::REL . '/' . $kind . '" Target="' . $kind . $n . '.xml"/>';
			$zip->addFromString('word/' . $kind . $n . '.xml', '<?xml version="1.0" encoding="UTF-8"?>' . $xml);
			$n++;
		}

		$zip->addFromString(
			'word/_rels/document.xml.rels',
			'<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '</Relationships>'
		);
		$zip->close();
		$bytes = (string) file_get_contents($path);
		unlink($path);

		return (new WordTextReader())->read(bytes: $bytes, format: 'Word2007');
	}//end readDocx()

	/**
	 * Every cell of a single-level table is in the flat output.
	 *
	 * @spec openspec/specs/text-extraction-word/spec.md#scenario-single-level-table-cell-text-is-extracted
	 *
	 * @return void
	 */
	public function testEveryCellOfATableIsRead(): void {
		$text = (string) self::readDocx(
			body: self::table(self::p('Aanvrager'), self::p('BSN')) . self::table(self::p('J. de Vries'), self::p('123456782'))
		);

		foreach (['Aanvrager', 'BSN', 'J. de Vries', '123456782'] as $cell) {
			$this->assertStringContainsString($cell, $text);
		}
	}//end testEveryCellOfATableIsRead()

	/**
	 * A table inside a cell is read by the same path.
	 *
	 * @spec openspec/specs/text-extraction-word/spec.md#scenario-nested-table-cell-text-is-extracted
	 *
	 * @return void
	 */
	public function testANestedTablesCellIsRead(): void {
		$text = (string) self::readDocx(body: self::table(self::p('Buiten') . self::table(self::p('Detail-A'))));

		$this->assertStringContainsString('Detail-A', $text);
		$this->assertStringContainsString('Buiten', $text);
	}//end testANestedTablesCellIsRead()

	/**
	 * A multi-run paragraph and a list item inside a cell are both read.
	 *
	 * @spec openspec/specs/text-extraction-word/spec.md#scenario-textrun-and-list-item-text-inside-cells-is-extracted
	 *
	 * @return void
	 */
	public function testARunGroupAndAListItemInACellAreRead(): void {
		$textRun = '<w:p><w:r><w:t xml:space="preserve">samengesteld </w:t></w:r><w:r><w:rPr><w:b/></w:rPr><w:t>blok</w:t></w:r></w:p>';
		$listItem = '<w:p><w:pPr><w:numPr><w:ilvl w:val="0"/><w:numId w:val="1"/></w:numPr></w:pPr><w:r><w:t>punt 1</w:t></w:r></w:p>';

		$text = (string) self::readDocx(body: self::table($textRun . $listItem));

		$this->assertStringContainsString('samengesteld blok', $text);
		$this->assertStringContainsString('punt 1', $text);
	}//end testARunGroupAndAListItemInACellAreRead()

	/**
	 * Header text, also inside a table in the header, is read.
	 *
	 * @spec openspec/specs/text-extraction-word/spec.md#scenario-header-text-is-extracted
	 *
	 * @return void
	 */
	public function testTheHeaderIsRead(): void {
		$text = (string) self::readDocx(
			body: self::p('Besluit'),
			sideParts: ['header' => '<w:hdr xmlns:w="' . self::NS_W . '">' . self::p('Gemeente Voorbeeld — Concept') . self::table(self::p('Kenmerk')) . '</w:hdr>']
		);

		$this->assertStringContainsString('Gemeente Voorbeeld — Concept', $text);
		$this->assertStringContainsString('Kenmerk', $text);
	}//end testTheHeaderIsRead()

	/**
	 * Footer text is read.
	 *
	 * @spec openspec/specs/text-extraction-word/spec.md#scenario-footer-text-is-extracted
	 *
	 * @return void
	 */
	public function testTheFooterIsRead(): void {
		$text = (string) self::readDocx(
			body: self::p('Besluit'),
			sideParts: ['footer' => '<w:ftr xmlns:w="' . self::NS_W . '">' . self::p('Pagina 1 van 3') . '</w:ftr>']
		);

		$this->assertStringContainsString('Pagina 1 van 3', $text);
	}//end testTheFooterIsRead()

	/**
	 * A footnote's text is read once and its separator note is not.
	 *
	 * @spec openspec/specs/text-extraction-word/spec.md#scenario-footnote-text-is-extracted
	 *
	 * @return void
	 */
	public function testAFootnoteIsReadOnce(): void {
		$notes = '<w:footnotes xmlns:w="' . self::NS_W . '">'
			. '<w:footnote w:type="separator" w:id="-1">' . self::p('SEPARATOR') . '</w:footnote>'
			. '<w:footnote w:id="1">' . self::p('Conform artikel 5.1 Woo') . '</w:footnote></w:footnotes>';

		$text = (string) self::readDocx(body: self::p('Besluit'), sideParts: ['footnotes' => $notes]);

		$this->assertSame(1, substr_count($text, 'Conform artikel 5.1 Woo'));
		$this->assertStringNotContainsString('SEPARATOR', $text);
	}//end testAFootnoteIsReadOnce()

	/**
	 * An endnote's text is read once and its separator note is not.
	 *
	 * @spec openspec/specs/text-extraction-word/spec.md#scenario-endnote-text-is-extracted
	 *
	 * @return void
	 */
	public function testAnEndnoteIsReadOnce(): void {
		$notes = '<w:endnotes xmlns:w="' . self::NS_W . '">'
			. '<w:endnote w:type="continuationSeparator" w:id="0">' . self::p('SEPARATOR') . '</w:endnote>'
			. '<w:endnote w:id="1">' . self::p('Zie bijlage II') . '</w:endnote></w:endnotes>';

		$text = (string) self::readDocx(body: self::p('Besluit'), sideParts: ['endnotes' => $notes]);

		$this->assertSame(1, substr_count($text, 'Zie bijlage II'));
		$this->assertStringNotContainsString('SEPARATOR', $text);
	}//end testAnEndnoteIsReadOnce()

	/**
	 * A body nested past libxml's depth limit is unreadable: null, no error.
	 *
	 * @spec openspec/specs/text-extraction-word/spec.md#scenario-pathologically-deep-nesting-does-not-crash-extraction
	 *
	 * @return void
	 */
	public function testABodyNestedPastTheLimitGivesNull(): void {
		$depth = 300;
		$body = str_repeat('<w:tbl><w:tr><w:tc>', $depth) . self::p('diep') . str_repeat('</w:tc></w:tr></w:tbl>', $depth);

		$this->assertNull(self::readDocx(body: $body));
	}//end testABodyNestedPastTheLimitGivesNull()

	/**
	 * Only the current text of a tracked change is read, split runs joined.
	 *
	 * @spec openspec/specs/text-extraction-word/spec.md#scenario-only-the-current-text-of-a-tracked-change-is-read
	 *
	 * @return void
	 */
	public function testOnlyTheCurrentTextOfATrackedChangeIsRead(): void {
		$paragraph = '<w:p><w:r><w:t xml:space="preserve">Het bedrag is </w:t></w:r>'
			. '<w:del w:id="1" w:author="A"><w:r><w:delText>12.000</w:delText></w:r></w:del>'
			. '<w:ins w:id="2" w:author="A"><w:r><w:t>15.</w:t></w:r><w:r><w:t>000</w:t></w:r></w:ins>'
			. '<w:r><w:t xml:space="preserve"> euro.</w:t></w:r></w:p>';

		$text = (string) self::readDocx(body: $paragraph);

		$this->assertStringContainsString('Het bedrag is 15.000 euro.', $text);
		$this->assertStringNotContainsString('12.000', $text);
	}//end testOnlyTheCurrentTextOfATrackedChangeIsRead()
}//end class
