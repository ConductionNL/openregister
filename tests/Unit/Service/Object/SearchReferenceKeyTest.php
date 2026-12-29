<?php

/**
 * Reading and writing one reference key of a search query, top-level or inside a parent.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\SearchReferenceKey;
use PHPUnit\Framework\TestCase;

/**
 * A key is read only when its value looks like a reference, and written or removed in place.
 *
 * @covers \OCA\OpenRegister\Service\Object\SearchReferenceKey
 */
final class SearchReferenceKeyTest extends TestCase {
	/**
	 * The kind is kept as given.
	 *
	 * @return void
	 */
	public function testItKeepsItsKind(): void {
		$key = new SearchReferenceKey(spelling: [null, 'register', false], kind: 'register');

		self::assertSame('register', $key->kind);
	}//end testItKeepsItsKind()

	/**
	 * A single reference may be an integer, a string or an array; anything else reads as nothing.
	 *
	 * @return void
	 */
	public function testASingleReferenceIsReadAsIntStringOrArray(): void {
		$key = new SearchReferenceKey(spelling: [null, 'schema', false], kind: 'schema');

		self::assertSame(7, $key->readFrom(['schema' => 7]));
		self::assertSame('person', $key->readFrom(['schema' => 'person']));
		self::assertSame(['a', 'b'], $key->readFrom(['schema' => ['a', 'b']]));
		self::assertNull($key->readFrom(['schema' => 1.5]));
		self::assertNull($key->readFrom(['schema' => null]));
		self::assertNull($key->readFrom([]));
	}//end testASingleReferenceIsReadAsIntStringOrArray()

	/**
	 * A plural key only reads an array of references.
	 *
	 * @return void
	 */
	public function testAPluralReferenceMustBeAnArray(): void {
		$key = new SearchReferenceKey(spelling: [null, 'schemas', true], kind: 'schema');

		self::assertSame([1, 2], $key->readFrom(['schemas' => [1, 2]]));
		self::assertNull($key->readFrom(['schemas' => 1]));
		self::assertNull($key->readFrom(['schemas' => 'person']));
	}//end testAPluralReferenceMustBeAnArray()

	/**
	 * A key inside a parent is read from the parent, and a parent that is not an array reads as nothing.
	 *
	 * @return void
	 */
	public function testAKeyInsideAParentIsReadFromIt(): void {
		$key = new SearchReferenceKey(spelling: ['@self', 'register', false], kind: 'register');

		self::assertSame(3, $key->readFrom(['@self' => ['register' => 3], 'register' => 9]));
		self::assertNull($key->readFrom(['register' => 9]));
		self::assertNull($key->readFrom(['@self' => 'not an array']));
	}//end testAKeyInsideAParentIsReadFromIt()

	/**
	 * A top-level key is replaced or removed and the rest of the query is left alone.
	 *
	 * @return void
	 */
	public function testATopLevelKeyIsReplacedOrRemoved(): void {
		$key   = new SearchReferenceKey(spelling: [null, 'schema', false], kind: 'schema');
		$query = ['schema' => 'person', '_limit' => 20];

		self::assertSame(['schema' => 4, '_limit' => 20], $key->writeTo($query, 4));
		self::assertSame(['schema' => [4, 5], '_limit' => 20], $key->writeTo($query, [4, 5]));
		self::assertSame(['_limit' => 20], $key->writeTo($query, null));
	}//end testATopLevelKeyIsReplacedOrRemoved()

	/**
	 * A key inside a parent is written into the parent only.
	 *
	 * @return void
	 */
	public function testAKeyInsideAParentIsWrittenIntoTheParent(): void {
		$key   = new SearchReferenceKey(spelling: ['@self', 'register', false], kind: 'register');
		$query = ['@self' => ['register' => 'people', 'owner' => 'anna'], 'register' => 'top'];

		self::assertSame(['@self' => ['register' => 2, 'owner' => 'anna'], 'register' => 'top'], $key->writeTo($query, 2));
		self::assertSame(['@self' => ['owner' => 'anna'], 'register' => 'top'], $key->writeTo($query, null));
	}//end testAKeyInsideAParentIsWrittenIntoTheParent()
}//end class
