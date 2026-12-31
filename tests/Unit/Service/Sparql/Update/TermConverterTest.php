<?php

/**
 * Unit tests for TermConverter and NodeShape.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sparql\Update
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sparql\Update;

use OCA\OpenRegister\Service\Sparql\IriResolver;
use OCA\OpenRegister\Service\Sparql\PropertyShape;
use OCA\OpenRegister\Service\Sparql\Update\NodeShape;
use OCA\OpenRegister\Service\Sparql\Update\ObjectTerm;
use OCA\OpenRegister\Service\Sparql\Update\TermConverter;
use OCA\OpenRegister\Service\Sparql\Update\UpdateRefusal;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;

/**
 * Term conversion to JSON types, and node lookup by pointer.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */
final class TermConverterTest extends TestCase {

	private const BASE = 'https://or.example/apps/openregister';

	/**
	 * The converter.
	 *
	 * @return TermConverter
	 */
	private function converter(): TermConverter {
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRouteAbsolute')->willReturnCallback(
			static fn (string $route, array $args): string => self::BASE . '/api/objects/' . $args['register'] . '/' . $args['schema'] . '/' . $args['id']
		);
		return new TermConverter(iris: new IriResolver($urls));
	}//end converter()

	/**
	 * Literals become the property's JSON type.
	 *
	 * @return void
	 */
	public function testLiteralsConvertToTheJsonType(): void {
		$c = $this->converter();
		$this->assertSame(1950, $c->convert(property: new PropertyShape(definition: ['type' => 'integer']), term: new ObjectTerm(term: ['type' => 'literal', 'value' => '1950'], subject: 's')));
		$this->assertSame(2.5, $c->convert(property: new PropertyShape(definition: ['type' => 'number']), term: new ObjectTerm(term: ['type' => 'literal', 'value' => '2.5'], subject: 's')));
		$this->assertSame(7, $c->convert(property: new PropertyShape(definition: ['type' => 'number']), term: new ObjectTerm(term: ['type' => 'literal', 'value' => '7'], subject: 's')));
		$this->assertSame(1000.0, $c->convert(property: new PropertyShape(definition: ['type' => 'number']), term: new ObjectTerm(term: ['type' => 'literal', 'value' => '1e3'], subject: 's')));
		$this->assertFalse($c->convert(property: new PropertyShape(definition: ['type' => 'boolean']), term: new ObjectTerm(term: ['type' => 'literal', 'value' => 'false'], subject: 's')));
		$this->assertSame('2026-12-29', $c->convert(property: new PropertyShape(definition: ['type' => 'string', 'format' => 'date']), term: new ObjectTerm(term: ['type' => 'literal', 'value' => '2026-12-29'], subject: 's')));
		$this->assertSame(['nl' => 'Huis'], $c->convert(property: new PropertyShape(definition: ['type' => 'string', 'translatable' => true]), term: new ObjectTerm(term: ['type' => 'literal', 'value' => 'Huis', 'lang' => 'nl'], subject: 's')));
	}//end testLiteralsConvertToTheJsonType()

	/**
	 * Booleans take 1 and 0 too, a date-time keeps its lexical form, and a
	 * plain or multi-typed string property keeps the literal unchanged.
	 *
	 * @return void
	 */
	public function testOtherLiteralsKeepOrConvertTheirForm(): void {
		$c = $this->converter();
		$this->assertTrue($c->convert(property: new PropertyShape(definition: ['type' => 'boolean']), term: new ObjectTerm(term: ['type' => 'literal', 'value' => '1'], subject: 's')));
		$this->assertFalse($c->convert(property: new PropertyShape(definition: ['type' => 'boolean']), term: new ObjectTerm(term: ['type' => 'literal', 'value' => '0'], subject: 's')));
		$this->assertSame(-12, $c->convert(property: new PropertyShape(definition: ['type' => 'integer']), term: new ObjectTerm(term: ['type' => 'literal', 'value' => '-12'], subject: 's')));
		$this->assertSame('2026-12-29T08:00:00Z', $c->convert(property: new PropertyShape(definition: ['type' => 'string', 'format' => 'date-time']), term: new ObjectTerm(term: ['type' => 'literal', 'value' => '2026-12-29T08:00:00Z'], subject: 's')));
		$this->assertSame('Huis', $c->convert(property: new PropertyShape(definition: ['type' => 'string']), term: new ObjectTerm(term: ['type' => 'literal', 'value' => 'Huis'], subject: 's')));
		$this->assertSame('Huis', $c->convert(property: new PropertyShape(definition: ['type' => ['string', 'null']]), term: new ObjectTerm(term: ['type' => 'literal', 'value' => 'Huis'], subject: 's')));
	}//end testOtherLiteralsKeepOrConvertTheirForm()

	/**
	 * A relation takes the related object's uuid; a uri property the IRI itself.
	 *
	 * @return void
	 */
	public function testIrisConvertToUuidOrUri(): void {
		$c = $this->converter();
		$this->assertSame('u-1', $c->convert(property: new PropertyShape(definition: ['$ref' => 'adres']), term: new ObjectTerm(term: ['type' => 'iri', 'value' => self::BASE . '/api/objects/bag/adres/u-1'], subject: 's')));
		$this->assertSame('https://x.example/', $c->convert(property: new PropertyShape(definition: ['type' => 'string', 'format' => 'uri']), term: new ObjectTerm(term: ['type' => 'iri', 'value' => 'https://x.example/'], subject: 's')));
	}//end testIrisConvertToUuidOrUri()

	/**
	 * Terms that do not fit are refused datatype_mismatch.
	 *
	 * @return void
	 */
	public function testMismatchesAreRefused(): void {
		$cases = [
			[['type' => 'integer'], ['type' => 'literal', 'value' => '19.5']],
			[['type' => 'boolean'], ['type' => 'literal', 'value' => 'ja']],
			[['type' => 'string', 'format' => 'date-time'], ['type' => 'literal', 'value' => 'gisteren']],
			[['type' => 'string'], ['type' => 'literal', 'value' => 'Huis', 'lang' => 'nl']],
			[['type' => 'string'], ['type' => 'iri', 'value' => 'https://x.example/']],
			[['$ref' => 'adres'], ['type' => 'iri', 'value' => 'https://elsewhere.example/1']],
			[['$ref' => 'adres'], ['type' => 'literal', 'value' => 'u-1']],
			[['type' => 'number'], ['type' => 'literal', 'value' => 'veel']],
			[['type' => 'string', 'format' => 'date'], ['type' => 'literal', 'value' => '29-12-2026']],
			[['type' => 'object'], ['type' => 'literal', 'value' => '{}']],
			[['type' => 'array'], ['type' => 'literal', 'value' => 'a']],
			[['type' => 'string'], ['type' => 'bnode', 'value' => 'b0']],
		];
		foreach ($cases as [$definition, $term]) {
			try {
				$this->converter()->convert(property: new PropertyShape(definition: $definition), term: new ObjectTerm(term: $term, subject: 'https://s.example/'));
				$this->fail('expected datatype_mismatch for ' . $term['value']);
			} catch (UpdateRefusal $refusal) {
				$this->assertSame('datatype_mismatch', $refusal->refusal);
				$this->assertSame('https://s.example/', $refusal->iri);
			}
		}
	}//end testMismatchesAreRefused()

	/**
	 * A pointer walks the nested nodes, skipping list indexes.
	 *
	 * @return void
	 */
	public function testNodeShapeFollowsAPointer(): void {
		$contact = new NodeShape(predicates: ['p:naam' => 'naam'], properties: []);
		$node    = new NodeShape(predicates: ['p:c' => 'contacten'], properties: [], nested: ['contacten' => $contact]);

		$this->assertSame($node, $node->at(pointer: ''));
		$this->assertSame($contact, $node->at(pointer: '/contacten/0'));
		$this->assertNull($node->at(pointer: '/adres'));
		$this->assertSame('naam', $contact->propertyFor(predicate: 'p:naam'));
		$this->assertNull($contact->propertyFor(predicate: 'p:x'));
	}//end testNodeShapeFollowsAPointer()
}//end class
