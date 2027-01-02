<?php

/**
 * Unit tests for the bulk relation scanner.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object\SaveObjects
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObjects;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\SaveObjects\BulkRelationRun;
use OCA\OpenRegister\Service\Object\SaveObjects\BulkRelationScanner;
use PHPUnit\Framework\TestCase;

/**
 * BulkRelationScannerTest.
 */
class BulkRelationScannerTest extends TestCase {

	/**
	 * A UUID.
	 *
	 * @var string
	 */
	private const UUID = '123e4567-e89b-42d3-a456-426614174000';


	/**
	 * Build a schema with properties.
	 *
	 * @param array<string, mixed> $properties The properties.
	 *
	 * @return Schema The schema.
	 */
	private function schema(array $properties): Schema {
		$schema = new Schema();
		$schema->setProperties($properties);

		return $schema;
	}//end schema()


	/**
	 * A string that looks like a UUID or URL is a relation, keyed by its path.
	 *
	 * @return void
	 */
	public function testReferenceLookingStringsAreRelations(): void {
		$relations = (new BulkRelationScanner())->scan(
			data: ['owner' => self::UUID, 'site' => 'https://example.org/x', 'title' => 'Hello'],
			run: new BulkRelationRun()
		);

		self::assertSame(['owner' => self::UUID, 'site' => 'https://example.org/x'], $relations);
	}//end testReferenceLookingStringsAreRelations()


	/**
	 * Empty, blank and non-string scalar values are never relations.
	 *
	 * @return void
	 */
	public function testEmptyAndScalarValuesAreNotRelations(): void {
		$relations = (new BulkRelationScanner())->scan(
			data: ['a' => '', 'b' => '   ', 'c' => 12, 'd' => null, 'e' => true],
			run: new BulkRelationRun()
		);

		self::assertSame([], $relations);
	}//end testEmptyAndScalarValuesAreNotRelations()


	/**
	 * A property the schema declares as an object reference is a relation whatever its value looks like.
	 *
	 * @return void
	 */
	public function testSchemaDeclaredReferenceIsARelation(): void {
		$schema = $this->schema(['parent' => ['type' => 'object']]);

		$relations = (new BulkRelationScanner())->scan(data: ['parent' => 'some-slug'], run: new BulkRelationRun(schema: $schema));

		self::assertSame(['parent' => 'some-slug'], $relations);
	}//end testSchemaDeclaredReferenceIsARelation()


	/**
	 * Array items are keyed by their index, and only reference-looking items count.
	 *
	 * @return void
	 */
	public function testArrayItemsAreKeyedByIndex(): void {
		$relations = (new BulkRelationScanner())->scan(
			data: ['tags' => ['plain', self::UUID, '']],
			run: new BulkRelationRun()
		);

		self::assertSame(['tags.1' => self::UUID], $relations);
	}//end testArrayItemsAreKeyedByIndex()


	/**
	 * Items of an array of objects are all relations.
	 *
	 * @return void
	 */
	public function testItemsOfAnObjectArrayAreAllRelations(): void {
		$schema = $this->schema(['members' => ['type' => 'array', 'items' => ['type' => 'object']]]);

		$relations = (new BulkRelationScanner())->scan(data: ['members' => ['alice', 'bob']], run: new BulkRelationRun(schema: $schema));

		self::assertSame(['members.0' => 'alice', 'members.1' => 'bob'], $relations);
	}//end testItemsOfAnObjectArrayAreAllRelations()


	/**
	 * Nested objects are scanned under the path of their parent.
	 *
	 * @return void
	 */
	public function testNestedObjectsAreScannedUnderTheirPath(): void {
		$relations = (new BulkRelationScanner())->scan(
			data: ['contacts' => [['person' => self::UUID, 'note' => 'hi']]],
			run: new BulkRelationRun()
		);

		self::assertSame(['contacts.0.person' => self::UUID], $relations);
	}//end testNestedObjectsAreScannedUnderTheirPath()


	/**
	 * Numeric top-level keys are skipped.
	 *
	 * @return void
	 */
	public function testNonStringKeysAreSkipped(): void {
		$relations = (new BulkRelationScanner())->scan(data: [0 => self::UUID], run: new BulkRelationRun());

		self::assertSame([], $relations);
	}//end testNonStringKeysAreSkipped()
}//end class
