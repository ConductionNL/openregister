<?php

/**
 * FieldsInPart finds the elements of each named field in its part, one list per field in field order.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File\Sanitizer
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File\Sanitizer;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DOMDocument;
use OCA\OpenRegister\Files\Service\File\Sanitizer\FieldsInPart;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\FieldsInPart::class)]
final class FieldsInPartTest extends TestCase {

	private const NS_DC = 'http://purl.org/dc/elements/1.1/';

	private function part(): DOMDocument {
		$dom = new DOMDocument();
		$dom->loadXML(
			'<cp:coreProperties xmlns:cp="urn:cp" xmlns:dc="' . self::NS_DC . '" xmlns:x="urn:other">'
			. '<dc:creator>Anna</dc:creator><dc:subject>Dossier</dc:subject><dc:creator>Piet</dc:creator>'
			. '<x:creator>Not Dublin Core</x:creator></cp:coreProperties>'
		);

		return $dom;
	}

	public function testKeepsThePartAndItsFields(): void {
		$dom    = $this->part();
		$fields = [[self::NS_DC, 'creator']];
		$part   = new FieldsInPart(dom: $dom, fields: $fields);

		$this->assertSame($dom, $part->dom);
		$this->assertSame($fields, $part->fields);
	}

	public function testListsTheElementsOfEachFieldInFieldOrder(): void {
		$part = new FieldsInPart(
			dom: $this->part(),
			fields: [[self::NS_DC, 'subject'], [self::NS_DC, 'creator'], [self::NS_DC, 'title']]
		);

		$texts = array_map(
			static fn ($nodes): array => array_map(static fn ($node): string => $node->textContent, iterator_to_array($nodes)),
			$part->nodeLists()
		);

		$this->assertSame([['Dossier'], ['Anna', 'Piet'], []], $texts);
	}

	public function testNoFieldsMeansNoLists(): void {
		$this->assertSame([], (new FieldsInPart(dom: $this->part(), fields: []))->nodeLists());
	}
}//end class
