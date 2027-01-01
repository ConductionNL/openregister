<?php

/**
 * Unit tests for GraphToObjectMapper.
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
use OCA\OpenRegister\Service\Sparql\ObjectRef;
use OCA\OpenRegister\Service\Sparql\Parser\QueryParser;
use OCA\OpenRegister\Service\Sparql\Parser\SparqlSyntaxException;
use OCA\OpenRegister\Service\Sparql\PropertyShape;
use OCA\OpenRegister\Service\Sparql\SchemaRef;
use OCA\OpenRegister\Service\Sparql\Update\GraphToObjectMapper;
use OCA\OpenRegister\Service\Sparql\Update\NodeShape;
use OCA\OpenRegister\Service\Sparql\Update\ObjectPatch;
use OCA\OpenRegister\Service\Sparql\Update\SchemaTarget;
use OCA\OpenRegister\Service\Sparql\Update\TermConverter;
use OCA\OpenRegister\Service\Sparql\Update\UpdateCatalogue;
use OCA\OpenRegister\Service\Sparql\Update\UpdateRefusal;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;

/**
 * The scenarios of REQ-SPU-002 and the refusals of REQ-SPU-004 the mapping owns.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */
final class GraphToObjectMapperTest extends TestCase {

	private const BASE = 'https://or.example/apps/openregister';

	private const GGM = 'https://ggm.example/def#';

	private const UUID = '11111111-1111-4111-8111-111111111111';

	private const PREFIXES = 'PREFIX ggm: <https://ggm.example/def#> PREFIX or: <https://or.example/ns#> PREFIX ex: <https://ggm.example/def#> ';

	/**
	 * The objects that exist, by `register/schema/uuid`.
	 *
	 * @var array<string,bool>
	 */
	private array $existing = [];

	private int $minted = 0;

	/**
	 * The thing IRI of a `pand` object.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return string
	 */
	private static function iri(string $uuid=self::UUID, string $register='bag', string $schema='pand'): string {
		return self::BASE . '/api/objects/' . $register . '/' . $schema . '/' . $uuid;
	}//end iri()

	/**
	 * Map an update's first operation.
	 *
	 * @param string $update The update text, without prefixes.
	 *
	 * @return list<ObjectPatch>
	 */
	private function map(string $update): array {
		$operation = (new QueryParser())->parseUpdate(text: self::PREFIXES . $update)['operations'][0];
		return $this->mapper()->map(insert: $operation['op'] === 'insertdata', quads: $operation['quads']);
	}//end map()

	/**
	 * The mapper over register `bag` with schema `pand`.
	 *
	 * @return GraphToObjectMapper
	 */
	private function mapper(): GraphToObjectMapper {
		$urls = $this->createMock(type: IURLGenerator::class);
		$urls->method('linkToRouteAbsolute')->willReturnCallback(
			static fn (string $route, array $args): string => self::BASE . '/api/objects/' . $args['register'] . '/' . $args['schema'] . '/' . $args['id']
		);
		$iris = new IriResolver(urlGenerator: $urls);

		$adres = new NodeShape(
			predicates: [self::GGM . 'straatnaam' => 'straat'],
			properties: ['straat' => new PropertyShape(definition: ['type' => 'string'])]
		);
		$pand  = new NodeShape(
			predicates: [
				self::GGM . 'bouwjaar' => 'bouwjaar',
				self::GGM . 'tags' => 'tags',
				self::GGM . 'heeftAdres' => 'adres',
				'https://or.example/ns#created' => '_created',
			],
			properties: [
				'bouwjaar' => new PropertyShape(definition: ['type' => 'integer']),
				'tags' => new PropertyShape(definition: ['type' => 'array', 'items' => ['type' => 'string']]),
				'adres' => new PropertyShape(definition: ['type' => 'object']),
				'_created' => new PropertyShape(definition: ['type' => 'string', 'format' => 'date-time']),
			],
			nested: ['adres' => $adres]
		);

		$catalogue = new class($this->existing, new SchemaTarget(table: new SchemaRef(register: 'bag', schema: 'pand'), typeIri: self::GGM . 'Pand', shape: $pand)) implements UpdateCatalogue {
			/**
			 * @param array<string,bool> $existing The objects that exist.
			 * @param SchemaTarget       $pand     The one schema.
			 */
			public function __construct(private array $existing, private SchemaTarget $pand) {
			}

			public function schemas(string $register): array {
				return $register === 'bag' ? ['pand' => $this->pand] : [];
			}

			public function exists(ObjectRef $object): bool {
				return isset($this->existing[$object->table->register . '/' . $object->table->schema . '/' . $object->uuid]);
			}
		};

		return new GraphToObjectMapper(
			iris: $iris,
			terms: new TermConverter(iris: $iris),
			catalogue: $catalogue,
			mint: fn (): string => sprintf('00000000-0000-4000-8000-%012d', ++$this->minted)
		);
	}//end mapper()

	/**
	 * Expect a refusal with a code naming an IRI.
	 *
	 * @param string $code   The refusal code.
	 * @param string $iri    The IRI it names.
	 * @param string $update The update.
	 *
	 * @return void
	 */
	private function assertRefused(string $code, string $iri, string $update): void {
		try {
			$this->map(update: $update);
			$this->fail(message: 'expected ' . $code);
		} catch (UpdateRefusal $refusal) {
			$this->assertSame(expected: $code, actual: $refusal->refusal);
			$this->assertSame(expected: $iri, actual: $refusal->iri);
			$this->assertSame(expected: 400, actual: $refusal->status());
		}
	}//end assertRefused()

	/**
	 * Scenario: Insert creates an object.
	 *
	 * @return void
	 */
	public function testTypedBlankNodeIsACreateWithAMintedIri(): void {
		$patches = $this->map(update: 'INSERT DATA { GRAPH <' . self::BASE . '/api/ld/bag> { _:p a ggm:Pand ; ggm:bouwjaar 1950 } }');

		$this->assertCount(expectedCount: 1, haystack: $patches);
		$this->assertTrue(condition: $patches[0]->create);
		$this->assertSame(expected: 'pand', actual: $patches[0]->target->table->schema);
		$this->assertSame(expected: ['bouwjaar' => 1950], actual: $patches[0]->applyTo(data: []));
	}//end testTypedBlankNodeIsACreateWithAMintedIri()

	/**
	 * Scenario: Minted IRIs are reported.
	 *
	 * @return void
	 */
	public function testTwoBlankNodeSubjectsReportTwoCreatedIris(): void {
		$patches = $this->map(update: 'INSERT DATA { GRAPH <' . self::BASE . '/api/ld/bag> { _:a a ggm:Pand ; ggm:bouwjaar 1 . _:b a ggm:Pand ; ggm:bouwjaar 2 } }');

		$this->assertSame(
			expected: [self::iri(uuid: '00000000-0000-4000-8000-000000000001'), self::iri(uuid: '00000000-0000-4000-8000-000000000002')],
			actual: $this->mapper()->createdIris(patches: $patches)
		);
	}//end testTwoBlankNodeSubjectsReportTwoCreatedIris()

	/**
	 * Scenario: Insert updates an existing object.
	 *
	 * @return void
	 */
	public function testExistingThingIriIsAnUpdate(): void {
		$this->existing['bag/pand/' . self::UUID] = true;
		$patches = $this->map(update: 'INSERT DATA { GRAPH <' . self::BASE . '/api/ld/bag> { <' . self::iri() . '> ggm:bouwjaar 1951 } }');

		$this->assertFalse(condition: $patches[0]->create);
		$this->assertSame(expected: self::UUID, actual: $patches[0]->target->uuid);
		$this->assertSame(expected: ['bouwjaar' => 1951, 'tags' => []], actual: $patches[0]->applyTo(data: ['bouwjaar' => 1950, 'tags' => []]));
	}//end testExistingThingIriIsAnUpdate()

	/**
	 * A free thing IRI of this instance is a create with that uuid.
	 *
	 * @return void
	 */
	public function testFreeThingIriIsACreateWithItsUuid(): void {
		$patches = $this->map(update: 'INSERT DATA { GRAPH <' . self::BASE . '/api/ld/bag> { <' . self::iri() . '> a ggm:Pand ; ggm:bouwjaar 2000 } }');

		$this->assertTrue(condition: $patches[0]->create);
		$this->assertSame(expected: self::UUID, actual: $patches[0]->target->uuid);
	}//end testFreeThingIriIsACreateWithItsUuid()

	/**
	 * Scenario: Nested node through a blank node.
	 *
	 * @return void
	 */
	public function testBlankNodeOfANestedPropertyFillsTheNestedObject(): void {
		$this->existing['bag/pand/' . self::UUID] = true;
		$patches = $this->map(update: 'INSERT DATA { GRAPH <' . self::BASE . '/api/ld/bag> { <' . self::iri() . '> ggm:heeftAdres _:a . _:a ggm:straatnaam "Kerkstraat" } }');

		$this->assertCount(expectedCount: 1, haystack: $patches);
		$this->assertSame(expected: ['bouwjaar' => 1950, 'adres' => ['straat' => 'Kerkstraat']], actual: $patches[0]->applyTo(data: ['bouwjaar' => 1950]));
	}//end testBlankNodeOfANestedPropertyFillsTheNestedObject()

	/**
	 * A skolem IRI is the nested node of its parent object.
	 *
	 * @return void
	 */
	public function testSkolemIriAddsToItsParentObject(): void {
		$this->existing['bag/pand/' . self::UUID] = true;
		$patches = $this->map(update: 'INSERT DATA { GRAPH <' . self::BASE . '/api/ld/bag> { <' . self::iri() . '#this/adres> ggm:straatnaam "Dorpsweg" . <' . self::iri() . '> ggm:bouwjaar 3 } }');

		$this->assertCount(expectedCount: 1, haystack: $patches);
		$this->assertSame(expected: ['adres' => ['straat' => 'Dorpsweg'], 'bouwjaar' => 3], actual: $patches[0]->applyTo(data: []));
	}//end testSkolemIriAddsToItsParentObject()

	/**
	 * Scenario: Delete data removes a value; an insert appends to a list.
	 *
	 * @return void
	 */
	public function testListValuesAreAppendedAndRemoved(): void {
		$this->existing['bag/pand/' . self::UUID] = true;
		$delete = $this->map(update: 'DELETE DATA { GRAPH <' . self::BASE . '/api/ld/bag> { <' . self::iri() . '> ex:tags "a" } }');
		$insert = $this->map(update: 'INSERT DATA { GRAPH <' . self::BASE . '/api/ld/bag> { <' . self::iri() . '> ex:tags "c" } }');

		$this->assertSame(expected: ['tags' => ['b']], actual: $delete[0]->applyTo(data: ['tags' => ['a', 'b']]));
		$this->assertSame(expected: ['tags' => ['a', 'b', 'c']], actual: $insert[0]->applyTo(data: ['tags' => ['a', 'b']]));
	}//end testListValuesAreAppendedAndRemoved()

	/**
	 * A deleted scalar becomes null only when it holds the value.
	 *
	 * @return void
	 */
	public function testDeletedScalarIsClearedOnlyWhenItMatches(): void {
		$this->existing['bag/pand/' . self::UUID] = true;
		$patches = $this->map(update: 'DELETE DATA { GRAPH <' . self::BASE . '/api/ld/bag> { <' . self::iri() . '> ggm:bouwjaar 1950 } }');

		$this->assertSame(expected: ['bouwjaar' => null], actual: $patches[0]->applyTo(data: ['bouwjaar' => 1950]));
		$this->assertSame(expected: ['bouwjaar' => 1951], actual: $patches[0]->applyTo(data: ['bouwjaar' => 1951]));
	}//end testDeletedScalarIsClearedOnlyWhenItMatches()

	/**
	 * Scenario: Insert without a graph.
	 *
	 * @return void
	 */
	public function testInsertWithoutAGraphIsRefused(): void {
		$this->assertRefused(code: 'graph_required', iri: self::iri(), update: 'INSERT DATA { <' . self::iri() . '> ex:p "x" }');
	}//end testInsertWithoutAGraphIsRefused()

	/**
	 * A graph that is not a register IRI is refused.
	 *
	 * @return void
	 */
	public function testGraphThatIsNotARegisterIsRefused(): void {
		$this->assertRefused(code: 'graph_required', iri: 'https://elsewhere.example/g', update: 'INSERT DATA { GRAPH <https://elsewhere.example/g> { <' . self::iri() . '> ggm:bouwjaar 1 } }');
	}//end testGraphThatIsNotARegisterIsRefused()

	/**
	 * Scenario: Type change refused.
	 *
	 * @return void
	 */
	public function testTypeChangeIsRefused(): void {
		$this->existing['bag/pand/' . self::UUID] = true;
		$this->assertRefused(code: 'type_change_refused', iri: self::iri(), update: 'INSERT DATA { GRAPH <' . self::BASE . '/api/ld/bag> { <' . self::iri() . '> a ggm:Adres } }');
	}//end testTypeChangeIsRefused()

	/**
	 * Scenario: Metadata is read-only.
	 *
	 * @return void
	 */
	public function testMetadataIsReadOnly(): void {
		$this->existing['bag/pand/' . self::UUID] = true;
		$this->assertRefused(
			code: 'metadata_readonly',
			iri: self::iri(),
			update: 'INSERT DATA { GRAPH <' . self::BASE . '/api/ld/bag> { <' . self::iri() . '> or:created "2020-01-01T00:00:00Z"^^<http://www.w3.org/2001/XMLSchema#dateTime> } }'
		);
	}//end testMetadataIsReadOnly()

	/**
	 * Unknown predicates, foreign and cross-graph subjects, wrong datatypes and untyped blank nodes are refused.
	 *
	 * @return void
	 */
	public function testUnmappableTriplesAreRefused(): void {
		$this->existing['bag/pand/' . self::UUID] = true;
		$graph = 'INSERT DATA { GRAPH <' . self::BASE . '/api/ld/bag> { ';
		$this->assertRefused(code: 'unknown_predicate', iri: self::iri(), update: $graph . '<' . self::iri() . '> ggm:onbekend 1 } }');
		$this->assertRefused(code: 'datatype_mismatch', iri: self::iri(), update: $graph . '<' . self::iri() . '> ggm:bouwjaar "oud" } }');
		$this->assertRefused(code: 'foreign_subject', iri: 'https://elsewhere.example/x', update: $graph . '<https://elsewhere.example/x> ggm:bouwjaar 1 } }');
		$this->assertRefused(code: 'cross_graph_subject', iri: self::iri(register: 'brk'), update: $graph . '<' . self::iri(register: 'brk') . '> ggm:bouwjaar 1 } }');
		$this->assertRefused(code: 'schema_not_in_register', iri: self::iri(schema: 'perceel'), update: $graph . '<' . self::iri(schema: 'perceel') . '> ggm:bouwjaar 1 } }');
		$this->assertRefused(code: 'type_required', iri: '_:x', update: $graph . '_:x ggm:bouwjaar 1 } }');
		$this->assertRefused(code: 'foreign_subject', iri: 'https://elsewhere.example/x', update: 'DELETE DATA { GRAPH <' . self::BASE . '/api/ld/bag> { <https://elsewhere.example/x> ggm:bouwjaar 1 } }');
		$this->assertRefused(code: 'schema_not_in_register', iri: '_:x', update: $graph . '_:x a ggm:Adres } }');
	}//end testUnmappableTriplesAreRefused()

	/**
	 * A blank node in DELETE DATA never reaches the mapper: the parser refuses it, as SPARQL 1.1 does.
	 *
	 * @return void
	 */
	public function testABlankNodeInDeleteDataIsASyntaxError(): void {
		$this->expectException(SparqlSyntaxException::class);
		$this->expectExceptionMessage('no blank node here');
		$this->map(update: 'DELETE DATA { GRAPH <' . self::BASE . '/api/ld/bag> { _:x ggm:bouwjaar 1 } }');
	}//end testABlankNodeInDeleteDataIsASyntaxError()

	/**
	 * Deleting from an object that does not exist is refused.
	 *
	 * @return void
	 */
	public function testDeleteFromAMissingObjectIsRefused(): void {
		$this->assertRefused(code: 'foreign_subject', iri: self::iri(), update: 'DELETE DATA { GRAPH <' . self::BASE . '/api/ld/bag> { <' . self::iri() . '> ggm:bouwjaar 1 } }');
	}//end testDeleteFromAMissingObjectIsRefused()

	/**
	 * More than 500 objects in one request are refused.
	 *
	 * @return void
	 */
	public function testMoreThanFiveHundredObjectsAreRefused(): void {
		$triples = '';
		for ($i = 0; $i <= GraphToObjectMapper::MAX_OBJECTS; $i++) {
			$triples .= '_:n' . $i . ' a ggm:Pand . ';
		}

		$this->assertRefused(code: 'too_many_objects', iri: self::BASE . '/api/ld/bag', update: 'INSERT DATA { GRAPH <' . self::BASE . '/api/ld/bag> { ' . $triples . '} }');
	}//end testMoreThanFiveHundredObjectsAreRefused()
}//end class
