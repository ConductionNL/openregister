<?php

/**
 * The entity columns moved into field traits stay columns of their entity.
 *
 * Task and Schema declare most of their columns in traits
 * (lib/Db/Task, lib/Db/Schema). Nextcloud's Entity only
 * maps a property it can see on the object, so a column dropped from a trait,
 * or a trait dropped from its entity, loses its accessors and its type. These
 * tests read every moved column back through the entity.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude refactoring without behaviour change (ConductionNL/openregister#23745)
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Task;
use OCP\AppFramework\Db\Entity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class EntityFieldTraitsTest extends TestCase
{
	/**
	 * Each entity with its field traits.
	 *
	 * @return array<string, array{class-string<Entity>, list<string>}>
	 */
	public static function entities(): array
	{
		return [
			'Task'   => [Task::class, ['TaskProvenanceFields', 'TaskRoutingFields', 'TaskWorkFields']],
			'Schema' => [Schema::class, ['SchemaAccessFields', 'SchemaDocumentFields', 'SchemaIdentityFields']],
		];
	}//end entities()

	/**
	 * Every property a field trait declares is on the entity, and every typed
	 * one round-trips a value through its magic setter and getter.
	 *
	 * @param class-string<Entity> $class  The entity.
	 * @param list<string>         $traits Short names of its field traits.
	 *
	 * @return void
	 */
	#[DataProvider('entities')]
	public function testTraitPropertiesAreEntityFields(string $class, array $traits): void
	{
		$entity = new $class();
		$types  = $entity->getFieldTypes();
		$used   = array_map(
			callback: static fn (string $t): string => (new ReflectionClass(objectOrClass: $t))->getShortName(),
			array: class_uses(object_or_class: $entity)
		);
		$seen   = 0;

		foreach ($traits as $trait) {
			$this->assertContains(needle: $trait, haystack: $used, message: "$class uses $trait");
			$namespace = (new ReflectionClass(objectOrClass: $class))->getShortName();
			$reflected = new ReflectionClass(objectOrClass: 'OCA\\OpenRegister\\Db\\'.$namespace.'\\'.$trait);
			foreach ($reflected->getProperties() as $property) {
				$name = $property->getName();
				$this->assertTrue(condition: property_exists(object_or_class: $entity, property: $name), message: "$class::\$$name is on the entity");
				if (isset($types[$name]) === false) {
					// A transient value (no column): it only has to stay on the entity.
					continue;
				}

				$value = $this->sample(type: $types[$name]);
				if ($value === null) {
					continue;
				}

				$entity->{'set'.ucfirst(string: $name)}($value);
				$this->assertEquals(expected: $value, actual: $entity->{'get'.ucfirst(string: $name)}(), message: "$class::\$$name round-trips");
				$seen++;
			}
		}

		$this->assertGreaterThan(expected: 5, actual: $seen);
	}//end testTraitPropertiesAreEntityFields()

	/**
	 * The annotation constants moved into SchemaAnnotationKeys still resolve on Schema.
	 *
	 * @return void
	 */
	public function testSchemaAnnotationConstantsResolveOnSchema(): void
	{
		$this->assertSame(expected: 'x-openregister-writeonly-paths', actual: Schema::WRITEONLY_PATHS_ANNOTATION);
		$this->assertSame(expected: 'strict', actual: Schema::CONFIGURATION_CHECK_STRICT);
		$this->assertSame(expected: 'lenient', actual: Schema::CONFIGURATION_CHECK_LENIENT);
		$this->assertContains(needle: 'default', haystack: Schema::VALUE_CARRYING_PROPERTY_KEYS);
		$this->assertTrue(condition: (new ReflectionClass(objectOrClass: Schema::class))->hasConstant(name: 'LIST_ANNOTATION'));
	}//end testSchemaAnnotationConstantsResolveOnSchema()

	/**
	 * A value of a field type, or null for a type this test does not sample.
	 *
	 * @param string $type The Entity field type.
	 *
	 * @return mixed
	 */
	private function sample(string $type): mixed
	{
		return match ($type) {
			'string'  => 'sample',
			'integer', 'int' => 7,
			'boolean', 'bool' => true,
			'json'    => ['k' => 'v'],
			'float'   => 1.5,
			'datetime' => new DateTime(datetime: '2027-01-02 10:00:00'),
			default   => null,
		};
	}//end sample()
}//end class
