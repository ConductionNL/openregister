<?php

/**
 * Unit tests for JsonLdSerializer.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\JsonLd
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\JsonLd;

use DateTime;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\JsonLd\JsonLdContextService;
use OCA\OpenRegister\Service\JsonLd\JsonLdSerializer;
use OCA\OpenRegister\Service\JsonLd\RelatedDocumentIris;
use OCP\IRequest;
use OCP\IURLGenerator;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class JsonLdSerializerTest extends TestCase {
	private IURLGenerator&MockObject $urlGenerator;
	private JsonLdSerializer $serializer;
	private Register $register;
	private Schema $schema;

	protected function setUp(): void {
		$this->urlGenerator = $this->createMock(IURLGenerator::class);
		$this->urlGenerator->method('linkToRouteAbsolute')->willReturnCallback(
			function (string $route, array $params = []): string {
				if ($route === 'openregister.contexts.schema') {
					return 'https://nc.test/api/contexts/' . $params['register'] . '/' . $params['schema'];
				}

				if ($route === 'openregister.objects.show') {
					return 'https://nc.test/api/objects/' . $params['register'] . '/' . $params['schema'] . '/' . $params['id'];
				}

				return 'https://nc.test/' . $route;
			}
		);

		$contextService = new JsonLdContextService($this->urlGenerator);
		$this->serializer = new JsonLdSerializer($contextService, $this->urlGenerator);

		$this->register = new Register();
		$this->register->setSlug('personen');

		$this->schema = new Schema();
		$this->schema->setId(1);
		$this->schema->setSlug('persoon');
		$this->schema->setProperties(['name' => ['type' => 'string']]);
		$this->schema->setUpdated(new DateTime('2026-02-02T00:00:00+00:00'));
	}

	private function rendered(array $self, array $data = ['name' => 'Jansen']): array {
		return array_merge($data, ['@self' => $self]);
	}

	/**
	 * One object is two nodes: the thing `{doc}#this` with the data and `@type`,
	 * and the document `{doc}` with the record metadata and `or:urn`.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/json-ld-output/spec.md#requirement-id-must-be-the-objects-thing-iri-distinct-from-its-document-iri
	 */
	public function testThingAndDocumentNodes(): void {
		$uri = 'https://nc.example.org/index.php/apps/openregister/api/objects/personen/persoon/550e8400';
		$object = $this->rendered(
			[
				'id' => '550e8400',
				'uri' => $uri,
				'register' => 'personen',
				'schema' => 'persoon',
				'urn' => 'urn:nl:openregister:personen:persoon:550e8400',
			]
		);

		$doc = $this->serializer->serializeIn(
			renderedObject: $object,
			table: new RegisterSchema(register: $this->register, schema: $this->schema)
		);

		$this->assertSame('https://nc.test/api/contexts/personen/persoon', $doc['@context']);
		$this->assertCount(2, $doc['@graph']);
		[$thing, $record] = $doc['@graph'];

		$this->assertSame($uri . '#this', $thing['@id']);
		$this->assertSame('persoon', $thing['@type']);
		$this->assertSame('Jansen', $thing['name']);
		$this->assertSame(['@id' => $uri], $thing['foaf:isPrimaryTopicOf']);
		// The thing carries no record metadata.
		$this->assertSame([], array_values(array_filter(array_keys($thing), static fn (string $key): bool => str_starts_with($key, 'or:'))));

		$this->assertSame($uri, $record['@id']);
		$this->assertSame(['foaf:Document', 'or:ObjectDocument'], $record['@type']);
		$this->assertSame(['@id' => $uri . '#this'], $record['foaf:primaryTopic']);
		$this->assertSame('urn:nl:openregister:personen:persoon:550e8400', $record['or:urn']);
		$this->assertSame('personen', $record['or:register']);
		$this->assertSame('persoon', $record['or:schema']);
		$this->assertArrayNotHasKey('name', $record);
		// @self is lifted, never emitted; uri is exposed only as the document @id.
		$this->assertArrayNotHasKey('@self', $thing);
		$this->assertArrayNotHasKey('or:uri', $record);
	}

	/**
	 * Without a uri the document IRI is the show route, the thing IRI that plus `#this`.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/json-ld-output/spec.md#requirement-id-must-be-the-objects-thing-iri-distinct-from-its-document-iri
	 */
	public function testMissingUriFallsBackToShowRoute(): void {
		$object = $this->rendered(['id' => 'abc-123', 'uri' => '', 'register' => 'personen', 'schema' => 'persoon']);

		$doc = $this->serializer->serializeIn(
			renderedObject: $object,
			table: new RegisterSchema(register: $this->register, schema: $this->schema)
		);

		$this->assertSame('https://nc.test/api/objects/personen/persoon/abc-123#this', $doc['@graph'][0]['@id']);
		$this->assertSame('https://nc.test/api/objects/personen/persoon/abc-123', $doc['@graph'][1]['@id']);
	}

	/**
	 * A relation holding a local UUID renders as the related document URL plus `#this`;
	 * an absolute URL and an unresolved UUID stay as stored.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/json-ld-output/spec.md#requirement-id-must-be-the-objects-thing-iri-distinct-from-its-document-iri
	 */
	public function testRelationRendersThingIri(): void {
		$this->schema->setProperties(
			[
				'name' => ['type' => 'string'],
				'partner' => ['type' => 'string', '$ref' => 'persoon'],
				'children' => ['type' => 'array', 'items' => ['type' => 'string', '$ref' => 'persoon']],
				'homepage' => ['type' => 'string', '$ref' => 'persoon'],
				'note' => ['type' => 'string'],
			]
		);
		$related = $this->createMock(RelatedDocumentIris::class);
		$related->expects($this->once())->method('of')
			->with(['rel-1', 'rel-2', 'gone'])
			->willReturn(
				[
					'rel-1' => 'https://nc.test/api/objects/personen/persoon/rel-1',
					'rel-2' => 'https://nc.test/api/objects/personen/persoon/rel-2',
				]
			);
		$serializer = new JsonLdSerializer(new JsonLdContextService($this->urlGenerator), $this->urlGenerator, $related);

		$thing = $serializer->serializeIn(
			renderedObject: $this->rendered(
				['id' => 'x', 'register' => 'personen', 'schema' => 'persoon'],
				[
					'name' => 'Jansen',
					'partner' => 'rel-1',
					'children' => ['rel-2', 'gone'],
					'homepage' => 'https://elsewhere.example/p/1',
					'note' => 'rel-1',
				]
			),
			table: new RegisterSchema(register: $this->register, schema: $this->schema)
		)['@graph'][0];

		$this->assertSame('https://nc.test/api/objects/personen/persoon/rel-1#this', $thing['partner']);
		$this->assertSame(['https://nc.test/api/objects/personen/persoon/rel-2#this', 'gone'], $thing['children']);
		$this->assertSame('https://elsewhere.example/p/1', $thing['homepage']);
		// Not a relation property: left alone even when it looks like a uuid.
		$this->assertSame('rel-1', $thing['note']);
	}

	public function testAtPrefixedDataKeyIsEscaped(): void {
		$object = $this->rendered(
			['id' => 'x', 'register' => 'personen', 'schema' => 'persoon'],
			['name' => 'Jansen', '@weird' => 'value']
		);

		$thing = $this->serializer->serializeIn(
			renderedObject: $object,
			table: new RegisterSchema(register: $this->register, schema: $this->schema)
		)['@graph'][0];

		$this->assertArrayNotHasKey('@weird', $thing);
		$this->assertSame('value', $thing['or:raw#weird']);
	}

	public function testCollectionGraphShape(): void {
		$result = [
			'results' => [
				$this->rendered(['id' => 'a', 'uri' => 'https://nc.test/o/a', 'register' => 'personen', 'schema' => 'persoon'], ['name' => 'A']),
				$this->rendered(['id' => 'b', 'uri' => 'https://nc.test/o/b', 'register' => 'personen', 'schema' => 'persoon'], ['name' => 'B']),
			],
			'total' => 2,
			'page' => 1,
			'pages' => 1,
			'limit' => 20,
		];

		$doc = $this->serializer->serializeCollectionIn(
			paginatedResult: $result,
			table: new RegisterSchema(register: $this->register, schema: $this->schema)
		);

		$this->assertSame('https://nc.test/api/contexts/personen/persoon', $doc['@context']);
		$this->assertCount(4, $doc['@graph']);
		$this->assertSame('https://nc.test/o/a#this', $doc['@graph'][0]['@id']);
		$this->assertSame('https://nc.test/o/a', $doc['@graph'][1]['@id']);
		$this->assertSame(2, $doc['or:total']);
		$this->assertSame(1, $doc['or:page']);
		// Each node carries @id/@type but no repeated @context.
		$this->assertArrayNotHasKey('@context', $doc['@graph'][0]);
		$this->assertSame('persoon', $doc['@graph'][0]['@type']);
	}

	/**
	 * Three readable objects are one document: one @context, a thing and a document node each, or:total 3.
	 *
	 * @spec openspec/specs/json-ld-output/spec.md#requirement-collection-responses-must-serialize-as-a-graph-with-shared-context
	 */
	public function testThreeObjectsAreOneGraphOfThreeThings(): void {
		$results = [];
		foreach (['a', 'b', 'c'] as $id) {
			$results[] = $this->rendered(['id' => $id, 'uri' => 'https://nc.test/o/' . $id, 'register' => 'personen', 'schema' => 'persoon'], ['name' => strtoupper($id)]);
		}

		$doc = $this->serializer->serializeCollectionIn(
			paginatedResult: ['results' => $results, 'total' => 3, 'page' => 1, 'pages' => 1, 'limit' => 20],
			table: new RegisterSchema(register: $this->register, schema: $this->schema)
		);

		$this->assertSame('https://nc.test/api/contexts/personen/persoon', $doc['@context']);
		$this->assertSame(
			[
				['https://nc.test/o/a#this', 'persoon'], ['https://nc.test/o/a', ['foaf:Document', 'or:ObjectDocument']],
				['https://nc.test/o/b#this', 'persoon'], ['https://nc.test/o/b', ['foaf:Document', 'or:ObjectDocument']],
				['https://nc.test/o/c#this', 'persoon'], ['https://nc.test/o/c', ['foaf:Document', 'or:ObjectDocument']],
			],
			array_map(static fn (array $node): array => [$node['@id'], $node['@type']], $doc['@graph'])
		);
		foreach ($doc['@graph'] as $node) {
			$this->assertArrayNotHasKey('@context', $node);
		}

		$this->assertSame(3, $doc['or:total']);
	}

	public function testPaginatedNextLink(): void {
		$result = [
			'results' => [],
			'total' => 50,
			'page' => 1,
			'pages' => 3,
			'limit' => 20,
			'@self' => ['self' => 'https://nc.test/api/objects/personen/persoon?_limit=20'],
		];

		$doc = $this->serializer->serializeCollectionIn(
			paginatedResult: $result,
			table: new RegisterSchema(register: $this->register, schema: $this->schema)
		);

		$this->assertSame('https://nc.test/api/objects/personen/persoon?_limit=20&_page=2', $doc['or:next']);
	}

	public function testWantsJsonLdNegotiationMatrix(): void {
		$this->assertTrue($this->wantsFor('application/ld+json'));
		$this->assertFalse($this->wantsFor('application/json'));
		$this->assertFalse($this->wantsFor('*/*'));
		$this->assertFalse($this->wantsFor(''));
		// q-weighted: ld+json highest wins.
		$this->assertTrue($this->wantsFor('application/json;q=0.5, application/ld+json;q=0.9'));
		// q-weighted: json highest wins.
		$this->assertFalse($this->wantsFor('application/ld+json;q=0.4, application/json;q=0.8'));
		// Explicit type beats subtype wildcard at equal q.
		$this->assertTrue($this->wantsFor('application/ld+json, application/*'));
	}

	private function wantsFor(string $accept): bool {
		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturn($accept);
		return $this->serializer->wantsJsonLd($request);
	}
}
