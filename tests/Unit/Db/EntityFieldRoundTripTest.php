<?php

declare(strict_types=1);

/**
 * Every entity field hydrated from a database row comes back as its declared type.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Tests\Support\EntityFieldTables;
use DateTime;
use OCP\DB\Types;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * One data set per entity field: the field, the value the database hands back, the value the
 * getter must return, and the column type. Read from the same `<Entity>FieldTypes` tables the
 * entities register, so a new field is covered without touching this test.
 */
class EntityFieldRoundTripTest extends TestCase {

	/**
	 * The database value and the expected PHP value for each column type.
	 *
	 * @var array<string, array{0: mixed, 1: mixed}>
	 */
	private const SAMPLES = [
		Types::STRING   => ['sample text', 'sample text'],
		Types::INTEGER  => ['42', 42],
		Types::BIGINT   => ['42', 42],
		Types::SMALLINT => ['7', 7],
		Types::BOOLEAN  => [1, true],
		Types::FLOAT    => ['1.5', 1.5],
		Types::JSON     => ['{"a":1}', ['a' => 1]],
		Types::TEXT     => ['long text', 'long text'],
	];

	/**
	 * Fields whose getter shapes the stored value on purpose, with what it returns for the sample.
	 *
	 * `ObjectEntity::getObject()` puts the object's uuid first as `id`.
	 *
	 * @var array<string, mixed>
	 */
	private const SHAPED = [
		'ObjectEntity::object' => ['id' => null, 'a' => 1],
	];

	/**
	 * Field name, database value, expected value and type, for every field of every entity.
	 *
	 * @return array<string, array{0: class-string, 1: string, 2: mixed, 3: mixed, 4: string}>
	 */
	public static function fields(): array {
		$sets = [];
		foreach (EntityFieldTables::all() as $name => [$entity, $table]) {
			// A table keeps its map as a TYPES constant or, once moved to a JSON file, behind types().
			$types = method_exists($table, 'types') === true ? $table::types() : $table::TYPES;
			foreach ($types as $field => $type) {
				if ($type === Types::DATETIME || $type === 'datetime') {
					$sets[$name.'::'.$field] = [$entity, $field, '2026-12-24 10:00:00', '2026-12-24 10:00:00', $type];
					continue;
				}

				if (isset(self::SAMPLES[$type]) === false) {
					continue;
				}

				[$db, $expected] = self::SAMPLES[$type];
				if (array_key_exists($name.'::'.$field, self::SHAPED) === true) {
					$expected = self::SHAPED[$name.'::'.$field];
				}

				$sets[$name.'::'.$field] = [$entity, $field, $db, $expected, $type];
			}
		}

		return $sets;
	}//end fields()

	/**
	 * A field hydrated from its database value reads back as its declared type.
	 *
	 * @param class-string $entity   The entity class.
	 * @param string       $field    The field.
	 * @param mixed        $dbValue  The value the database hands back.
	 * @param mixed        $expected The value the getter must return.
	 * @param string       $type     The column type.
	 *
	 * @return void
	 */
	#[DataProvider('fields')]
	public function testHydratedFieldReadsBackTyped(string $entity, string $field, mixed $dbValue, mixed $expected, string $type): void {
		$row      = [strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $field)) => $dbValue];
		$instance = $entity::fromRow($row);
		$value    = $instance->{'get'.ucfirst($field)}();

		if ($expected instanceof DateTime || $type === Types::DATETIME || $type === 'datetime') {
			$this->assertInstanceOf(\DateTimeInterface::class, $value, $entity.'::'.$field);
			$this->assertSame($expected, $value->format('Y-m-d H:i:s'), $entity.'::'.$field);
			return;
		}

		$this->assertSame($expected, $value, $entity.'::'.$field.' ('.$type.')');
	}//end testHydratedFieldReadsBackTyped()
}//end class
