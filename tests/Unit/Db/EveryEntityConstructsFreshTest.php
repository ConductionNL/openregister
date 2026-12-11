<?php

/**
 * Every OpenRegister entity, constructed with no arguments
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

use DateTime;
use DateTimeInterface;
use JsonSerializable;
use OCP\AppFramework\Db\Entity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;

/**
 * The construction scenario of 'Test All Db Entities and Mapper Handlers':
 * every concrete class under lib/ that extends Nextcloud's Entity, built with
 * no arguments, has no id, marks no field as changed (so a mapper that inserts
 * it writes only what the caller set), and serialises to JSON with its
 * optional fields empty. Its field types name its own properties, and each
 * typed field reads back what its setter was given. The list is read from
 * lib/, so a new entity is in it without a line here.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
final class EveryEntityConstructsFreshTest extends TestCase {

	/**
	 * Setters with a rule of their own, so the value read back is not the one
	 * written: entity => field => why.
	 *
	 * @var array<string, array<string, string>>
	 */
	private const NORMALISING_SETTERS = [
		'Db/ObjectEntity' => ['object' => 'getObject() carries the uuid as id'],
		'Db/Schema'       => ['configuration' => 'setConfiguration() keeps only the keys it validates'],
	];

	/**
	 * Every concrete entity under lib/, keyed by its class name.
	 *
	 * @return array<string, array{0: class-string<Entity>}>
	 */
	public static function entities(): array {
		$root     = dirname(__DIR__, 3).'/lib';
		$entities = [];
		$files    = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));
		foreach ($files as $file) {
			if ($file->getExtension() !== 'php'
				|| preg_match('/\bextends\s+(\\\\?OCP\\\\AppFramework\\\\Db\\\\)?Entity\b/', (string) file_get_contents($file->getPathname())) !== 1
			) {
				continue;
			}

			$relative = substr($file->getPathname(), strlen($root) + 1, -4);
			$class    = 'OCA\\OpenRegister\\'.str_replace('/', '\\', $relative);
			if (is_subclass_of($class, Entity::class) === false || (new ReflectionClass($class))->isAbstract() === true) {
				continue;
			}

			$entities[$relative] = [$class];
		}

		ksort($entities);
		return $entities;
	}//end entities()

	/**
	 * The scan finds the entities at all, so an emptied scan cannot pass.
	 *
	 * @return void
	 */
	public function testTheEntitiesAreFound(): void {
		$entities = self::entities();

		$this->assertGreaterThanOrEqual(expected: 100, actual: count($entities));
		$this->assertArrayHasKey(key: 'Db/Schema', array: $entities);
		$this->assertArrayHasKey(key: 'Notifications/Db/TimelineEntry', array: $entities);
	}//end testTheEntitiesAreFound()

	/**
	 * A fresh entity has no id and has marked nothing as changed.
	 *
	 * @param class-string<Entity> $class The entity.
	 *
	 * @return void
	 */
	#[DataProvider('entities')]
	public function testAFreshEntityHasNoIdAndNoChangedFields(string $class): void {
		$entity = new $class();

		$this->assertNull(actual: $entity->getId());
		$this->assertSame(expected: [], actual: $entity->getUpdatedFields(), message: $class.' marks fields as changed in its constructor');
	}//end testAFreshEntityHasNoIdAndNoChangedFields()

	/**
	 * A fresh entity serialises to JSON, with no date or empty value the encoder refuses.
	 *
	 * @param class-string<Entity> $class The entity.
	 *
	 * @return void
	 */
	#[DataProvider('entities')]
	public function testAFreshEntitySerialisesToJson(string $class): void {
		$entity = new $class();
		if (($entity instanceof JsonSerializable) === false) {
			$this->assertNotInstanceOf(expected: JsonSerializable::class, actual: $entity);
			return;
		}

		$serialised = $entity->jsonSerialize();

		$this->assertIsArray(actual: $serialised);
		$this->assertNotFalse(condition: json_encode(value: $serialised), message: $class.': '.json_last_error_msg());
		array_walk_recursive(
			$serialised,
			function (mixed $value, int|string $key) use ($class): void {
				$this->assertNotInstanceOf(expected: DateTimeInterface::class, actual: $value, message: $class.'.'.$key.' leaves a DateTime unformatted');
			}
		);
	}//end testAFreshEntitySerialisesToJson()

	/**
	 * Every registered field type names a property the entity declares, so
	 * Nextcloud casts and binds the field by it (a column name registers a type
	 * nothing reads).
	 *
	 * @param class-string<Entity> $class The entity.
	 *
	 * @return void
	 */
	#[DataProvider('entities')]
	public function testEveryFieldTypeNamesADeclaredProperty(string $class): void {
		foreach (array_keys((new $class())->getFieldTypes()) as $field) {
			$this->assertTrue(
				condition: property_exists(object_or_class: $class, property: $field),
				message: $class.' types `'.$field.'`, which is no property'
			);
		}
	}//end testEveryFieldTypeNamesADeclaredProperty()

	/**
	 * Every typed field reads back through its getter what its setter was given.
	 *
	 * @param class-string<Entity> $class The entity.
	 *
	 * @return void
	 */
	#[DataProvider('entities')]
	public function testEveryFieldRoundTripsThroughItsSetter(string $class): void {
		$entity     = array_search(needle: [$class], haystack: self::entities(), strict: true);
		$normalised = (self::NORMALISING_SETTERS[$entity] ?? []);
		$samples    = self::samples();

		foreach ((new $class())->getFieldTypes() as $field => $type) {
			if (array_key_exists(key: $type, array: $samples) === false || array_key_exists(key: $field, array: $normalised) === true) {
				continue;
			}

			$fresh = new $class();
			$fresh->{'set'.ucfirst($field)}($samples[$type]);

			$this->assertEquals(expected: $samples[$type], actual: $fresh->{'get'.ucfirst($field)}(), message: $class.'::'.$field.' ('.$type.')');
		}
	}//end testEveryFieldRoundTripsThroughItsSetter()

	/**
	 * An entity with every typed field set still serialises to JSON, its dates formatted.
	 *
	 * @param class-string<Entity> $class The entity.
	 *
	 * @return void
	 */
	#[DataProvider('entities')]
	public function testAFullyPopulatedEntitySerialisesToJson(string $class): void {
		$entity = new $class();
		if (($entity instanceof JsonSerializable) === false) {
			$this->assertNotInstanceOf(expected: JsonSerializable::class, actual: $entity);
			return;
		}

		$samples = self::samples();
		foreach ($entity->getFieldTypes() as $field => $type) {
			if (array_key_exists(key: $type, array: $samples) === true) {
				$entity->{'set'.ucfirst($field)}($samples[$type]);
			}
		}

		$serialised = $entity->jsonSerialize();

		$this->assertNotFalse(condition: json_encode(value: $serialised), message: $class.': '.json_last_error_msg());
		array_walk_recursive(
			$serialised,
			function (mixed $value, int|string $key) use ($class): void {
				$this->assertNotInstanceOf(expected: DateTimeInterface::class, actual: $value, message: $class.'.'.$key.' leaves a DateTime unformatted');
			}
		);
	}//end testAFullyPopulatedEntitySerialisesToJson()

	/**
	 * A database row of text (as MySQL answers) hydrates every typed field as its type.
	 *
	 * @param class-string<Entity> $class The entity.
	 *
	 * @return void
	 */
	#[DataProvider('entities')]
	public function testARowOfTextHydratesEveryFieldAsItsType(string $class): void {
		$columns = [
			'string'   => 'value-1',
			'integer'  => '7',
			'boolean'  => '1',
			'float'    => '1.5',
			'json'     => '{"key":1}',
			'datetime' => '2026-01-02 03:04:05',
		];
		$checks  = [
			'string'   => 'is_string',
			'integer'  => 'is_int',
			'boolean'  => 'is_bool',
			'float'    => 'is_float',
			'json'     => 'is_array',
			'datetime' => static fn (mixed $value): bool => $value instanceof DateTimeInterface,
		];
		$types   = array_filter(
			(new $class())->getFieldTypes(),
			static fn (string $type): bool => array_key_exists(key: $type, array: $columns)
		);
		$row     = [];
		foreach ($types as $field => $type) {
			$row[(new $class())->propertyToColumn($field)] = $columns[$type];
		}

		$entity = $class::fromRow($row);

		foreach ($types as $field => $type) {
			$value = $entity->{'get'.ucfirst($field)}();
			$this->assertTrue(
				condition: $checks[$type]($value),
				message: $class.'::'.$field.' ('.$type.') hydrates as '.get_debug_type($value)
			);
		}
	}//end testARowOfTextHydratesEveryFieldAsItsType()

	/**
	 * One value per field type the setters cast.
	 *
	 * @return array<string, mixed>
	 */
	private static function samples(): array {
		return [
			'string'   => 'value-1',
			'integer'  => 7,
			'boolean'  => true,
			'float'    => 1.5,
			'json'     => ['key' => 1],
			'datetime' => new DateTime('2026-01-02T03:04:05+00:00'),
		];
	}//end samples()
}//end class
