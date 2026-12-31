<?php

/**
 * The composition branches the allOf golden does not walk: loops, self
 * references in oneOf, unloadable parents and nested allOf parents.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db\SchemaMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

use Exception;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\SchemaComposition;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaComposition::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\ParentReference::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\PropertyDelta::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\PropertyMerge::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaPropertyInheritance::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class SchemaCompositionBranchesTest extends TestCase {

	/**
	 * Schemas the loader serves, by slug.
	 *
	 * @var array<string, Schema>
	 */
	private array $schemas = [];

	/**
	 * Identifiers the loader was asked for.
	 *
	 * @var array<int, int|string>
	 */
	private array $loaded = [];

	/**
	 * A schema with an id, uuid, slug and properties.
	 *
	 * @param int                  $id         The id.
	 * @param string               $slug       The slug.
	 * @param array<string, mixed> $properties The properties.
	 *
	 * @return Schema
	 */
	private function schema(int $id, string $slug, array $properties = []): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setUuid('uuid-'.$id);
		$schema->setSlug($slug);
		$schema->setProperties($properties);
		$this->schemas[$slug] = $schema;

		return $schema;
	}//end schema()

	/**
	 * The composition, loading from $this->schemas.
	 *
	 * @return SchemaComposition
	 */
	private function composition(): SchemaComposition {
		return new SchemaComposition(
			loadSchema: function (string|int $identifier): Schema {
				$this->loaded[] = $identifier;
				if (isset($this->schemas[$identifier]) === false) {
					throw new Exception("Schema '{$identifier}' not found");
				}

				return $this->schemas[$identifier];
			}
		);
	}//end composition()

	/**
	 * A schema already visited is a loop.
	 *
	 * @return void
	 */
	public function testAVisitedSchemaIsACircularComposition(): void {
		$schema = $this->schema(4, 'loop');

		$this->expectException(Exception::class);
		$this->expectExceptionMessage("Circular schema composition detected: schema '4' creates a loop");

		$this->composition()->resolve($schema, [4]);
	}//end testAVisitedSchemaIsACircularComposition()

	/**
	 * Every oneOf option is loaded and resolved, but its properties stay out.
	 *
	 * @return void
	 */
	public function testOneOfOptionsAreLoadedAndResolved(): void {
		$this->schema(2, 'cat', ['meow' => ['type' => 'string']]);
		$schema = $this->schema(1, 'pet', ['name' => ['type' => 'string']]);
		$schema->setOneOf(['cat', ['required' => ['name']]]);

		$resolved = $this->composition()->resolve($schema);

		$this->assertSame($schema, $resolved);
		$this->assertSame(['cat'], $this->loaded);
		$this->assertSame(['name'], array_keys($resolved->getProperties()));
	}//end testOneOfOptionsAreLoadedAndResolved()

	/**
	 * A oneOf option naming the schema itself is refused, naming the keyword.
	 *
	 * @return void
	 */
	public function testOneOfReferencingItselfIsRefused(): void {
		$schema = $this->schema(1, 'pet');
		$schema->setOneOf(['pet']);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage("Schema '1' cannot reference itself in oneOf");

		$this->composition()->resolve($schema);
	}//end testOneOfReferencingItselfIsRefused()

	/**
	 * An anyOf option naming the schema itself is refused as anyOf.
	 *
	 * @return void
	 */
	public function testAnyOfReferencingItselfIsRefused(): void {
		$schema = $this->schema(1, 'pet');
		$schema->setAnyOf(['uuid-1']);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage("Schema '1' cannot reference itself in anyOf");

		$this->composition()->resolve($schema);
	}//end testAnyOfReferencingItselfIsRefused()

	/**
	 * propertySource names the parent holding the property, null when none, and skips an unloadable parent.
	 *
	 * @return void
	 */
	public function testPropertySourceSkipsUnloadableParentsAndReturnsNullWhenNoneHasIt(): void {
		$this->schema(2, 'person', ['name' => ['type' => 'string']]);
		$composition = $this->composition();

		$this->assertSame('person', $composition->propertySource('name', ['missing', 'person']));
		$this->assertSame(['missing', 'person'], $this->loaded);
		$this->assertNull($composition->propertySource('age', ['missing', 'person']));
	}//end testPropertySourceSkipsUnloadableParentsAndReturnsNullWhenNoneHasIt()

	/**
	 * A parent that cannot be loaded leaves the schema untouched on save.
	 *
	 * @return void
	 */
	public function testDeltaKeepsEverythingWhenAParentCannotBeLoaded(): void {
		$properties = ['name' => ['type' => 'string'], 'age' => ['type' => 'integer']];
		$schema = $this->schema(1, 'child', $properties);
		$schema->setAllOf(['missing']);
		$schema->setRequired(['name']);

		$result = $this->composition()->extractDelta($schema);

		$this->assertSame($properties, $result->getProperties());
		$this->assertSame(['name'], $result->getRequired());
		$this->assertSame(['missing'], $this->loaded);
	}//end testDeltaKeepsEverythingWhenAParentCannotBeLoaded()

	/**
	 * A parent that itself uses allOf is resolved first, so the grandparent's properties drop out of the delta.
	 *
	 * @return void
	 */
	public function testDeltaResolvesAParentThatItselfComposes(): void {
		$this->schema(3, 'base', ['id' => ['type' => 'string']]);
		$parent = $this->schema(2, 'person', ['name' => ['type' => 'string']]);
		$parent->setAllOf(['base']);
		$schema = $this->schema(1, 'employee', ['id' => ['type' => 'string'], 'name' => ['type' => 'string'], 'salary' => ['type' => 'number']]);
		$schema->setAllOf(['person']);

		$result = $this->composition()->extractDelta($schema);

		$this->assertSame(['salary'], array_keys($result->getProperties()));
		$this->assertSame(['person', 'base'], $this->loaded);
	}//end testDeltaResolvesAParentThatItselfComposes()
}//end class
