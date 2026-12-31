<?php

/**
 * Tests for the local JSON-pointer lookup of schema import.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Ref
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Ref;

use OCA\OpenRegister\Service\SchemaImport\Ref\RefPointer;
use PHPUnit\Framework\TestCase;

/**
 * RefPointer finds a definition under each of the three local prefixes, and nothing else.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 */
final class RefPointerTest extends TestCase {

	/**
	 * A document with a definition under each prefix, and one that is not a map.
	 *
	 * @return array<string, mixed>
	 */
	private static function document(): array {
		return [
			'$defs' => ['Person' => ['type' => 'object'], 'Name' => 'not a map'],
			'definitions' => ['Address' => ['type' => 'string']],
			'components' => ['schemas' => ['Zaak Type' => ['title' => 'Zaaktype']]],
		];
	}//end document()

	/**
	 * Each of the three local prefixes walks to its own place in the document.
	 *
	 * @return void
	 */
	public function testEachPrefixFindsItsDefinition(): void {
		$pointer = new RefPointer();

		self::assertSame(expected: ['type' => 'object'], actual: $pointer->find(document: self::document(), ref: '#/$defs/Person'));
		self::assertSame(expected: ['type' => 'string'], actual: $pointer->find(document: self::document(), ref: '#/definitions/Address'));
		self::assertSame(
			expected: ['title' => 'Zaaktype'],
			actual: $pointer->find(document: self::document(), ref: '#/components/schemas/Zaak%20Type')
		);
	}//end testEachPrefixFindsItsDefinition()

	/**
	 * A missing name, a value that is not a map, a missing section and a foreign reference give null.
	 *
	 * @return void
	 */
	public function testAnythingElseIsNull(): void {
		$pointer = new RefPointer();

		self::assertNull(actual: $pointer->find(document: self::document(), ref: '#/$defs/Missing'));
		self::assertNull(actual: $pointer->find(document: self::document(), ref: '#/$defs/Name'));
		self::assertNull(actual: $pointer->find(document: [], ref: '#/components/schemas/Person'));
		self::assertNull(actual: $pointer->find(document: self::document(), ref: 'https://example.com/person.json'));
		self::assertNull(actual: $pointer->find(document: self::document(), ref: '#/properties/Person'));
	}//end testAnythingElseIsNull()
}//end class
