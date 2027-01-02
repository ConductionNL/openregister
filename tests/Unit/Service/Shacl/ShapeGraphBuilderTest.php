<?php

/**
 * ShapeGraphBuilder: one schema to its generated SHACL node shape.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Shacl;

use EasyRdf\Graph;
use EasyRdf\Resource;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\JsonLd\JsonLdRelationProperties;
use OCA\OpenRegister\Service\Shacl\PropertyShapeInput;
use OCA\OpenRegister\Service\Shacl\PropertyShapeTerms;
use OCA\OpenRegister\Service\Shacl\ShapeTermSet;
use OCA\OpenRegister\Service\Shacl\ShapeGraphBuilder;
use OCA\OpenRegister\Service\Shacl\ShapeNode;
use OCA\OpenRegister\Service\Shacl\ShapeProperty;
use OCA\OpenRegister\Service\Shacl\ShapeSubject;
use OCA\OpenRegister\Service\Shacl\ShapePropertyScope;
use OCA\OpenRegister\Service\Shacl\ContextTermIri;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ShapeGraphBuilder::class)]
#[UsesClass(PropertyShapeTerms::class)]
#[UsesClass(PropertyShapeInput::class)]
#[UsesClass(ShapeTermSet::class)]
#[UsesClass(ShapeNode::class)]
#[UsesClass(ShapeProperty::class)]
#[UsesClass(ShapeSubject::class)]
#[UsesClass(JsonLdRelationProperties::class)]
#[UsesClass(ShapePropertyScope::class)]
#[UsesClass(ContextTermIri::class)]
final class ShapeGraphBuilderTest extends TestCase {
	private const SH = 'http://www.w3.org/ns/shacl#';

	private const XSD = 'http://www.w3.org/2001/XMLSchema#';

	private const URL = 'https://nc.example/apps/openregister/api/shapes/personen/persoon';

	private const CLASS_IRI = 'https://data.example/def/Persoon';

	/**
	 * The `persoon` schema of the story, without its relation.
	 *
	 * @param array<string, mixed> $configuration The schema configuration.
	 */
	private static function persoon(array $configuration=[]): Schema {
		$schema = new Schema();
		$schema->setTitle('Persoon');
		$schema->setDescription('Een natuurlijk persoon.');
		$schema->setRequired(['givenName']);
		$schema->setConfiguration($configuration);
		$schema->setProperties(
			[
				'givenName' => ['type' => 'string', 'maxLength' => 100, 'title' => 'Voornaam'],
				'birthDate' => ['type' => 'string', 'format' => 'date'],
				'email'     => ['type' => 'string', 'format' => 'email', 'pattern' => '^[^@]+@[^@]+$'],
				'tags'      => ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => 5],
				'unmapped'  => ['type' => 'string'],
			]
		);

		return $schema;
	}//end persoon()

	/**
	 * The derived context: a fragment term, a compact IRI, an expanded term definition.
	 *
	 * @return array<string, mixed>
	 */
	private static function context(): array {
		return [
			'schema'    => 'https://schema.org/',
			'givenName' => 'schema:givenName',
			'birthDate' => ['@id' => 'schema:birthDate', '@type' => 'xsd:date'],
			'email'     => self::URL.'#email',
			'tags'      => 'https://data.example/def/tags',
		];
	}//end context()

	private static function build(Schema $schema): Graph {
		return (new ShapeGraphBuilder())->build(
			subject: new ShapeSubject(schema: $schema, context: self::context(), classIri: self::CLASS_IRI, shapeUrl: self::URL)
		);
	}//end build()

	private static function propertyShape(Graph $graph, string $path): Resource {
		foreach ($graph->resource(uri: self::URL.'#Shape')->allResources(property: '<'.self::SH.'property'.'>') as $node) {
			if ($node->getResource(property: '<'.self::SH.'path'.'>')?->getUri() === $path) {
				return $node;
			}
		}

		self::fail(message: 'no property shape for '.$path);
	}//end propertyShape()

	public function testTheNodeShapeTargetsTheClassAndCarriesTitleAndDescription(): void {
		$shape = self::build(schema: self::persoon())->resource(uri: self::URL.'#Shape');

		self::assertTrue(condition: $shape->isA(type: self::SH.'NodeShape'));
		self::assertSame(expected: self::CLASS_IRI, actual: $shape->getResource(property: '<'.self::SH.'targetClass'.'>')->getUri());
		self::assertSame(expected: 'Persoon', actual: (string) $shape->getLiteral(property: '<'.'http://www.w3.org/2000/01/rdf-schema#label'.'>'));
		self::assertSame(expected: 'Een natuurlijk persoon.', actual: (string) $shape->getLiteral(property: '<'.'http://www.w3.org/2000/01/rdf-schema#comment'.'>'));
		self::assertNull(actual: $shape->getLiteral(property: '<'.self::SH.'closed'.'>'), message: 'closed is opt-in');
	}//end testTheNodeShapeTargetsTheClassAndCarriesTitleAndDescription()

	public function testEveryPropertyWithATermBecomesAPropertyShapeAtItsExpandedPath(): void {
		$graph = self::build(schema: self::persoon());

		self::assertCount(expectedCount: 4, haystack: $graph->resource(uri: self::URL.'#Shape')->allResources(property: '<'.self::SH.'property'.'>'), message: 'the property without a context term is left out');
		$givenName = self::propertyShape(graph: $graph, path: 'https://schema.org/givenName');
		self::assertSame(expected: 1, actual: $givenName->getLiteral(property: '<'.self::SH.'minCount'.'>')->getValue());
		self::assertSame(expected: 1, actual: $givenName->getLiteral(property: '<'.self::SH.'maxCount'.'>')->getValue());
		self::assertSame(expected: 100, actual: $givenName->getLiteral(property: '<'.self::SH.'maxLength'.'>')->getValue());
		self::assertSame(expected: self::XSD.'string', actual: $givenName->getResource(property: '<'.self::SH.'datatype'.'>')->getUri());
		self::assertSame(expected: 'Voornaam', actual: (string) $givenName->getLiteral(property: '<'.self::SH.'name'.'>'));

		$birthDate = self::propertyShape(graph: $graph, path: 'https://schema.org/birthDate');
		self::assertSame(expected: self::XSD.'date', actual: $birthDate->getResource(property: '<'.self::SH.'datatype'.'>')->getUri());
		self::assertNull(actual: $birthDate->getLiteral(property: '<'.self::SH.'minCount'.'>'));

		$tags = self::propertyShape(graph: $graph, path: 'https://data.example/def/tags');
		self::assertSame(expected: 5, actual: $tags->getLiteral(property: '<'.self::SH.'maxCount'.'>')->getValue());
	}//end testEveryPropertyWithATermBecomesAPropertyShapeAtItsExpandedPath()

	public function testAnEmailHasItsPatternAndItsFormatUnderNotExpressed(): void {
		$email = self::propertyShape(graph: self::build(schema: self::persoon()), path: self::URL.'#email');

		self::assertSame(expected: '^[^@]+@[^@]+$', actual: (string) $email->getLiteral(property: '<'.self::SH.'pattern'.'>'));
		self::assertSame(expected: 'format: email (no SHACL datatype)', actual: (string) $email->getLiteral(property: '<'.ShapeGraphBuilder::OR.'notExpressed'.'>'));
	}//end testAnEmailHasItsPatternAndItsFormatUnderNotExpressed()

	public function testClosedIsOptIn(): void {
		$shape = self::build(schema: self::persoon(configuration: ['shacl' => ['closedShape' => true]]))->resource(uri: self::URL.'#Shape');

		self::assertTrue(condition: $shape->getLiteral(property: '<'.self::SH.'closed'.'>')->getValue());
		$ignored = [];
		$cell    = $shape->getResource(property: '<'.self::SH.'ignoredProperties'.'>');
		while ($cell !== null && $cell->getUri() !== 'http://www.w3.org/1999/02/22-rdf-syntax-ns#nil') {
			$ignored[] = $cell->getResource(property: '<'.'http://www.w3.org/1999/02/22-rdf-syntax-ns#first'.'>')->getUri();
			$cell      = $cell->getResource(property: '<'.'http://www.w3.org/1999/02/22-rdf-syntax-ns#rest'.'>');
		}

		self::assertContains(needle: 'http://www.w3.org/1999/02/22-rdf-syntax-ns#type', haystack: $ignored);
		self::assertContains(needle: ShapeGraphBuilder::OR.'register', haystack: $ignored);
	}//end testClosedIsOptIn()

	public function testAnEnumIsWrittenAsAnRdfListAndTheTurtleParsesAgain(): void {
		$schema = self::persoon();
		$schema->setProperties(['givenName' => ['type' => 'string', 'enum' => ['a', 'b']]]);
		$turtle = self::build(schema: $schema)->serialise(format: 'turtle');

		$parsed = new Graph(uri: self::URL, data: $turtle, format: 'turtle');
		$node   = self::propertyShape(graph: $parsed, path: 'https://schema.org/givenName');
		$list   = $node->getResource(property: '<'.self::SH.'in'.'>');
		self::assertSame(expected: 'a', actual: (string) $list->getLiteral(property: '<'.'http://www.w3.org/1999/02/22-rdf-syntax-ns#first'.'>'));
		self::assertSame(
			expected: 'b',
			actual: (string) $list->getResource(property: '<'.'http://www.w3.org/1999/02/22-rdf-syntax-ns#rest'.'>')->getLiteral(property: '<'.'http://www.w3.org/1999/02/22-rdf-syntax-ns#first'.'>')
		);
	}//end testAnEnumIsWrittenAsAnRdfListAndTheTurtleParsesAgain()

	public function testARelationIsAnIriNodeOfTheTargetSchemasClass(): void {
		$schema = self::persoon();
		$schema->setProperties(['address' => ['type' => 'string', 'format' => 'uuid', '$ref' => 'adres']]);
		$graph = (new ShapeGraphBuilder())->build(
			subject: new ShapeSubject(
				schema: $schema,
				context: ['address' => 'https://data.example/def/address'],
				classIri: self::CLASS_IRI,
				shapeUrl: self::URL,
				relationClasses: ['address' => 'https://data.example/def/Adres']
			)
		);

		$address = self::propertyShape(graph: $graph, path: 'https://data.example/def/address');
		self::assertSame(expected: self::SH.'IRI', actual: $address->getResource(property: '<'.self::SH.'nodeKind'.'>')->getUri());
		self::assertSame(expected: 'https://data.example/def/Adres', actual: $address->getResource(property: '<'.self::SH.'class'.'>')->getUri());
		self::assertNull(actual: $address->getResource(property: '<'.self::SH.'datatype'.'>'));
	}//end testARelationIsAnIriNodeOfTheTargetSchemasClass()

	public function testDeclaredMessagesBecomeShMessagesPerLanguage(): void {
		$schema = self::persoon();
		$schema->setProperties(
			[
				'givenName' => [
					'type'             => 'string',
					'pattern'          => '^[A-Z]',
					'x-error-messages' => [
						'pattern'   => ['nl' => 'Begin met een hoofdletter.', 'en' => 'Start with a capital.'],
						'maxLength' => 'Te lang.',
					],
				],
			]
		);

		$node     = self::propertyShape(graph: self::build(schema: $schema), path: 'https://schema.org/givenName');
		$messages = [];
		foreach ($node->allLiterals(property: '<'.self::SH.'message'.'>') as $literal) {
			$messages[] = ($literal->getLang() ?? '-').': '.$literal->getValue();
		}

		sort($messages);
		self::assertSame(expected: ['-: Te lang.', 'en: Start with a capital.', 'nl: Begin met een hoofdletter.'], actual: $messages);
	}//end testDeclaredMessagesBecomeShMessagesPerLanguage()

	public function testANestedObjectIsASeparateNodeShapeAndUnmappedNestedKeysAreNotExpressed(): void {
		$schema = self::persoon();
		$schema->setProperties(
			[
				'givenName' => [
					'type'       => 'object',
					'required'   => ['tags'],
					'properties' => ['tags' => ['type' => 'string'], 'nickname' => ['type' => 'string']],
				],
			]
		);

		$node   = self::propertyShape(graph: self::build(schema: $schema), path: 'https://schema.org/givenName');
		$nested = $node->getResource(property: '<'.self::SH.'node'.'>');
		self::assertTrue(condition: $nested->isA(type: self::SH.'NodeShape'));
		$inner = $nested->getResource(property: '<'.self::SH.'property'.'>');
		self::assertSame(expected: 'https://data.example/def/tags', actual: $inner->getResource(property: '<'.self::SH.'path'.'>')->getUri());
		self::assertSame(expected: 1, actual: $inner->getLiteral(property: '<'.self::SH.'minCount'.'>')->getValue());
		self::assertCount(expectedCount: 1, haystack: $nested->allResources(property: '<'.self::SH.'property'.'>'));
		self::assertSame(
			expected: 'nested property nickname (no term in the context)',
			actual: (string) $node->getLiteral(property: '<'.ShapeGraphBuilder::OR.'notExpressed'.'>')
		);
	}//end testANestedObjectIsASeparateNodeShapeAndUnmappedNestedKeysAreNotExpressed()
}//end class
