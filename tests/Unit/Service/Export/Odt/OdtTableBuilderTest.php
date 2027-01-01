<?php

/**
 * OdtTableBuilderTest: an HTML table or definition list becomes one ODF table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Export\Odt
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Export\Odt;

use DOMDocument;
use DOMElement;
use DOMXPath;
use OCA\OpenRegister\Service\Export\Odt\HtmlToOdt;
use OCA\OpenRegister\Service\Export\Odt\OdtTableBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Export\Odt\OdtTableBuilder::class)]
#[UsesClass(\OCA\OpenRegister\Service\Export\Odt\VisibleText::class)]
class OdtTableBuilderTest extends TestCase {

	/**
	 * The ODF document the table is built into.
	 *
	 * @var DOMDocument
	 */
	private DOMDocument $content;

	/**
	 * Build the ODF table for the first element of the HTML fragment.
	 *
	 * @param string $html       The HTML fragment.
	 * @param bool   $definition Build from a definition list rather than a table.
	 *
	 * @return DOMXPath An XPath over the built table, with the table as the document element.
	 */
	private function build(string $html, bool $definition=false): DOMXPath {
		$source = new DOMDocument();
		$source->loadHTML('<?xml encoding="UTF-8"><body>'.$html.'</body>', LIBXML_NOERROR | LIBXML_NOWARNING);
		$element = $source->getElementsByTagName('body')->item(0)->firstChild;
		$this->assertInstanceOf(DOMElement::class, $element);

		$this->content = new DOMDocument();
		$builder       = new OdtTableBuilder(content: $this->content, html: $element);
		$table         = $builder->table();
		if ($definition === true) {
			$table = $builder->definitionTable();
		}

		$this->content->appendChild($table);

		$xpath = new DOMXPath($this->content);
		$xpath->registerNamespace('table', HtmlToOdt::NS_TABLE);
		$xpath->registerNamespace('text', HtmlToOdt::NS_TEXT);
		$xpath->registerNamespace('office', HtmlToOdt::NS_OFFICE);

		return $xpath;
	}//end build()

	/**
	 * The texts of each body row.
	 *
	 * @param DOMXPath $xpath The built table.
	 *
	 * @return array<int, array<int, string>> The rows.
	 */
	private static function bodyRows(DOMXPath $xpath): array {
		$rows = [];
		foreach ($xpath->query('/table:table/table:table-row') as $row) {
			$cells = [];
			foreach ($xpath->query('table:table-cell', $row) as $cell) {
				$cells[] = $cell->textContent;
			}

			$rows[] = $cells;
		}

		return $rows;
	}//end bodyRows()

	/**
	 * Header and body rows are read, padded to the widest row, and the column count is declared.
	 *
	 * @return void
	 */
	public function testTableRowsArePaddedToTheWidestRow(): void {
		$xpath = $this->build(
			'<table><thead><tr><th>Naam</th><th>Plaats</th></tr></thead>'
			.'<tbody><tr><td>Jan</td></tr><tr><td>Piet</td><td>Utrecht</td><td>extra</td></tr></tbody></table>'
		);

		$this->assertSame('3', $xpath->evaluate('string(/table:table/table:table-column/@table:number-columns-repeated)'));
		$header = $xpath->query('/table:table/table:table-header-rows/table:table-row/table:table-cell');
		$this->assertSame(['Naam', 'Plaats', ''], array_map(static fn ($c) => $c->textContent, iterator_to_array($header)));
		$this->assertSame([['Jan', '', ''], ['Piet', 'Utrecht', 'extra']], self::bodyRows($xpath));
	}//end testTableRowsArePaddedToTheWidestRow()

	/**
	 * Body rows alternate between two styles; header cells take the header styles; every cell is a string value.
	 *
	 * @return void
	 */
	public function testStylesAlternateAndHeaderIsStyledApart(): void {
		$xpath = $this->build('<table><thead><tr><th>A</th></tr></thead><tbody><tr><td>1</td></tr><tr><td>2</td></tr><tr><td>3</td></tr></tbody></table>');

		$this->assertSame('OR_Table', $xpath->evaluate('string(/table:table/@table:style-name)'));
		$this->assertSame('OR_TH', $xpath->evaluate('string(//table:table-header-rows//table:table-cell/@table:style-name)'));
		$this->assertSame('OR_HeadCell', $xpath->evaluate('string(//table:table-header-rows//text:p/@text:style-name)'));
		$styles = array_map(
			static fn ($cell) => $cell->getAttributeNS(HtmlToOdt::NS_TABLE, 'style-name'),
			iterator_to_array($xpath->query('/table:table/table:table-row/table:table-cell'))
		);
		$this->assertSame(['OR_TD', 'OR_TD_Alt', 'OR_TD'], $styles);
		$this->assertSame('OR_Cell', $xpath->evaluate('string(/table:table/table:table-row[1]//text:p/@text:style-name)'));
		$this->assertSame(4, (int)$xpath->evaluate('count(//table:table-cell[@office:value-type="string"])'));
	}//end testStylesAlternateAndHeaderIsStyledApart()

	/**
	 * A table without thead has no header rows, and rows directly under the table are read too.
	 *
	 * @return void
	 */
	public function testBareRowsWithoutHeader(): void {
		$source = new DOMDocument();
		$table  = $source->createElement('table');
		foreach ([['x', 'y'], ['z']] as $cells) {
			$row = $source->createElement('tr');
			foreach ($cells as $text) {
				$row->appendChild($source->createElement('td', $text));
			}

			$table->appendChild($row);
		}

		$source->appendChild($table);
		$this->content = new DOMDocument();
		$this->content->appendChild((new OdtTableBuilder(content: $this->content, html: $table))->table());
		$xpath = new DOMXPath($this->content);
		$xpath->registerNamespace('table', HtmlToOdt::NS_TABLE);

		$this->assertSame(0, $xpath->query('//table:table-header-rows')->length);
		$this->assertSame([['x', 'y'], ['z', '']], self::bodyRows($xpath));
	}//end testBareRowsWithoutHeader()

	/**
	 * Cells other than th and td are skipped.
	 *
	 * @return void
	 */
	public function testOnlyThAndTdAreCells(): void {
		$source = new DOMDocument();
		$table  = $source->createElement('table');
		$row    = $source->createElement('tr');
		$row->appendChild($source->createElement('td', 'a'));
		$row->appendChild($source->createElement('span', 'skip'));
		$row->appendChild($source->createTextNode('loose'));
		$row->appendChild($source->createElement('th', 'b'));
		$table->appendChild($row);
		$source->appendChild($table);

		$this->content = new DOMDocument();
		$this->content->appendChild((new OdtTableBuilder(content: $this->content, html: $table))->table());
		$xpath = new DOMXPath($this->content);
		$xpath->registerNamespace('table', HtmlToOdt::NS_TABLE);

		$this->assertSame([['a', 'b']], self::bodyRows($xpath));
	}//end testOnlyThAndTdAreCells()

	/**
	 * An empty table still declares one column and carries no rows.
	 *
	 * @return void
	 */
	public function testEmptyTableDeclaresOneColumn(): void {
		$xpath = $this->build('<table></table>');

		$this->assertSame('1', $xpath->evaluate('string(/table:table/table:table-column/@table:number-columns-repeated)'));
		$this->assertSame([], self::bodyRows($xpath));
	}//end testEmptyTableDeclaresOneColumn()

	/**
	 * A definition list becomes term/description rows; a term without description is blank; a description before any term is dropped.
	 *
	 * @return void
	 */
	public function testDefinitionListBecomesTwoColumnRows(): void {
		$xpath = $this->build('<dl><dd>wees</dd><dt>Status</dt><dd>Open</dd><DT>Eigenaar</DT><dt>Plaats</dt><dd>Gouda</dd></dl>', true);

		$this->assertSame('2', $xpath->evaluate('string(/table:table/table:table-column/@table:number-columns-repeated)'));
		$this->assertSame(0, $xpath->query('//table:table-header-rows')->length);
		$this->assertSame([['Status', 'Open'], ['Eigenaar', ''], ['Plaats', 'Gouda']], self::bodyRows($xpath));
	}//end testDefinitionListBecomesTwoColumnRows()

	/**
	 * Tag names are compared case-insensitively, also where the DOM keeps their case.
	 *
	 * @return void
	 */
	public function testUppercaseTagNamesAreRead(): void {
		$source = new DOMDocument();
		$list   = $source->createElement('DL');
		$list->appendChild($source->createElement('DT', 'Status'));
		$list->appendChild($source->createElement('DD', 'Open'));
		$source->appendChild($list);

		$this->content = new DOMDocument();
		$this->content->appendChild((new OdtTableBuilder(content: $this->content, html: $list))->definitionTable());
		$xpath = new DOMXPath($this->content);
		$xpath->registerNamespace('table', HtmlToOdt::NS_TABLE);

		$this->assertSame([['Status', 'Open']], self::bodyRows($xpath));
	}//end testUppercaseTagNamesAreRead()
}//end class
