<?php

/**
 * Unit tests for MdtoSequencePlacement on hand-built informatieobject elements.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Edepot;

use DOMElement;
use OCA\OpenRegister\Service\Edepot\MdtoDocumentWriter;
use OCA\OpenRegister\Service\Edepot\MdtoSequencePlacement;
use PHPUnit\Framework\TestCase;

/**
 * Where a supplement goes in the informatieobject sequence, and which children are already there.
 *
 * @covers \OCA\OpenRegister\Service\Edepot\MdtoSequencePlacement
 * @uses   \OCA\OpenRegister\Service\Edepot\MdtoDocumentWriter
 * @uses   \OCA\OpenRegister\Support\NameList
 */
class MdtoSequencePlacementTest extends TestCase {

	/**
	 * An informatieobject with a text node before each of the given child elements.
	 *
	 * @param list<string> $children The child element names.
	 *
	 * @return DOMElement
	 */
	private static function root(array $children): DOMElement {
		$writer        = new MdtoDocumentWriter();
		[$dom, $root] = $writer->createDocument(kind: 'informatieobject');
		foreach ($children as $name) {
			$root->appendChild($dom->createTextNode("\n  "));
			$writer->text(parent: $root, name: $name, content: 'x');
		}

		return $root;
	}//end root()

	/**
	 * The successor is the first element the sequence puts later, past text nodes and earlier elements.
	 *
	 * @return void
	 */
	public function testTheSuccessorIsTheFirstLaterElement(): void {
		$root = self::root(children: ['identificatie', 'naam', 'waardering', 'bewaartermijn']);

		$successor = (new MdtoSequencePlacement())->successor(root: $root, name: 'omschrijving');

		self::assertInstanceOf(DOMElement::class, $successor);
		self::assertSame('waardering', $successor->localName);
	}//end testTheSuccessorIsTheFirstLaterElement()

	/**
	 * An element that belongs after every child gets no successor, so it is appended.
	 *
	 * @return void
	 */
	public function testAnElementAfterEveryChildIsAppended(): void {
		$root = self::root(children: ['identificatie', 'naam']);

		self::assertNull((new MdtoSequencePlacement())->successor(root: $root, name: 'activiteit'));
	}//end testAnElementAfterEveryChildIsAppended()

	/**
	 * A child outside the sequence never counts as a successor.
	 *
	 * @return void
	 */
	public function testAChildOutsideTheSequenceIsSkipped(): void {
		$root = self::root(children: ['naam', 'nietInDeReeks', 'activiteit']);

		$successor = (new MdtoSequencePlacement())->successor(root: $root, name: 'taal');

		self::assertSame('activiteit', $successor?->localName);
	}//end testAChildOutsideTheSequenceIsSkipped()

	/**
	 * Whether a child of a name is present looks at element children only.
	 *
	 * @return void
	 */
	public function testHasChildSeesElementsByName(): void {
		$root      = self::root(children: ['identificatie', 'aggregatieniveau']);
		$placement = new MdtoSequencePlacement();

		self::assertTrue($placement->hasChild(root: $root, name: 'aggregatieniveau'));
		self::assertFalse($placement->hasChild(root: $root, name: 'activiteit'));
	}//end testHasChildSeesElementsByName()
}//end class
