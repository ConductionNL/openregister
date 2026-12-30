<?php

/**
 * A dotted match key: what counts as one, what it reads, which conditions it supports.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\NestedMatchPath;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins NestedMatchPath (openregister#1472).
 */
#[CoversClass(\OCA\OpenRegister\Service\Rbac\NestedMatchPath::class)]
class NestedMatchPathTest extends TestCase {

	/**
	 * Only a dotted body key is nested; metadata and variables are not.
	 *
	 * @return void
	 */
	public function testIsNested(): void {
		$this->assertTrue(NestedMatchPath::isNested('permissions.viewers'));
		$this->assertTrue(NestedMatchPath::isNested('a..b'));
		$this->assertFalse(NestedMatchPath::isNested('viewers'));
		$this->assertFalse(NestedMatchPath::isNested('@self.owner'));
		$this->assertFalse(NestedMatchPath::isNested('_tmlo.status'));
		$this->assertFalse(NestedMatchPath::isNested('$user.groups'));
	}//end testIsNested()

	/**
	 * A well-formed path splits into its property and the keys inside it.
	 *
	 * @return void
	 */
	public function testParse(): void {
		$path = NestedMatchPath::parse('permissions.team-a.viewers_2');
		$this->assertNotNull($path);
		$this->assertSame('permissions', $path->root);
		$this->assertSame(['team-a', 'viewers_2'], $path->segments);
	}//end testParse()

	/**
	 * A segment that could break out of a JSON path literal, an empty segment or a too deep path is malformed.
	 *
	 * @return void
	 */
	public function testMalformedPathsParseToNull(): void {
		foreach (['a..b', 'a.', 'a.b\'c', 'a.b,c', 'a.{b}', 'a.b"c', 'a.-b', 'a. b', 'a.b.c.d.e.f.g.h.i', 'viewers'] as $key) {
			$this->assertNull(NestedMatchPath::parse($key), $key);
		}

		$this->assertNotNull(NestedMatchPath::parse('a.b.c.d.e.f.g.h'));
	}//end testMalformedPathsParseToNull()

	/**
	 * Strings, null and the six supported operators with their operand shapes are supported, nothing else.
	 *
	 * @return void
	 */
	public function testSupports(): void {
		$this->assertTrue(NestedMatchPath::supports('$userId'));
		$this->assertTrue(NestedMatchPath::supports(null));
		$this->assertTrue(NestedMatchPath::supports(['$contains' => '$user.groups']));
		$this->assertTrue(NestedMatchPath::supports(['$eq' => 'x', '$ne' => 'y']));
		$this->assertTrue(NestedMatchPath::supports(['$in' => ['a', 'b'], '$nin' => []]));
		$this->assertTrue(NestedMatchPath::supports(['$exists' => false]));

		$this->assertFalse(NestedMatchPath::supports(5));
		$this->assertFalse(NestedMatchPath::supports(true));
		$this->assertFalse(NestedMatchPath::supports([]));
		$this->assertFalse(NestedMatchPath::supports(['a', 'b']));
		$this->assertFalse(NestedMatchPath::supports(['$gt' => 'a']));
		$this->assertFalse(NestedMatchPath::supports(['$contains' => '$user.groups', '$lte' => 'x']));
		$this->assertFalse(NestedMatchPath::supports(['$eq' => 5]));
		$this->assertFalse(NestedMatchPath::supports(['$contains' => ['a']]));
		$this->assertFalse(NestedMatchPath::supports(['$in' => ['a', 1]]));
		$this->assertFalse(NestedMatchPath::supports(['$in' => ['x' => 'a']]));
		$this->assertFalse(NestedMatchPath::supports(['$exists' => 'yes']));
	}//end testSupports()

	/**
	 * Only a plain object property is stored as JSON a path can reach into.
	 *
	 * @return void
	 */
	public function testIsJsonObject(): void {
		$this->assertTrue(NestedMatchPath::isJsonObject(['type' => 'object', 'properties' => []]));
		$this->assertFalse(NestedMatchPath::isJsonObject(['type' => 'object', '$ref' => 'person']));
		$this->assertFalse(NestedMatchPath::isJsonObject(['type' => 'array']));
		$this->assertFalse(NestedMatchPath::isJsonObject(['type' => 'string']));
		$this->assertFalse(NestedMatchPath::isJsonObject(null));
		$this->assertFalse(NestedMatchPath::isJsonObject('object'));
	}//end testIsJsonObject()

	/**
	 * The path is walked into the data; any missing step reads as null.
	 *
	 * @return void
	 */
	public function testValueIn(): void {
		$path = NestedMatchPath::parse('permissions.viewers');
		$this->assertSame(['g1'], $path->valueIn(['permissions' => ['viewers' => ['g1']]]));
		$this->assertNull($path->valueIn(['permissions' => ['owners' => ['g1']]]));
		$this->assertNull($path->valueIn(['permissions' => 'viewers']));
		$this->assertNull($path->valueIn(['permissions.viewers' => ['g1']]));
		$this->assertNull($path->valueIn([]));
	}//end testValueIn()

	/**
	 * A JSON object at the path never satisfies `$contains`, as on the list query.
	 *
	 * @return void
	 */
	public function testContainableHidesAnObjectFromContains(): void {
		$this->assertNull(NestedMatchPath::containable(value: ['x' => 'alice'], condition: ['$contains' => 'alice']));
		$this->assertSame(['alice'], NestedMatchPath::containable(value: ['alice'], condition: ['$contains' => 'alice']));
		$this->assertSame(['x' => 'alice'], NestedMatchPath::containable(value: ['x' => 'alice'], condition: ['$exists' => true]));
		$this->assertSame('alice', NestedMatchPath::containable(value: 'alice', condition: ['$contains' => 'alice']));
	}//end testContainableHidesAnObjectFromContains()
}//end class
