<?php

/**
 * Every entity's field-type table against the entity it types
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionProperty;
use ReflectionUnionType;

/**
 * A `lib/Db/<Entity>/<Entity>FieldTypes` table is what the entity's
 * constructor registers with `addType()`, so the mapper hydrates each column
 * by it. Each row must name a property the entity declares, use a type
 * Nextcloud's Entity can cast, reach the entity as registered, and agree with
 * the property's own PHP type; a row that does not is a column that silently
 * hydrates as the wrong type.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
final class EntityFieldTypesTest extends TestCase {

	/**
	 * The column types a field table may use: the ones Nextcloud's Entity
	 * setter casts to.
	 */
	private const CASTABLE = [Types::STRING, Types::INTEGER, Types::BOOLEAN, Types::FLOAT, Types::JSON, Types::DATETIME];

	/**
	 * Entities that also carry protected read-only or computed fields that
	 * are no column (search relevance, unread counts, child counts), so the
	 * reverse check below does not apply to them.
	 */
	private const WITH_TRANSIENT_FIELDS = ['ObjectEntity', 'Organisation'];

	/**
	 * The PHP property types each column type may hydrate into.
	 */
	private const PHP_TYPES = [
		Types::STRING   => ['string'],
		Types::INTEGER  => ['int'],
		Types::BOOLEAN  => ['bool'],
		Types::FLOAT    => ['float'],
		Types::JSON     => ['array', 'mixed'],
		Types::DATETIME => ['DateTime', 'DateTimeInterface'],
	];

	/**
	 * Every field table under lib/Db, with the entity it types.
	 *
	 * @return array<string, array{0: class-string, 1: class-string}>
	 */
	public static function fieldTables(): array {
		$tables = [];
		foreach (glob(__DIR__.'/../../../lib/Db/*/*FieldTypes.php') as $file) {
			$entity = basename(dirname($file));
			$table  = basename($file, '.php');

			$tables[$entity] = [
				'OCA\\OpenRegister\\Db\\'.$entity,
				'OCA\\OpenRegister\\Db\\'.$entity.'\\'.$table,
			];
		}

		return $tables;
	}//end fieldTables()

	/**
	 * The tables are found at all, so an emptied glob cannot pass the suite.
	 *
	 * @return void
	 */
	public function testTheFieldTablesAreFound(): void {
		$this->assertGreaterThanOrEqual(39, count(self::fieldTables()));
	}//end testTheFieldTablesAreFound()

	/**
	 * Each row names a non-static property of the entity and a castable type.
	 *
	 * @param class-string $entity The entity.
	 * @param class-string $table  Its field table.
	 *
	 * @return void
	 */
	#[DataProvider('fieldTables')]
	public function testEachRowNamesADeclaredPropertyAndACastableType(string $entity, string $table): void {
		$reflection = new ReflectionClass($entity);

		$this->assertTrue($reflection->isSubclassOf(Entity::class), $entity.' is an entity');
		$this->assertNotSame([], $table::TYPES);
		foreach ($table::TYPES as $field => $type) {
			$this->assertTrue($reflection->hasProperty($field), $entity.' declares '.$field);
			$this->assertFalse($reflection->getProperty($field)->isStatic(), $field.' is per row');
			$this->assertContains($type, self::CASTABLE, $entity.'::'.$field.' has a castable type');
		}
	}//end testEachRowNamesADeclaredPropertyAndACastableType()

	/**
	 * A fresh entity has every row registered with the table's type.
	 *
	 * @param class-string $entity The entity.
	 * @param class-string $table  Its field table.
	 *
	 * @return void
	 */
	#[DataProvider('fieldTables')]
	public function testAFreshEntityRegistersEveryRow(string $entity, string $table): void {
		$registered = (new $entity())->getFieldTypes();

		foreach ($table::TYPES as $field => $type) {
			$this->assertArrayHasKey($field, $registered, $entity.' registers '.$field);
			$this->assertSame($type, $registered[$field], $entity.'::'.$field.' is registered as '.$type);
		}
	}//end testAFreshEntityRegistersEveryRow()

	/**
	 * A typed property agrees with its column type, so hydration never
	 * hands it a value its declaration refuses.
	 *
	 * @param class-string $entity The entity.
	 * @param class-string $table  Its field table.
	 *
	 * @return void
	 */
	#[DataProvider('fieldTables')]
	public function testATypedPropertyAgreesWithItsColumnType(string $entity, string $table): void {
		$reflection = new ReflectionClass($entity);

		foreach ($table::TYPES as $field => $type) {
			$declared = $reflection->getProperty($field)->getType();
			if ($declared === null) {
				continue;
			}

			$names = [];
			$parts = [$declared];
			if ($declared instanceof ReflectionUnionType) {
				$parts = $declared->getTypes();
			}

			foreach ($parts as $part) {
				if ($part instanceof ReflectionNamedType && $part->getName() !== 'null') {
					$names[] = $part->getName();
				}
			}

			$this->assertNotSame(
				[],
				array_intersect($names, self::PHP_TYPES[$type]),
				$entity.'::$'.$field.' is '.implode('|', $names).' but its column is '.$type
			);
		}
	}//end testATypedPropertyAgreesWithItsColumnType()
	/**
	 * The reverse: every protected property the entity itself declares has a
	 * row, so a column added to the entity but not to its table cannot
	 * hydrate untyped (an integer read back as a string).
	 *
	 * @param class-string $entity The entity.
	 * @param class-string $table  Its field table.
	 *
	 * @return void
	 */
	#[DataProvider('fieldTables')]
	public function testEveryOwnProtectedPropertyHasARow(string $entity, string $table): void {
		$reflection = new ReflectionClass($entity);
		if (in_array($reflection->getShortName(), self::WITH_TRANSIENT_FIELDS, true) === true) {
			$this->markTestSkipped($entity.' carries computed fields that are no column');
		}

		$missing = [];
		foreach ($reflection->getProperties(ReflectionProperty::IS_PROTECTED) as $property) {
			if ($property->getDeclaringClass()->getName() === $entity
				&& $property->isStatic() === false
				&& array_key_exists($property->getName(), $table::TYPES) === false
			) {
				$missing[] = $property->getName();
			}
		}

		$this->assertSame([], $missing, $entity.' properties without a row in '.$table);
	}//end testEveryOwnProtectedPropertyHasARow()
}//end class
