<?php

/**
 * Unit tests for MdtoSequencePlacement on hand-built informatieobject elements.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Edepot;

use DOMElement;
use OCA\OpenRegister\Service\Edepot\MdtoDocumentWriter;
use OCA\OpenRegister\Service\Edepot\MdtoSequencePlacement;
use OCA\OpenRegister\Support\NameList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The node an element goes before: the next later element, past text nodes and unknown elements.
 */
#[CoversClass(MdtoSequencePlacement::class)]
#[UsesClass(MdtoDocumentWriter::class)]
#[UsesClass(NameList::class)]
class MdtoSequencePlacementTest extends TestCase {

	/**
	 * An informatieobject holding a text node, then the given child elements.
	 *
	 * @param list<string> $children The child element names.
	 *
	 * @return DOMElement
	 */
	private static function root(array $children): DOMElement {
		$writer       = new MdtoDocumentWriter();
		[$dom, $root] = $writer->createDocument(kind: 'informatieobject');
		$root->appendChild($dom->createTextNode("\n  "));
		foreach ($children as $name) {
			$writer->text(parent: $root, name: $name, content: 'x');
		}

		return $root;
	}//end root()

	/**
	 * An element goes before the first child the sequence puts after it.
	 *
	 * @return void
	 */
	public function testSuccessorIsFirstLaterElement(): void {
		$root = self::root(children: ['identificatie', 'naam', 'waardering', 'bewaartermijn']);

		$successor = (new MdtoSequencePlacement())->successor(root: $root, name: 'trefwoord');

		$this->assertInstanceOf(expected: DOMElement::class, actual: $successor);
		$this->assertSame(expected: 'waardering', actual: $successor->localName);
	}//end testSuccessorIsFirstLaterElement()

	/**
	 * An element that comes after every child is appended.
	 *
	 * @return void
	 */
	public function testAppendsAfterTheLastElement(): void {
		$root = self::root(children: ['identificatie', 'naam']);

		$this->assertNull(actual: (new MdtoSequencePlacement())->successor(root: $root, name: 'waardering'));
	}//end testAppendsAfterTheLastElement()

	/**
	 * Text nodes and elements outside the sequence are never a successor.
	 *
	 * @return void
	 */
	public function testSkipsTextAndUnknownElements(): void {
		$root = self::root(children: ['identificatie', 'nietInDeReeks', 'bewaartermijn']);

		$successor = (new MdtoSequencePlacement())->successor(root: $root, name: 'naam');

		$this->assertInstanceOf(expected: DOMElement::class, actual: $successor);
		$this->assertSame(expected: 'bewaartermijn', actual: $successor->localName);
	}//end testSkipsTextAndUnknownElements()
}//end class
