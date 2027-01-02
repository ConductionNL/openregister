<?php

/**
 * Tests of typed RDF term rendering from the type and format of a property.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sparql
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sparql;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Sparql\IriResolver;
use OCA\OpenRegister\Service\Sparql\PropertyShape;
use OCA\OpenRegister\Service\Sparql\RdfTerm;
use OCA\OpenRegister\Service\Sparql\SchemaRef;
use OCA\OpenRegister\Service\Sparql\TermRenderer;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins the literal typing of REQ-SEA-001: TermRenderer types a value from the JSON Schema type and format of its property.
 */
#[CoversClass(\OCA\OpenRegister\Service\Sparql\TermRenderer::class)]
#[CoversClass(\OCA\OpenRegister\Service\Sparql\RdfTerm::class)]
#[CoversClass(\OCA\OpenRegister\Service\Sparql\PropertyShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sparql\IriResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sparql\SchemaRef::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Sparql\ObjectRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sparql\IriResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sparql\SchemaRef::class)]
final class TermRendererTest extends TestCase {

	/**
	 * A renderer over a resolver whose router answers like the Nextcloud router.
	 *
	 * @return TermRenderer
	 */
	private function renderer(): TermRenderer {
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRouteAbsolute')->willReturnCallback(
			static fn (string $route, array $args): string => 'https://or.example/index.php/apps/openregister/api/objects/'
				. $args['register'] . '/' . $args['schema'] . '/' . $args['id']
		);
		return new TermRenderer(new IriResolver($urls));
	}//end renderer()

	/**
	 * The Turtle form of every rendered term.
	 *
	 * @param array<string, mixed> $definition The property definition.
	 * @param mixed                $value      The value.
	 *
	 * @return list<string>
	 */
	private function turtle(array $definition, mixed $value): array {
		return array_map(static fn (RdfTerm $term): string => $term->toTurtle(), $this->renderer()->render(new PropertyShape($definition), $value));
	}//end turtle()

	/**
	 * Scenario "Typed literal": `bouwjaar` of type integer with value 1950 is `"1950"^^xsd:integer`.
	 *
	 * @return void
	 */
	public function testIntegerIsTypedXsdInteger(): void {
		$this->assertSame(['"1950"^^xsd:integer'], $this->turtle(['type' => 'integer'], 1950));
	}//end testIntegerIsTypedXsdInteger()

	/**
	 * Every JSON Schema type and format gets its datatype.
	 *
	 * @param array<string, mixed> $definition The property definition.
	 * @param mixed                $value      The value.
	 * @param list<string>         $expected   The Turtle terms.
	 *
	 * @return void
	 */
	#[DataProvider('typedValues')]
	public function testTypeAndFormatGiveTheDatatype(array $definition, mixed $value, array $expected): void {
		$this->assertSame($expected, $this->turtle($definition, $value));
	}//end testTypeAndFormatGiveTheDatatype()

	/**
	 * Definitions, values and the terms they render as.
	 *
	 * @return array<string, array{array<string, mixed>, mixed, list<string>}>
	 */
	public static function typedValues(): array {
		return [
			'integer from text' => [['type' => 'integer'], '1950', ['"1950"^^xsd:integer']],
			'number' => [['type' => 'number'], 12.5, ['"12.5"^^xsd:decimal']],
			'whole number' => [['type' => 'number'], 3.0, ['"3"^^xsd:decimal']],
			'small number has no exponent' => [['type' => 'number'], 0.00001, ['"0.00001"^^xsd:decimal']],
			'number as decimal text' => [['type' => 'number'], '1.50', ['"1.50"^^xsd:decimal']],
			'boolean true' => [['type' => 'boolean'], true, ['"true"^^xsd:boolean']],
			'boolean false' => [['type' => 'boolean'], false, ['"false"^^xsd:boolean']],
			'date' => [['type' => 'string', 'format' => 'date'], '2026-12-26', ['"2026-12-26"^^xsd:date']],
			'date-time' => [['type' => 'string', 'format' => 'date-time'], '2026-12-26T13:00:00+00:00', ['"2026-12-26T13:00:00+00:00"^^xsd:dateTime']],
			'uri is an IRI' => [['type' => 'string', 'format' => 'uri'], 'https://example.org/a', ['<https://example.org/a>']],
			'relative uri stays text' => [['type' => 'string', 'format' => 'uri-reference'], 'a/b', ['"a/b"^^xsd:string']],
			'string' => [['type' => 'string'], 'Dorpsstraat "1"', ['"Dorpsstraat \"1\""^^xsd:string']],
			'no type' => [[], 'x', ['"x"^^xsd:string']],
			'array of integers' => [['type' => 'array', 'items' => ['type' => 'integer']], [1, 2], ['"1"^^xsd:integer', '"2"^^xsd:integer']],
			'null' => [['type' => 'string'], null, []],
			'empty string' => [['type' => 'string'], '', []],
			'nested object' => [['type' => 'object'], ['straat' => 'Dorpsstraat'], []],
			'translatable without languages' => [['type' => 'string', 'translatable' => true], ['nl' => ''], []],
		];
	}//end typedValues()

	/**
	 * A translatable property gives one rdf:langString per language and skips empty ones.
	 *
	 * @return void
	 */
	public function testTranslatablePropertyGivesOneLangStringPerLanguage(): void {
		$terms = $this->renderer()->render(new PropertyShape(['type' => 'string', 'translatable' => true]), ['nl' => 'huis', 'EN' => 'house', 'de' => '']);

		$this->assertSame(['"huis"@nl', '"house"@en'], array_map(static fn (RdfTerm $t): string => $t->toTurtle(), $terms));
		$this->assertSame(RdfTerm::RDF_LANG_STRING, $terms[0]->datatype());
		$this->assertSame('nl', $terms[0]->lang());
	}//end testTranslatablePropertyGivesOneLangStringPerLanguage()

	/**
	 * A relation renders as the related thing: a uuid with a known target becomes its thing IRI, an absolute IRI stays.
	 *
	 * @return void
	 */
	public function testRelationRendersAsTheRelatedThingIri(): void {
		$renderer = $this->renderer();
		$definition = ['type' => 'string', '$ref' => '#/components/schemas/adres'];

		$byUuid = $renderer->render(new PropertyShape($definition, new SchemaRef('bag', 'adres')), 'u-1');
		$byIri = $renderer->render(new PropertyShape($definition), 'https://elders.example/adres/9');
		$unknown = $renderer->render(new PropertyShape($definition), 'u-1');

		$this->assertTrue($byUuid[0]->isIri());
		$this->assertSame('https://or.example/index.php/apps/openregister/api/objects/bag/adres/u-1' . IriResolver::THING_FRAGMENT, $byUuid[0]->value);
		$this->assertSame('<https://elders.example/adres/9>', $byIri[0]->toTurtle());
		$this->assertSame('"u-1"^^xsd:string', $unknown[0]->toTurtle());
	}//end testRelationRendersAsTheRelatedThingIri()

	/**
	 * An array of relations renders one thing IRI per element.
	 *
	 * @return void
	 */
	public function testArrayOfRelationsRendersEachElement(): void {
		$definition = ['type' => 'array', 'items' => ['type' => 'string', '$ref' => 'adres']];
		$terms = $this->renderer()->render(new PropertyShape($definition, new SchemaRef('bag', 'adres')), ['u-1', 'u-2']);

		$this->assertCount(2, $terms);
		$this->assertStringEndsWith('/bag/adres/u-2' . IriResolver::THING_FRAGMENT, $terms[1]->value);
	}//end testArrayOfRelationsRendersEachElement()
}//end class
