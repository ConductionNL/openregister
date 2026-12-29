<?php

/**
 * MdtoDocumentWriterBuildersTest
 *
 * Direct tests of {@see \OCA\OpenRegister\Service\Edepot\MdtoDocumentWriter}'s
 * element builders (text, textsIfPresent, begrip, verwijzing), which the
 * generator suites only reach through a whole MDTO document.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Edepot;

use DOMElement;
use DOMXPath;
use OCA\OpenRegister\Service\Edepot\MdtoBegrip;
use OCA\OpenRegister\Service\Edepot\MdtoDocumentWriter;
use OCA\OpenRegister\Service\Edepot\MdtoVerwijzing;
use PHPUnit\Framework\TestCase;

/**
 * The MDTO element builders write namespaced elements in the order MDTO expects.
 */
final class MdtoDocumentWriterBuildersTest extends TestCase {

	private MdtoDocumentWriter $writer;

	private DOMElement $content;

	/**
	 * A fresh informatieobject to build into.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->writer = new MdtoDocumentWriter();
		[, $this->content] = $this->writer->createDocument(kind: 'informatieobject');
	}//end setUp()

	/**
	 * Text writes a namespaced element with escaped content and returns it.
	 *
	 * @return void
	 */
	public function testTextWritesANamespacedElement(): void {
		$element = $this->writer->text(parent: $this->content, name: 'naam', content: 'Besluit <A> & B');

		$this->assertSame(MdtoDocumentWriter::MDTO_NAMESPACE, $element->namespaceURI);
		$this->assertSame('mdto:naam', $element->tagName);
		$this->assertSame('Besluit <A> & B', $element->textContent);
		$this->assertStringContainsString('<mdto:naam>Besluit &lt;A&gt; &amp; B</mdto:naam>', (string) $this->content->ownerDocument?->saveXML($element));
	}//end testTextWritesANamespacedElement()

	/**
	 * TextsIfPresent writes the non-null texts in the given order and skips nulls, keeping empty strings.
	 *
	 * @return void
	 */
	public function testTextsIfPresentSkipsOnlyNull(): void {
		$this->writer->textsIfPresent(parent: $this->content, texts: ['naam' => 'Dossier', 'omschrijving' => null, 'aggregatieniveau' => '']);

		$this->assertSame(['naam' => 'Dossier', 'aggregatieniveau' => ''], $this->children(element: $this->content));
	}//end testTextsIfPresentSkipsOnlyNull()

	/**
	 * A begrip carries label, code and its list as a verwijzing, in that order.
	 *
	 * @return void
	 */
	public function testBegripWithCode(): void {
		$this->writer->fillBegrip(element: $this->writer->element(parent: $this->content, name: 'classificatie'), begrip: new MdtoBegrip(label: 'Vergunning', list: 'Selectielijst 2020', code: '1.1'));

		$xpath = $this->xpath();
		$this->assertSame(['begripLabel' => 'Vergunning', 'begripCode' => '1.1', 'begripBegrippenlijst' => 'Selectielijst 2020'], $this->children(element: $this->first(xpath: $xpath, query: '//mdto:classificatie')));
		$this->assertSame('Selectielijst 2020', $xpath->evaluate('string(//mdto:begripBegrippenlijst/mdto:verwijzingNaam)'));
	}//end testBegripWithCode()

	/**
	 * A begrip without a code, or with an empty one, leaves begripCode out.
	 *
	 * @return void
	 */
	public function testBegripWithoutCode(): void {
		$this->writer->fillBegrip(element: $this->writer->element(parent: $this->content, name: 'a'), begrip: new MdtoBegrip(label: 'L', list: 'Lijst'));
		$this->writer->fillBegrip(element: $this->writer->element(parent: $this->content, name: 'b'), begrip: new MdtoBegrip(label: 'L', list: 'Lijst', code: ''));

		$this->assertSame(0, (int) $this->xpath()->evaluate('count(//mdto:begripCode)'));
		$this->assertSame(2, (int) $this->xpath()->evaluate('count(//mdto:begripLabel)'));
	}//end testBegripWithoutCode()

	/**
	 * A verwijzing names its target, and identifies it only when both kenmerk and bron are given.
	 *
	 * @return void
	 */
	public function testVerwijzingIdentifiesOnlyWithKenmerkAndBron(): void {
		$this->writer->fillVerwijzing(element: $this->writer->element(parent: $this->content, name: 'full'), verwijzing: new MdtoVerwijzing(naam: 'Gemeente', kenmerk: '0363', bron: 'CBS'));
		$this->writer->fillVerwijzing(element: $this->writer->element(parent: $this->content, name: 'noBron'), verwijzing: new MdtoVerwijzing(naam: 'Gemeente', kenmerk: '0363'));
		$this->writer->fillVerwijzing(element: $this->writer->element(parent: $this->content, name: 'emptyKenmerk'), verwijzing: new MdtoVerwijzing(naam: 'Gemeente', kenmerk: '', bron: 'CBS'));

		$xpath = $this->xpath();
		$this->assertSame('0363', $xpath->evaluate('string(//mdto:full/mdto:verwijzingIdentificatie/mdto:identificatieKenmerk)'));
		$this->assertSame('CBS', $xpath->evaluate('string(//mdto:full/mdto:verwijzingIdentificatie/mdto:identificatieBron)'));
		$this->assertSame(1, (int) $xpath->evaluate('count(//mdto:verwijzingIdentificatie)'));
		$this->assertSame(3, (int) $xpath->evaluate('count(//mdto:verwijzingNaam)'));
	}//end testVerwijzingIdentifiesOnlyWithKenmerkAndBron()

	/**
	 * fillBegrip and fillVerwijzing write into an element the caller made, after what it already holds,
	 * without adding a wrapper of their own.
	 *
	 * @return void
	 */
	public function testFillWritesIntoTheGivenElement(): void {
		$begrip = $this->writer->element(parent: $this->content, name: 'begripGegevens');
		$this->writer->text(parent: $begrip, name: 'eerder', content: 'x');
		$this->writer->fillBegrip(element: $begrip, begrip: new MdtoBegrip(label: 'Besluit', list: 'Lijst', code: 'B1'));

		$verwijzing = $this->writer->element(parent: $this->content, name: 'doel');
		$this->writer->fillVerwijzing(element: $verwijzing, verwijzing: new MdtoVerwijzing(naam: 'Archief', kenmerk: 'A-1', bron: 'NA'));

		$this->assertSame(
			expected: ['eerder' => 'x', 'begripLabel' => 'Besluit', 'begripCode' => 'B1', 'begripBegrippenlijst' => 'Lijst'],
			actual: $this->children(element: $begrip)
		);
		$this->assertSame(
			expected: ['verwijzingNaam' => 'Archief', 'verwijzingIdentificatie' => 'A-1NA'],
			actual: $this->children(element: $verwijzing)
		);
		$this->assertSame(expected: 2, actual: $this->content->childNodes->length);
	}//end testFillWritesIntoTheGivenElement()

	/**
	 * The direct children of an element, local name to text.
	 *
	 * @param DOMElement $element The element.
	 *
	 * @return array<string, string> Children.
	 */
	private function children(DOMElement $element): array {
		$children = [];
		foreach ($element->childNodes as $child) {
			if ($child instanceof DOMElement) {
				$children[(string) $child->localName] = $child->textContent;
			}
		}

		return $children;
	}//end children()

	/**
	 * An XPath over the document with the mdto prefix bound.
	 *
	 * @return DOMXPath The XPath.
	 */
	private function xpath(): DOMXPath {
		$xpath = new DOMXPath($this->content->ownerDocument);
		$xpath->registerNamespace('mdto', MdtoDocumentWriter::MDTO_NAMESPACE);
		return $xpath;
	}//end xpath()

	/**
	 * The first element a query finds.
	 *
	 * @param DOMXPath $xpath The XPath.
	 * @param string   $query The query.
	 *
	 * @return DOMElement The element.
	 */
	private function first(DOMXPath $xpath, string $query): DOMElement {
		$element = $xpath->query($query)->item(0);
		$this->assertInstanceOf(DOMElement::class, $element);
		return $element;
	}//end first()
}//end class
