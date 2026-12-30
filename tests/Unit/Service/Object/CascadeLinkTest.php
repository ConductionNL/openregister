<?php

/**
 * Unit tests for CascadeLink: a link without a child, and the copy at() makes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\CascadeLink;
use OCA\OpenRegister\Service\Object\CascadeProperty;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The value object CascadeChildren passes from a cascade property to the child lookup.
 */
#[CoversClass(CascadeLink::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\CascadeProperty::class)]
final class CascadeLinkTest extends TestCase {

	/**
	 * A new link holds the owner and the property, and points at no child yet.
	 *
	 * @return void
	 */
	public function testANewLinkPointsAtNoChild(): void {
		$owner    = new RegisterSchema(register: new Register(), schema: new Schema());
		$property = new CascadeProperty(name: 'lines', definition: ['type' => 'array']);
		$link     = new CascadeLink(owner: $owner, property: $property);

		self::assertSame($owner, $link->owner);
		self::assertSame($property, $link->property);
		self::assertNull($link->childTable);
		self::assertSame('', $link->id);
	}//end testANewLinkPointsAtNoChild()

	/**
	 * at() returns a copy pointing at the child and leaves the original as it was.
	 *
	 * @return void
	 */
	public function testAtReturnsACopyPointingAtTheChild(): void {
		$owner      = new RegisterSchema(register: new Register(), schema: new Schema());
		$childTable = new RegisterSchema(register: new Register(), schema: new Schema());
		$link       = new CascadeLink(owner: $owner, property: new CascadeProperty(name: 'lines', definition: []));

		$child = $link->at(childTable: $childTable, id: 'child-1');

		self::assertNotSame($link, $child);
		self::assertSame($owner, $child->owner);
		self::assertSame($childTable, $child->childTable);
		self::assertSame('child-1', $child->id);
		self::assertNull($link->childTable);
		self::assertSame('', $link->id);
	}//end testAtReturnsACopyPointingAtTheChild()

	/**
	 * A property whose table does not resolve keeps a null child table next to the id.
	 *
	 * @return void
	 */
	public function testAnUnresolvedTableStaysNull(): void {
		$owner = new RegisterSchema(register: new Register(), schema: new Schema());
		$link  = new CascadeLink(owner: $owner, property: new CascadeProperty(name: 'lines', definition: []));

		$child = $link->at(childTable: null, id: 'child-2');

		self::assertNull($child->childTable);
		self::assertSame('child-2', $child->id);
	}//end testAnUnresolvedTableStaysNull()
}//end class
