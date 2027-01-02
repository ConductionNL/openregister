<?php

/**
 * ShapeGenerator: a schema's shape with its class and its relations' classes from the derived contexts.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Shacl;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\JsonLd\JsonLdContextServiceInterface;
use OCA\OpenRegister\Service\JsonLd\JsonLdRelationProperties;
use OCA\OpenRegister\Service\JsonLd\JsonLdRouteSlug;
use OCA\OpenRegister\Service\RegisterScopedSchemaResolver;
use OCA\OpenRegister\Service\Shacl\ContextTermIri;
use OCA\OpenRegister\Service\Shacl\PropertyShapeInput;
use OCA\OpenRegister\Service\Shacl\PropertyShapeTerms;
use OCA\OpenRegister\Service\Shacl\ShapeTermSet;
use OCA\OpenRegister\Service\Shacl\ShapeGenerator;
use OCA\OpenRegister\Service\Shacl\ShapeGraphBuilder;
use OCA\OpenRegister\Service\Shacl\ShapeNode;
use OCA\OpenRegister\Service\Shacl\ShapeProperty;
use OCA\OpenRegister\Service\Shacl\ShapeSubject;
use OCA\OpenRegister\Service\Shacl\ShapeTarget;
use OCA\OpenRegister\Service\Shacl\ShapePropertyScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(ShapeGenerator::class)]
#[CoversClass(ContextTermIri::class)]
#[UsesClass(ShapeGraphBuilder::class)]
#[UsesClass(PropertyShapeTerms::class)]
#[UsesClass(PropertyShapeInput::class)]
#[UsesClass(ShapeTermSet::class)]
#[UsesClass(ShapeNode::class)]
#[UsesClass(ShapeProperty::class)]
#[UsesClass(ShapeSubject::class)]
#[UsesClass(ShapeTarget::class)]
#[UsesClass(JsonLdRelationProperties::class)]
#[UsesClass(JsonLdRouteSlug::class)]
#[UsesClass(ShapePropertyScope::class)]
final class ShapeGeneratorTest extends TestCase {
	private const SH = 'http://www.w3.org/ns/shacl#';

	private const URL = 'https://nc.example/apps/openregister/api/shapes/personen/persoon';

	private static function schema(string $slug, array $properties): Schema {
		$schema = new Schema();
		$schema->setSlug($slug);
		$schema->setTitle(ucfirst($slug));
		$schema->setProperties($properties);

		return $schema;
	}//end schema()

	/**
	 * @param array<string, Schema> $targets The schemas the register carries, by reference.
	 */
	private function generator(array $targets): ShapeGenerator {
		$contexts = $this->createMock(type: JsonLdContextServiceInterface::class);
		$contexts->method('buildSchemaContext')->willReturnCallback(
			static fn (Register $register, Schema $schema): array => match ($schema->getSlug()) {
				'persoon' => [
					'schema'  => 'https://schema.org/',
					'persoon' => 'schema:Person',
					'address' => ['@id' => 'https://data.example/def/address', '@type' => '@id'],
					'buddy'   => 'https://data.example/def/buddy',
					'givenName' => 'schema:givenName',
					'birthDate' => ['@id' => 'schema:birthDate', '@type' => 'xsd:date'],
					'email'     => 'schema:email',
					'tags'      => 'https://data.example/def/tags',
				],
				'adres' => ['adres' => 'https://data.example/def/Adres'],
				default => [],
			}
		);
		$schemas = $this->createMock(type: RegisterScopedSchemaResolver::class);
		$schemas->method('resolveSchemaWithin')->willReturnCallback(
			static fn (Register $register, int|string $schemaRef): Schema => ($targets[(string) $schemaRef] ?? throw new RuntimeException('not in register'))
		);

		return new ShapeGenerator(contexts: $contexts, schemas: $schemas);
	}//end generator()

	public function testTheShapeTargetsTheExpandedClassAndARelationNamesItsTargetsClass(): void {
		$persoon = self::schema(
			slug: 'persoon',
			properties: [
				'address' => ['type' => 'string', 'format' => 'uuid', '$ref' => '#/components/schemas/adres'],
				'buddy'   => ['type' => 'string', 'format' => 'uuid', '$ref' => 'elsewhere'],
			]
		);
		$graph = $this->generator(targets: ['adres' => self::schema(slug: 'adres', properties: [])])
			->forSchema(target: new ShapeTarget(schema: $persoon, register: new Register(), shapeUrl: self::URL));

		$shape = $graph->resource(uri: self::URL.'#Shape');
		self::assertSame(expected: 'https://schema.org/Person', actual: $shape->getResource(property: '<'.self::SH.'targetClass'.'>')->getUri());

		$classes = [];
		foreach ($shape->allResources(property: '<'.self::SH.'property'.'>') as $node) {
			$class = $node->getResource(property: '<'.self::SH.'class'.'>');
			$classes[$node->getResource(property: '<'.self::SH.'path'.'>')->getUri()] = $class?->getUri();
		}

		self::assertSame(
			expected: [
				'https://data.example/def/address' => 'https://data.example/def/Adres',
				'https://data.example/def/buddy'   => null,
			],
			actual: $classes,
			message: 'a $ref outside the register stays an IRI node without a class'
		);
	}//end testTheShapeTargetsTheExpandedClassAndARelationNamesItsTargetsClass()

	public function testASchemaWithoutAClassTermTargetsItsFragmentClass(): void {
		$graph = $this->generator(targets: [])->forSchema(
			target: new ShapeTarget(schema: self::schema(slug: 'onbekend', properties: []), register: new Register(), shapeUrl: self::URL)
		);

		self::assertSame(
			expected: self::URL.'#onbekend',
			actual: $graph->resource(uri: self::URL.'#Shape')->getResource(property: '<'.self::SH.'targetClass'.'>')->getUri()
		);
	}//end testASchemaWithoutAClassTermTargetsItsFragmentClass()

	/**
	 * The story's person schema: the Turtle equals the golden fixture, five property shapes.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	public function testPersonSchemaBecomesAShape(): void {
		$persoon = self::schema(
			slug: 'persoon',
			properties: [
				'givenName' => ['type' => 'string', 'maxLength' => 100],
				'birthDate' => ['type' => 'string', 'format' => 'date'],
				'email'     => ['type' => 'string', 'format' => 'email', 'pattern' => '^[^@\\s]+@[^@\\s]+$'],
				'address'   => ['type' => 'string', 'format' => 'uuid', '$ref' => 'adres'],
				'tags'      => ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => 5],
			]
		);
		$persoon->setRequired(['givenName']);

		$turtle = $this->generator(targets: ['adres' => self::schema(slug: 'adres', properties: [])])
			->forSchema(target: new ShapeTarget(schema: $persoon, register: new Register(), shapeUrl: self::URL))
			->serialise(format: 'turtle');

		$fixture = __DIR__.'/fixtures/persoon-shape.ttl';
		self::assertSame(expected: (string) file_get_contents($fixture), actual: $turtle);
		self::assertSame(expected: 5, actual: substr_count($turtle, 'sh:path'), message: 'five property shapes');
	}//end testPersonSchemaBecomesAShape()
}//end class
