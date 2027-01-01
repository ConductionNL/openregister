<?php

/**
 * Direct test of which nested values a cascading save treats as objects, and how it links them back.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

use OCA\OpenRegister\Service\Object\SaveObject\CascadeItem;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins CascadeItem's candidate, identifier, back-reference and register rules.
 */
class CascadeItemCandidateTest extends TestCase {

	/**
	 * Strings and whether they name an object.
	 *
	 * @return array<string, array{string, bool}>
	 */
	public static function identifiers(): array {
		return [
			'uuid' => ['3f2504e0-4f89-11d3-9a0c-0305e82c3301', true],
			'uuid upper case' => ['3F2504E0-4F89-11D3-9A0C-0305E82C3301', true],
			'32 hex' => ['3f2504e04f8911d39a0c0305e82c3301', true],
			'prefixed uuid' => ['zaak-3f2504e0-4f89-11d3-9a0c-0305e82c3301', true],
			'prefixed 32 hex' => ['zaak-3f2504e04f8911d39a0c0305e82c3301', true],
			'numeric id' => ['42', true],
			'uuid with a trailing newline' => ["3f2504e0-4f89-11d3-9a0c-0305e82c3301\n", false],
			'number with a trailing newline' => ["42\n", false],
			'31 hex' => ['3f2504e04f8911d39a0c0305e82c330', false],
			'prefix with a digit' => ['zaak1-3f2504e0-4f89-11d3-9a0c-0305e82c3301', false],
			'negative number' => ['-42', false],
			'decimal' => ['4.2', false],
			'a word' => ['open', false],
			'empty' => ['', false],
			'uuid inside text' => ['see 3f2504e0-4f89-11d3-9a0c-0305e82c3301', false],
		];
	}//end identifiers()

	/**
	 * Uuids (dashed, plain, prefixed) and whole numbers name an object.
	 *
	 * @param string $value    The value.
	 * @param bool   $isObject Whether it names an object.
	 *
	 * @return void
	 */
	#[DataProvider('identifiers')]
	public function testIsObjectIdentifier(string $value, bool $isObject): void {
		$this->assertSame($isObject, CascadeItem::isObjectIdentifier(value: $value));
		$this->assertSame($isObject, CascadeItem::isCandidate(object: $value));
	}//end testIsObjectIdentifier()

	/**
	 * Non-string values and whether they are cascade candidates.
	 *
	 * @return array<string, array{mixed, bool}>
	 */
	public static function candidates(): array {
		return [
			'object' => [['title' => 'a'], true],
			'object with an id' => [['id' => 'x', 'title' => 'a'], true],
			'object with an empty id and data' => [['id' => '', 'title' => 'a'], true],
			'only a filled id' => [['id' => 'x'], true],
			'only an empty id' => [['id' => ''], false],
			'only id 0' => [['id' => 0], false],
			'only a null id' => [['id' => null], true],
			'empty array' => [[], false],
			'null' => [null, false],
			'integer' => [42, false],
			'bool' => [true, false],
		];
	}//end candidates()

	/**
	 * Non-empty arrays are candidates, except a placeholder holding only an empty id.
	 *
	 * @param mixed $object    The nested value.
	 * @param bool  $candidate Whether it cascades.
	 *
	 * @return void
	 */
	#[DataProvider('candidates')]
	public function testIsCandidate(mixed $object, bool $candidate): void {
		$this->assertSame($candidate, CascadeItem::isCandidate(object: $object));
	}//end testIsCandidate()

	/**
	 * The parent is added once to a list, and replaces anything that is not a list.
	 *
	 * @return void
	 */
	public function testWithParentReference(): void {
		$this->assertSame('p1', CascadeItem::withParentReference(current: null, parentId: 'p1'));
		$this->assertSame('p1', CascadeItem::withParentReference(current: 'p0', parentId: 'p1'));
		$this->assertSame(['p0', 'p1'], CascadeItem::withParentReference(current: ['p0'], parentId: 'p1'));
		$this->assertSame(['p1'], CascadeItem::withParentReference(current: ['p1'], parentId: 'p1'));
		$this->assertSame(['p1'], CascadeItem::withParentReference(current: [], parentId: 'p1'));
	}//end testWithParentReference()

	/**
	 * The definition's register wins over the parent's; an object register gives its id.
	 *
	 * @return void
	 */
	public function testRegister(): void {
		$this->assertSame(7, CascadeItem::register(definition: ['register' => 7], parentRegister: 3));
		$this->assertSame(3, CascadeItem::register(definition: [], parentRegister: 3));
		$this->assertSame(9, CascadeItem::register(definition: ['register' => ['id' => 9, 'slug' => 'zaken']], parentRegister: 3));
		$this->assertSame(9, CascadeItem::register(definition: [], parentRegister: ['id' => 9]));
		$this->assertSame(['slug' => 'zaken'], CascadeItem::register(definition: ['register' => ['slug' => 'zaken']], parentRegister: 3));
		$this->assertNull(CascadeItem::register(definition: [], parentRegister: null));
	}//end testRegister()
}//end class
