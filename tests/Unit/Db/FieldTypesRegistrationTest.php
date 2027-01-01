<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCP\AppFramework\Db\Entity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Every `<Entity>FieldTypes::types()` map must be what its entity registers with
 * `addType()`, and name only fields the entity actually declares. A map entry
 * with no property, or an entity registering a type other than its map says,
 * hydrates a column wrongly and no other test sees it.
 */
class FieldTypesRegistrationTest extends TestCase {

	/**
	 * @return array<string, array{0: class-string, 1: class-string}>
	 */
	public static function fieldTypesProvider(): array {
		$cases = [];
		$root = dirname(__DIR__, 3) . '/lib';
		foreach (glob($root . '/{Db,Files/Db}/*/*FieldTypes.php', GLOB_BRACE) as $file) {
			$typesShort = basename($file, '.php');
			$dir        = dirname($file);
			$ns         = 'OCA\\OpenRegister\\' . str_replace('/', '\\', substr($dir, strlen($root) + 1, -strlen(basename($dir)) - 1));
			$entity     = $ns . '\\' . substr($typesShort, 0, -strlen('FieldTypes'));
			$types      = $ns . '\\' . basename($dir) . '\\' . $typesShort;
			$cases[substr($typesShort, 0, -strlen('FieldTypes'))] = [$entity, $types];
		}
		ksort($cases);
		return $cases;
	}

	/**
	 * @param class-string $entityClass The entity under test.
	 * @param class-string $typesClass  Its field types map.
	 *
	 * @return void
	 */
	#[DataProvider('fieldTypesProvider')]
	public function testEntityRegistersExactlyItsFieldTypesMap(string $entityClass, string $typesClass): void {
		$this->assertTrue(condition: class_exists($entityClass), message: "$entityClass is not autoloadable");
		$this->assertTrue(condition: is_subclass_of($entityClass, Entity::class));

		$map        = $typesClass::types();
		$registered = (new $entityClass())->getFieldTypes();

		$this->assertNotEmpty(actual: $map);
		foreach ($map as $field => $type) {
			$this->assertArrayHasKey(key: $field, array: $registered, message: "$entityClass does not register $field");
			$this->assertSame(expected: $type, actual: $registered[$field], message: "$entityClass registers $field as another type than its map");
			$this->assertTrue(
				condition: (new ReflectionClass($entityClass))->hasProperty($field),
				message: "$typesClass lists $field but $entityClass declares no such property"
			);
		}
	}
}
