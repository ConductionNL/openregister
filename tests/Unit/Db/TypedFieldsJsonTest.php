<?php

/**
 * Characterisation of the JSON shape helper of the typed-field entities.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec exclude characterisation of an existing serialisation helper; no requirement owns it
 */
declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTimeImmutable;
use OCA\OpenRegister\Db\TypedFieldsJson;
use PHPUnit\Framework\TestCase;

/**
 * Picks, renames and extends the serialised fields of an entity.
 */
final class TypedFieldsJsonTest extends TestCase {

	/**
	 * Serialising takes the declared fields in their order, a date as ISO 8601 and a missing one as null.
	 *
	 * @return void
	 */
	public function testSerialiseTakesTheDeclaredFieldsInOrder(): void {
		$json = (new TypedFieldsJson())->serialise(
			fieldTypes: ['id' => 'integer', 'created' => 'datetime', 'title' => 'string'],
			values: ['title' => 'A', 'id' => 7, 'created' => new DateTimeImmutable('2026-12-28T09:00:00+00:00'), 'secret' => 'x']
		);

		$this->assertSame(expected: ['id' => 7, 'created' => '2026-12-28T09:00:00+00:00', 'title' => 'A'], actual: $json);
	}//end testSerialiseTakesTheDeclaredFieldsInOrder()

	/**
	 * Pick keeps the names asked for, null for a missing one.
	 *
	 * @return void
	 */
	public function testPickKeepsTheNamesAskedFor(): void {
		$json = (new TypedFieldsJson())->pick(values: ['a' => 1, 'b' => 2], names: ['b', 'c']);

		$this->assertSame(expected: ['b' => 2, 'c' => null], actual: $json);
	}//end testPickKeepsTheNamesAskedFor()

	/**
	 * Renamed changes the named keys in place and keeps the rest.
	 *
	 * @return void
	 */
	public function testRenamedChangesOnlyTheNamedKeysInPlace(): void {
		$json = (new TypedFieldsJson())->renamed(json: ['id' => 1, 'regsiter' => 2, 'title' => 'A'], names: ['regsiter' => 'register']);

		$this->assertSame(expected: ['id' => 1, 'register' => 2, 'title' => 'A'], actual: $json);
	}//end testRenamedChangesOnlyTheNamedKeysInPlace()

	/**
	 * Inserted puts entries right after their key and never overwrites an existing one.
	 *
	 * @return void
	 */
	public function testInsertedPutsEntriesAfterTheirKeyWithoutOverwriting(): void {
		$json = (new TypedFieldsJson())->inserted(
			json: ['id' => 1, 'title' => 'A', 'slug' => 'a'],
			entriesAfter: ['id' => ['uuid' => 'u-1'], 'title' => ['slug' => 'other', 'summary' => 's']]
		);

		$this->assertSame(expected: ['id' => 1, 'uuid' => 'u-1', 'title' => 'A', 'slug' => 'a', 'summary' => 's'], actual: $json);
		$this->assertSame(expected: ['id', 'uuid', 'title', 'slug', 'summary'], actual: array_keys($json));
	}//end testInsertedPutsEntriesAfterTheirKeyWithoutOverwriting()
}//end class
