<?php

/**
 * DestructionScopeReader: the destruction scope a schema declares.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Deletion
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Deletion;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Deletion\DestructionScope;
use OCA\OpenRegister\Service\Deletion\DestructionScopeReader;
use PHPUnit\Framework\TestCase;

/**
 * Splits a schema's declared scope into known members and the rest.
 */
class DestructionScopeReaderTest extends TestCase {

	/**
	 * A schema whose archive holds the given value under the scope key.
	 *
	 * @param mixed $declared The declared scope.
	 *
	 * @return Schema
	 */
	private static function schema(mixed $declared): Schema {
		$schema = new Schema();
		$schema->setArchive([DestructionScope::SCHEMA_KEY => $declared]);
		return $schema;
	}//end schema()

	/**
	 * No schema, no archive key, or a non-list value all give an empty scope.
	 *
	 * @return void
	 */
	public function testNothingDeclaredGivesAnEmptyScope(): void {
		$reader = new DestructionScopeReader();
		$empty = ['scope' => [], 'unknown' => []];

		$this->assertSame($empty, $reader->declaredOn(schema: null));
		$this->assertSame($empty, $reader->declaredOn(schema: new Schema()));
		$this->assertSame($empty, $reader->declaredOn(schema: self::schema(declared: 'notes')));
	}//end testNothingDeclaredGivesAnEmptyScope()

	/**
	 * Known members are kept in declared order; unknown names are reported apart.
	 *
	 * @return void
	 */
	public function testKnownMembersAreKeptAndUnknownOnesReported(): void {
		$reader = new DestructionScopeReader();

		$result = $reader->declaredOn(schema: self::schema(declared: [DestructionScope::NOTES, 'thumbnails', DestructionScope::FILES]));

		$this->assertSame([DestructionScope::NOTES, DestructionScope::FILES], $result['scope']);
		$this->assertSame(['thumbnails'], $result['unknown']);
	}//end testKnownMembersAreKeptAndUnknownOnesReported()

	/**
	 * Names are trimmed, duplicates collapse, and non-strings are skipped.
	 *
	 * @return void
	 */
	public function testNamesAreTrimmedDeduplicatedAndNonStringsSkipped(): void {
		$reader = new DestructionScopeReader();

		$result = $reader->declaredOn(schema: self::schema(declared: [' notes ', 'notes', 42, null, ['files'], 'tasks', 'bogus', 'bogus']));

		$this->assertSame([DestructionScope::NOTES, DestructionScope::TASKS], $result['scope']);
		$this->assertSame(['bogus'], $result['unknown']);
	}//end testNamesAreTrimmedDeduplicatedAndNonStringsSkipped()
}//end class
