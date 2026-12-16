<?php

/**
 * DmnElements: the element children, the name, the namespace check and the text of a DMN node.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Dmn\Interchange;

use DOMDocument;
use DOMElement;
use OCA\OpenRegister\Service\Dmn\Interchange\DmnElements;
use OCA\OpenRegister\Service\Dmn\Interchange\DmnExport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DmnElements::class)]
final class DmnElementsTest extends TestCase {

	private function element(string $xml): DOMElement {
		$document = new DOMDocument();
		$document->loadXML($xml);
		return $document->documentElement;
	}

	public function testNoParentHasNoChildrenAndOnlyElementsCount(): void {
		$elements = new DmnElements();
		$this->assertSame([], $elements->children(null));

		$children = $elements->children($this->element('<a>text<b/><!-- c --><d/></a>'));
		$this->assertSame(['b', 'd'], array_map(static fn (DOMElement $e): string => $e->localName, $children));
	}

	public function testTheTextChildIsReadTrimmedAndAMissingOneIsEmpty(): void {
		$elements = new DmnElements();

		$this->assertSame('x > 5', $elements->text($this->element('<inputEntry><text>  x &gt; 5 </text></inputEntry>')));
		$this->assertSame('', $elements->text($this->element('<inputEntry><description>no text</description></inputEntry>')));
	}

	public function testAnElementIsNamedByItsIdWhenItHasOne(): void {
		$elements = new DmnElements();

		$this->assertSame('decision#d1', $elements->named($this->element('<decision id="d1"/>')));
		$this->assertSame('decision', $elements->named($this->element('<decision/>')));
		$this->assertTrue($elements->isDmn($this->element('<decision xmlns="'.DmnExport::NS_DMN.'"/>'), ['decision']));
		$this->assertFalse($elements->isDmn($this->element('<decision/>'), ['decision']));
	}
}
