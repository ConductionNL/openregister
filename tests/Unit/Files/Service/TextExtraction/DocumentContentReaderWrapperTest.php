<?php

/**
 * DocumentContentReaderWrapperTest
 *
 * Direct tests of DocumentContentReader::wrapperContent(): which block
 * container a content control or custom XML wrapper holds.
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
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/text-extraction-document/spec.md#requirement-hostile-input-is-bounded-req-docx-009
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

use DOMDocument;
use DOMElement;
use OCA\OpenRegister\Files\Service\TextExtraction\DocumentContentReader;
use PHPUnit\Framework\TestCase;

/**
 * Wrappers read by {@see DocumentContentReader::wrapperContent()}.
 */
class DocumentContentReaderWrapperTest extends TestCase {

	private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

	/**
	 * The first element of the body.
	 *
	 * @param string $xml The body markup.
	 *
	 * @return DOMElement
	 */
	private function first(string $xml): DOMElement {
		$doc = new DOMDocument();
		$doc->loadXML('<w:document xmlns:w="' . self::W . '"><w:body>' . $xml . '</w:body></w:document>');
		$body = $doc->getElementsByTagNameNS(self::W, 'body')->item(0);
		foreach ($body->childNodes as $node) {
			if ($node instanceof DOMElement) {
				return $node;
			}
		}

		$this->fail('No element in the body.');
	}//end first()

	/**
	 * A content control gives its sdtContent, not the properties before it.
	 *
	 * @return void
	 */
	public function testContentControlGivesItsContent(): void {
		$sdt = $this->first('<w:sdt><w:sdtPr><w:alias w:val="x"/></w:sdtPr><w:sdtContent><w:p/></w:sdtContent></w:sdt>');

		$content = (new DocumentContentReader())->wrapperContent(element: $sdt);

		$this->assertInstanceOf(DOMElement::class, $content);
		$this->assertSame('sdtContent', $content->localName);
		$this->assertSame($sdt, $content->parentNode);
		$this->assertSame('p', $content->firstChild->localName);
	}//end testContentControlGivesItsContent()

	/**
	 * A content control without content gives null.
	 *
	 * @return void
	 */
	public function testContentControlWithoutContentGivesNull(): void {
		$sdt = $this->first('<w:sdt><w:sdtPr/></w:sdt>');

		$this->assertNull((new DocumentContentReader())->wrapperContent(element: $sdt));
	}//end testContentControlWithoutContentGivesNull()

	/**
	 * Only a direct sdtContent child counts, not one nested deeper.
	 *
	 * @return void
	 */
	public function testNestedContentIsNotTheWrapperContent(): void {
		$sdt = $this->first('<w:sdt><w:sdtPr><w:sdtContent/></w:sdtPr></w:sdt>');

		$this->assertNull((new DocumentContentReader())->wrapperContent(element: $sdt));
	}//end testNestedContentIsNotTheWrapperContent()

	/**
	 * Custom XML is its own container.
	 *
	 * @return void
	 */
	public function testCustomXmlIsItsOwnContainer(): void {
		$custom = $this->first('<w:customXml w:element="invoice"><w:p/></w:customXml>');

		$this->assertSame($custom, (new DocumentContentReader())->wrapperContent(element: $custom));
	}//end testCustomXmlIsItsOwnContainer()

	/**
	 * Anything else is not a block wrapper.
	 *
	 * @return void
	 */
	public function testOtherElementsGiveNull(): void {
		$reader = new DocumentContentReader();

		$this->assertNull($reader->wrapperContent(element: $this->first('<w:p><w:sdtContent/></w:p>')));
		$this->assertNull($reader->wrapperContent(element: $this->first('<w:sdtContent><w:p/></w:sdtContent>')));
		$this->assertNull($reader->wrapperContent(element: $this->first('<w:tbl><w:sdtContent><w:p/></w:sdtContent></w:tbl>')));
	}//end testOtherElementsGiveNull()
}//end class
