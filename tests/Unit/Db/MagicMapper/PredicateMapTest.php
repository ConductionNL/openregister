<?php

/**
 * Unit tests for the SPARQL predicate map.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use DateTime;
use OCA\OpenRegister\Db\MagicMapper\PredicateMap;
use OCA\OpenRegister\Db\MagicMapper\PredicateMapBuilder;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\JsonLd\JsonLdContextService;
use OCA\OpenRegister\Service\PropertyAccessRequest;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyRbacHandlerInterface;
use OCA\OpenRegister\Service\SchemaProperty;
use OCP\IURLGenerator;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.1
 */
class PredicateMapTest extends TestCase {
	private const CTX = 'https://nc.test/api/contexts/personen/persoon';

	private PropertyRbacHandlerInterface&MockObject $access;
	private PredicateMapBuilder $builder;
	private Register $register;

	/**
	 * Properties the caller may never read, and properties whose rule depends on the row.
	 *
	 * @var array{never: array<int, string>, byRow: array<int, string>}
	 */
	private array $hidden = ['never' => [], 'byRow' => []];

	protected function setUp(): void {
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRouteAbsolute')->willReturnCallback(
			static fn (string $route, array $p = []): string => $route === 'openregister.contexts.schema'
				? 'https://nc.test/api/contexts/' . $p['register'] . '/' . $p['schema']
				: 'https://nc.test/' . $route
		);

		$this->access = $this->createMock(PropertyRbacHandlerInterface::class);
		$this->access->method('couldReadProperty')->willReturnCallback(
			fn (Schema $schema, string $property): bool => in_array($property, $this->hidden['never'], true) === false
		);
		$this->access->method('canReadProperty')->willReturnCallback(
			fn (SchemaProperty $property, PropertyAccessRequest $request): bool => in_array($property->name, [...$this->hidden['never'], ...$this->hidden['byRow']], true) === false
		);

		$this->builder = new PredicateMapBuilder(new JsonLdContextService($urls), $this->access);

		$this->register = new Register();
		$this->register->setId(3);
		$this->register->setSlug('personen');
	}

	private function schema(array $properties, array $jsonld = []): Schema {
		$schema = new Schema();
		$schema->setId(1);
		$schema->setSlug('persoon');
		$schema->setProperties($properties);
		$schema->setUpdated(new DateTime('2026-02-02T00:00:00+00:00'));
		if ($jsonld !== []) {
			$schema->setConfiguration(['jsonld' => $jsonld]);
		}

		return $schema;
	}

	private function mapFor(Schema $schema): PredicateMap {
		return $this->builder->forSchema($this->register, $schema);
	}

	/**
	 * A Schema.org mapped property maps to its column and back.
	 */
	public function testSchemaOrgMappedProperty(): void {
		$map = $this->mapFor(
			$this->schema(
				['name' => ['type' => 'string']],
				['type' => 'https://schema.org/Person', 'properties' => ['name' => 'https://schema.org/name']]
			)
		);

		$this->assertSame('name', $map->column('https://schema.org/name'));
		$this->assertSame('https://schema.org/name', $map->predicate('name'));
		$this->assertSame('https://schema.org/Person', $map->typeIri());
	}

	/**
	 * No predicate maps to the owner, the groups or the authorization, not even a property named like them.
	 */
	public function testOwnerHasNoPredicate(): void {
		$map = $this->mapFor(
			$this->schema(['name' => ['type' => 'string'], '_owner' => ['type' => 'string'], '_groups' => ['type' => 'array']])
		);

		foreach (['_owner', '_groups', '_authorization'] as $column) {
			$this->assertNull($map->predicate($column));
			$this->assertNotContains($column, $map->all());
		}
	}

	/**
	 * An unmapped property uses its fragment term; the type falls back to the slug term; columns are snake case.
	 */
	public function testUnmappedPropertyUsesTheContextFragmentTerm(): void {
		$map = $this->mapFor($this->schema(['birthDate' => ['type' => 'string', 'format' => 'date']]));

		$this->assertSame('birth_date', $map->column(self::CTX . '#birthDate'));
		$this->assertSame(self::CTX . '#persoon', $map->typeIri());
	}

	/**
	 * The metadata allowlist maps to the metadata columns; nothing else of the metadata does.
	 */
	public function testMetadataAllowlist(): void {
		$map = $this->mapFor($this->schema([]));

		$this->assertSame('_register', $map->column(JsonLdContextService::OR_NAMESPACE . 'register'));
		$this->assertSame('_uuid', $map->column(JsonLdContextService::OR_NAMESPACE . 'urn'));
		$this->assertSame('_updated', $map->column(JsonLdContextService::OR_NAMESPACE . 'updated'));
		$this->assertNull($map->column(JsonLdContextService::OR_NAMESPACE . 'owner'));
		$this->assertNull($map->column(JsonLdContextService::OR_NAMESPACE . 'groups'));
		$this->assertCount(8, $map->all());
	}

	/**
	 * Encrypted, write-only and opted-out properties have no predicate.
	 */
	public function testExcludedPropertiesHaveNoPredicate(): void {
		$map = $this->mapFor(
			$this->schema(
				[
					'name' => ['type' => 'string'],
					'bsn' => ['type' => 'string', 'x-openregister-encrypted' => true],
					'password' => ['type' => 'string', 'writeOnly' => true],
					'notes' => ['type' => 'string', 'x-openregister-sparql' => false],
				]
			)
		);

		$this->assertSame('name', $map->column(self::CTX . '#name'));
		foreach (['bsn', 'password', 'notes'] as $column) {
			$this->assertNull($map->predicate($column), $column . ' must have no predicate');
		}
	}

	/**
	 * A property the caller may not read has no predicate, and neither has one whose rule depends on the row.
	 *
	 * @spec openspec/changes/sparql-endpoint/specs/sparql-access-control/spec.md#requirement-hidden-properties-must-have-no-predicate-for-the-caller-req-sac-002
	 */
	public function testHiddenPropertiesHaveNoPredicateForTheCaller(): void {
		$this->hidden = ['never' => ['salaris'], 'byRow' => ['afdeling']];
		$schema = $this->schema(['name' => ['type' => 'string'], 'salaris' => ['type' => 'number'], 'afdeling' => ['type' => 'string']]);

		$map = $this->mapFor($schema);
		$this->assertSame('https://nc.test/api/contexts/personen/persoon#name', $map->predicate('name'));
		$this->assertNull($map->predicate('salaris'));
		$this->assertNull($map->predicate('afdeling'));

		// Another caller, same request: the cached map is narrowed again, not reused narrowed.
		$this->hidden = ['never' => [], 'byRow' => []];
		$this->assertSame(self::CTX . '#salaris', $this->mapFor($schema)->predicate('salaris'));
	}
}
