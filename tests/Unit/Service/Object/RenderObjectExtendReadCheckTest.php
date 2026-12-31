<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\RenderRequest;
use OCA\OpenRegister\Service\Object\RenderPath;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Files\Db\FileMapper;
use OCA\OpenRegister\Db\TranslationMapper;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Service\LanguageService;
use OCA\OpenRegister\Service\Object\CacheHandler;
use OCA\OpenRegister\Service\Object\SaveObject\ComputedFieldHandler;
use OCA\OpenRegister\Service\Object\LinkedEntityEnricher;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\Object\RenderObject;
use OCA\OpenRegister\Service\Object\TranslationHandler;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\Relation\LinkExposure;
use OCA\OpenRegister\Service\SystemOperationContext;
use OCA\OpenRegister\Service\TranslationStatusService;
use OCA\OpenRegister\Service\UrnService;
use OCP\SystemTag\ISystemTagManager;
use OCP\SystemTag\ISystemTagObjectMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use ReflectionProperty;
use RuntimeException;

/**
 * An extend shows only the objects the caller may read.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\RenderObject::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\ExtendTargetReads::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Formats\UuidFormat::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ArchivalDecisionResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\UnestablishedValues::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseObjectHooks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseRelationCache::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseRelationPreload::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseRenderSupport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseSchemaLookups::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitReveal::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\LinkExposure::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\RelationAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\RelationTypeResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RenderSelection::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ArchivalDecisionSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ArchivalText::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\EntityRead::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ExtendDotRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RecordAnnotations::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RecurrenceOccurrences::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderDerivations::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderEnrichers::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderFileSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderMappers::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderPath::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderPreloads::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderReadExtensions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderRuntime::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderStores::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderTranslations::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\TranslationScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\DescribeRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\RelationValueReader::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\MagicMappingOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\SchemaDeclarationValidators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\UniqueConstraintEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionAsk::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\RelationPropertyShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\LanguageMetaSubject::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaHydrateInput::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaPropertyFlags::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\ConfidentialityReading::class)]
class RenderObjectExtendReadCheckTest extends TestCase {
	private const PARENT = '11111111-1111-4111-8111-111111111111';
	private const OPEN = '22222222-2222-4222-8222-222222222222';
	private const CLOSED = '33333333-3333-4333-8333-333333333333';
	private const FOREIGN = '44444444-4444-4444-8444-444444444444';

	/** @var MagicMapper&MockObject */
	private MagicMapper $mapper;

	/** @var PermissionHandlerInterface&MockObject */
	private PermissionHandlerInterface $permissions;

	/** @var CacheHandler&MockObject */
	private CacheHandler $cache;

	protected function setUp(): void {
		parent::setUp();
		$this->mapper = $this->createMock(MagicMapper::class);
		$this->mapper->method('filterReadableUuids')->willReturnCallback(
			static fn (int $registerId, int $schemaId, array $uuids): array => array_values(array_intersect($uuids, [self::OPEN]))
		);
		$this->permissions = $this->createMock(PermissionHandlerInterface::class);
		$this->permissions->method('hasPermission')->willReturnCallback(PermissionAskArgs::spread(
			static fn (Schema $schema, string $action, ?string $userId, ?string $owner, bool $rbac, ?ObjectEntity $object): bool
				=> $object?->getUuid() !== self::CLOSED
		));
		$this->cache = $this->createMock(CacheHandler::class);
		$this->cache->method('preloadObjects')->willReturnCallback(
			fn (array $identifiers): array => array_map(fn (string $uuid): ObjectEntity => $this->target($uuid), array_values($identifiers))
		);
		$this->cache->method('getObject')->willReturnCallback(fn (string $uuid): ObjectEntity => $this->target($uuid));
	}

	/**
	 * An object with a UUID and data, in the child schema unless told otherwise.
	 *
	 * @param string $uuid The UUID.
	 * @param array  $data The object data.
	 *
	 * @return ObjectEntity
	 */
	private function target(string $uuid, array $data = ['name' => 'target']): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setRegister('1');
		$object->setSchema('2');
		$object->setObject($data);

		return $object;
	}

	/**
	 * A parent that references the given objects, one by one and in a list.
	 *
	 * @param string   $single The single reference.
	 * @param string[] $list   The list of references.
	 *
	 * @return ObjectEntity
	 */
	private function parent(string $single, array $list): ObjectEntity {
		$object = $this->target(self::PARENT, ['one' => $single, 'many' => $list]);
		$object->setSchema('1');

		return $object;
	}

	/**
	 * A renderer over the mocks of this test.
	 *
	 * @param string[] $exposes The properties the link at `one` exposes, if it declares any.
	 *
	 * @return RenderObject
	 */
	private function renderer(?array $exposes = null): RenderObject {
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('find')->willReturnCallback(
			static function ($id) use ($exposes): Schema {
				$schema = new Schema();
				(new ReflectionProperty(Schema::class, 'id'))->setValue($schema, (int)$id);
				$schema->setProperties(
					[
						'secret' => ['type' => 'string', 'writeOnly' => true],
						'one' => ['$ref' => '#/components/schemas/far', 'x-openregister-relation' => ['type' => 'gerelateerd']],
					]
				);
				if ($exposes !== null) {
					$schema->setConfiguration(
						['x-openregister-relation-types' => [['key' => 'gerelateerd', 'label' => 'related to', LinkExposure::KEY => $exposes]]]
					);
				}

				return $schema;
			}
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id): object {
				if ($id === PermissionHandlerInterface::class) {
					return $this->permissions;
				}

				throw new RuntimeException('not wired: ' . $id);
			}
		);

		$properties = $this->createMock(PropertyRbacHandler::class);
		$properties->method('stripWriteOnlyProperties')->willReturnCallback(
			static fn (Schema $schema, array $object): array => array_diff_key($object, ['secret' => true])
		);

		$translations = $this->createMock(TranslationHandler::class);
		$translations->method('resolveTranslationsForRender')->willReturnArgument(0);

		$dependencies = [
			'fileMapper' => $this->createMock(FileMapper::class),
			'objectEntityMapper' => $this->mapper,
			'registerMapper' => $this->createMock(RegisterMapper::class),
			'schemaMapper' => $schemas,
			'systemTagManager' => $this->createMock(ISystemTagManager::class),
			'systemTagMapper' => $this->createMock(ISystemTagObjectMapper::class),
			'cacheHandler' => $this->createMock(CacheHandler::class),
			'objectCacheService' => $this->cache,
			'propertyRbacHandler' => $properties,
			'logger' => new NullLogger(),
			'fileService' => $this->createMock(FileService::class),
			'computedFieldHandler' => $this->createMock(ComputedFieldHandler::class),
			'translationHandler' => $translations,
			'linkedEntityEnricher' => $this->createMock(LinkedEntityEnricher::class),
			'calculationEvaluator' => $this->createMock(CalculationEvaluator::class),
			'urnService' => $this->createMock(UrnService::class),
			'translationStatus' => $this->createMock(TranslationStatusService::class),
			'translationMapper' => $this->createMock(TranslationMapper::class),
			'languageService' => $this->createMock(LanguageService::class),
			'container' => $container,
		];

return new RenderObject(
			stores: new \OCA\OpenRegister\Service\Object\RenderStores(
				mappers: new \OCA\OpenRegister\Service\Object\RenderMappers(
					catalog: new \OCA\OpenRegister\Db\SchemaCatalog(registers: $dependencies['registerMapper'], schemas: $dependencies['schemaMapper'], tables: $dependencies['objectEntityMapper']),
					objectCacheService: $dependencies['objectCacheService']
				),
				files: new \OCA\OpenRegister\Service\Object\RenderFileSources(
					fileMapper: $dependencies['fileMapper'],
					fileService: $dependencies['fileService'],
					systemTagManager: $dependencies['systemTagManager'],
					systemTagMapper: $dependencies['systemTagMapper']
				)
			),
			enrichers: new \OCA\OpenRegister\Service\Object\RenderEnrichers(
				translations: new \OCA\OpenRegister\Service\Object\RenderTranslations(
					translationHandler: $dependencies['translationHandler'],
					translationStatus: $dependencies['translationStatus'],
					translationMapper: $dependencies['translationMapper'],
					languageService: $dependencies['languageService']
				),
				derivations: new \OCA\OpenRegister\Service\Object\RenderDerivations(
					computedFieldHandler: $dependencies['computedFieldHandler'],
					calculationEvaluator: $dependencies['calculationEvaluator'],
					linkedEntityEnricher: $dependencies['linkedEntityEnricher'],
					urnService: $dependencies['urnService']
				)
			),
			runtime: new \OCA\OpenRegister\Service\Object\RenderRuntime(
				logger: $dependencies['logger'],
				extensions: new \OCA\OpenRegister\Service\Object\RenderReadExtensions(),
				container: $dependencies['container']
			),
			propertyRbacHandler: $dependencies['propertyRbacHandler']
		);
	}

	/**
	 * Whether a rendered reference came back as the object rather than the identifier.
	 *
	 * @param mixed $value The rendered value.
	 *
	 * @return bool
	 */
	private static function extended(mixed $value): bool {
		return is_array($value) === true;
	}

	public function testASingleReadKeepsTheIdentifierOfWhatTheCallerMayNotRead(): void {
		$renderer = $this->renderer();
		$data = $renderer->render(entity: $this->parent(self::CLOSED, [self::OPEN, self::CLOSED]), request: RenderRequest::nested(extend: ['one', 'many'], path: new RenderPath(depth: 0, visitedIds: [])))->getObject();

		$this->assertSame(self::CLOSED, $data['one']);
		$this->assertTrue(self::extended($data['many'][0]));
		$this->assertSame(self::CLOSED, $data['many'][1]);
		$this->assertArrayNotHasKey(self::CLOSED, $renderer->getObjectsCache());
		$this->assertArrayHasKey(self::OPEN, $renderer->getObjectsCache());
	}

	public function testAPageKeepsTheIdentifierOfWhatTheCallerMayNotRead(): void {
		$renderer = $this->renderer();
		$page = $renderer->renderRows(entities: [$this->parent(self::CLOSED, [self::OPEN, self::CLOSED])], selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: ['one', 'many']));

		$data = $page[0]->getObject();
		$this->assertSame(self::CLOSED, $data['one']);
		$this->assertTrue(self::extended($data['many'][0]));
		$this->assertSame(self::CLOSED, $data['many'][1]);
		$this->assertArrayNotHasKey(self::CLOSED, $renderer->getObjectsCache());
	}

	public function testAnObjectInTheCacheHandlerIsCheckedToo(): void {
		$this->cache = $this->createMock(CacheHandler::class);
		$this->cache->method('preloadObjects')->willReturn([]);
		$this->cache->method('getObject')->willReturnCallback(fn (string $uuid): ObjectEntity => $this->target($uuid));
		$renderer = $this->renderer();

		$data = $renderer->render(entity: $this->parent(self::CLOSED, [self::OPEN]), request: RenderRequest::nested(extend: ['one', 'many'], path: new RenderPath(depth: 0, visitedIds: [])))->getObject();

		$this->assertSame(self::CLOSED, $data['one']);
		$this->assertTrue(self::extended($data['many'][0]));
		$this->assertArrayNotHasKey(self::CLOSED, $renderer->getObjectsCache());
	}

	public function testARefusedReferenceIsAskedOnce(): void {
		$this->cache = $this->createMock(CacheHandler::class);
		$this->cache->method('preloadObjects')->willReturn([]);
		$this->cache->method('getObject')->willReturnCallback(fn (string $uuid): ObjectEntity => $this->target($uuid));
		$this->mapper = $this->createMock(MagicMapper::class);
		$this->mapper->expects($this->once())->method('filterReadableUuids')->willReturn([]);

		$data = $this->renderer()->render(entity: $this->parent(self::CLOSED, [self::CLOSED]), request: RenderRequest::nested(extend: ['one', 'many'], path: new RenderPath(depth: 0, visitedIds: [])))->getObject();

		$this->assertSame(self::CLOSED, $data['one']);
	}

	public function testAReferenceRefusedUnderOneRuleIsAskedAgainUnderAnother(): void {
		$this->cache = $this->createMock(CacheHandler::class);
		$this->cache->method('preloadObjects')->willReturn([]);
		$this->cache->method('getObject')->willReturnCallback(fn (string $uuid): ObjectEntity => $this->target($uuid));
		$renderer = $this->renderer();
		$renderer->render(entity: $this->parent(self::CLOSED, []), request: RenderRequest::nested(extend: ['one'], path: new RenderPath(depth: 0, visitedIds: [])));

		$data = $renderer->render(entity: $this->parent(self::CLOSED, []), request: RenderRequest::nested(extend: ['one'], path: new RenderPath(depth: 0, visitedIds: [])), _rbac: false)->getObject();

		$this->assertTrue(self::extended($data['one']));
	}

	public function testATrustedReadKeepsEveryObject(): void {
		$renderer = $this->renderer();
		$data = $renderer->render(entity: $this->parent(self::CLOSED, [self::CLOSED]), request: RenderRequest::nested(extend: ['one', 'many'], path: new RenderPath(depth: 0, visitedIds: [])), _rbac: false)->getObject();

		$this->assertTrue(self::extended($data['one']));
		$this->assertTrue(self::extended($data['many'][0]));
		$this->assertArrayHasKey(self::CLOSED, $renderer->getObjectsCache());
	}

	public function testATrustedReadKeepsItsRuleThroughANestedExtend(): void {
		$nested = $this->target(self::OPEN, ['deep' => self::CLOSED]);
		$this->cache = $this->createMock(CacheHandler::class);
		$this->cache->method('preloadObjects')->willReturnCallback(
			fn (array $identifiers): array => in_array(self::CLOSED, $identifiers, true) ? [$this->target(self::CLOSED)] : [$nested]
		);

		$data = $this->renderer()->render(entity: $this->parent(self::OPEN, []), request: RenderRequest::nested(extend: ['one', 'one.deep'], path: new RenderPath(depth: 0, visitedIds: [])), _rbac: false)->getObject();

		$this->assertTrue(self::extended($data['one']['deep']));
	}

	public function testATrustedReadDoesNotFeedALaterUserRead(): void {
		$renderer = $this->renderer();
		$renderer->render(entity: $this->parent(self::CLOSED, []), request: RenderRequest::nested(extend: ['one'], path: new RenderPath(depth: 0, visitedIds: [])), _rbac: false);

		$data = $renderer->render(entity: $this->parent(self::CLOSED, []), request: RenderRequest::nested(extend: ['one'], path: new RenderPath(depth: 0, visitedIds: [])))->getObject();

		$this->assertSame(self::CLOSED, $data['one']);
		$this->assertArrayNotHasKey(self::CLOSED, $renderer->getObjectsCache());
	}

	public function testARenderAcrossOrganisationsAnswersToTheObjectRule(): void {
		$renderer = $this->renderer();
		$page = $renderer->renderRows(entities: [$this->parent(self::FOREIGN, [self::CLOSED])], selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: ['one', 'many']), _multitenancy: false);

		$data = $page[0]->getObject();
		$this->assertTrue(self::extended($data['one']));
		$this->assertSame(self::CLOSED, $data['many'][0]);
	}

	public function testAnotherOrganisationsObjectStaysOutUnderTheOrganisationFilter(): void {
		$data = $this->renderer()->render(entity: $this->parent(self::FOREIGN, []), request: RenderRequest::nested(extend: ['one'], path: new RenderPath(depth: 0, visitedIds: [])))->getObject();

		$this->assertSame(self::FOREIGN, $data['one']);
	}

	public function testASystemOperationKeepsEveryObject(): void {
		$data = (new SystemOperationContext())->run(
			fn (): array => $this->renderer()->render(entity: $this->parent(self::CLOSED, []), request: RenderRequest::nested(extend: ['one'], path: new RenderPath(depth: 0, visitedIds: [])))->getObject()
		);

		$this->assertTrue(self::extended($data['one']));
	}

	public function testALinkThatDeclaresAnExposureShowsNothingToAReaderWithoutTheReadRight(): void {
		$this->cache = $this->createMock(CacheHandler::class);
		$this->cache->method('preloadObjects')->willReturnCallback(
			fn (): array => [$this->target(self::CLOSED, ['status' => 'open', 'note' => 'private'])]
		);
		$renderer = $this->renderer(['status']);

		$data = $renderer->render(entity: $this->parent(self::CLOSED, [self::CLOSED]), request: RenderRequest::nested(extend: ['one', 'many'], path: new RenderPath(depth: 0, visitedIds: [])))->getObject();

		$this->assertSame(self::CLOSED, $data['one']);
		$this->assertSame(self::CLOSED, $data['many'][0]);
		$this->assertArrayNotHasKey(self::CLOSED, $renderer->getObjectsCache());
	}

	public function testAPageThroughALinkThatDeclaresAnExposureShowsNothingToAReaderWithoutTheReadRight(): void {
		$renderer = $this->renderer(['name']);

		$page = $renderer->renderRows(entities: [$this->parent(self::CLOSED, [])], selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: ['one']));

		$this->assertSame(self::CLOSED, $page[0]->getObject()['one']);
	}

	public function testAnotherOrganisationsObjectThroughALinkThatDeclaresAnExposureStaysAnIdentifier(): void {
		$renderer = $this->renderer(['name']);

		$data = $renderer->render(entity: $this->parent(self::FOREIGN, []), request: RenderRequest::nested(extend: ['one'], path: new RenderPath(depth: 0, visitedIds: [])))->getObject();

		$this->assertSame(self::FOREIGN, $data['one']);
	}

	public function testALinkThatDeclaresAnExposureNarrowsWhatAReaderWithTheReadRightSees(): void {
		$this->cache = $this->createMock(CacheHandler::class);
		$this->cache->method('preloadObjects')->willReturnCallback(fn (): array => [$this->named('private name')]);
		$renderer = $this->renderer(['status']);

		$far = $renderer->render(entity: $this->parent(self::OPEN, []), request: RenderRequest::nested(extend: ['one'], path: new RenderPath(depth: 0, visitedIds: [])))->getObject()['one'];

		$this->assertSame('open', $far['status']);
		$this->assertSame(LinkExposure::WITHHELD, $far['naam']);
		$this->assertSame(self::OPEN, $far['@self']['id']);
		$this->assertArrayNotHasKey('name', $far['@self']);
		$this->assertStringNotContainsString('private name', (string)json_encode($far));
	}

	public function testAReaderWithTheReadRightFindsTheFullTargetInSelfObjects(): void {
		$this->cache = $this->createMock(CacheHandler::class);
		$this->cache->method('preloadObjects')->willReturnCallback(fn (): array => [$this->named('private name')]);
		$renderer = $this->renderer(['status']);

		$renderer->render(entity: $this->parent(self::OPEN, []), request: RenderRequest::nested(extend: ['one'], path: new RenderPath(depth: 0, visitedIds: [])));

		$this->assertSame('private name', $renderer->getObjectsCache()[self::OPEN]['naam']);
	}

	public function testAnExposedNameStaysInTheEnvelope(): void {
		$this->cache = $this->createMock(CacheHandler::class);
		$this->cache->method('preloadObjects')->willReturnCallback(fn (): array => [$this->named('public name')]);
		$renderer = $this->renderer(['naam']);

		$far = $renderer->render(entity: $this->parent(self::OPEN, []), request: RenderRequest::nested(extend: ['one'], path: new RenderPath(depth: 0, visitedIds: [])))->getObject()['one'];

		$this->assertSame('public name', $far['@self']['name']);
	}

	/**
	 * A readable target whose `@self.name` is filled from its `naam` property.
	 *
	 * @param string $name The name.
	 *
	 * @return ObjectEntity
	 */
	private function named(string $name): ObjectEntity {
		$object = $this->target(self::OPEN, ['status' => 'open', 'naam' => $name]);
		$object->setName($name);

		return $object;
	}

	/**
	 * What `@self.objects` holds for a target carrying a write-only value.
	 *
	 * @param array $extend The extend list.
	 *
	 * @return array The target as `@self.objects` gives it.
	 */
	private function selfObjectUnder(array $extend): array {
		$this->cache = $this->createMock(CacheHandler::class);
		$this->cache->method('preloadObjects')->willReturnCallback(
			fn (): array => [$this->target(self::OPEN, ['name' => 'target', 'secret' => 'hidden'])]
		);
		$renderer = $this->renderer();
		$renderer->render(entity: $this->parent(self::OPEN, []), request: RenderRequest::nested(extend: $extend, path: new RenderPath(depth: 0, visitedIds: [])));

		return $renderer->getObjectsCache()[self::OPEN];
	}

	public function testAnExtendedObjectInSelfObjectsHasNoWriteOnlyValue(): void {
		$object = $this->selfObjectUnder(['one']);

		$this->assertSame('target', $object['name']);
		$this->assertArrayNotHasKey('secret', $object);
	}

	public function testAnObjectThatWasOnlyLoadedIsRenderedForSelfObjects(): void {
		$object = $this->selfObjectUnder(['one.deep']);

		$this->assertSame('target', $object['name']);
		$this->assertArrayNotHasKey('secret', $object);
	}

	public function testARenderedObjectIsNotRenderedAgainForSelfObjects(): void {
		$this->cache = $this->createMock(CacheHandler::class);
		$this->cache->method('preloadObjects')->willReturnCallback(fn (): array => [$this->target(self::OPEN)]);
		$renderer = $this->renderer();
		$renderer->render(entity: $this->parent(self::OPEN, []), request: RenderRequest::nested(extend: ['one'], path: new RenderPath(depth: 0, visitedIds: [])));
		$probe = new ReflectionProperty(RenderObject::class, 'objectsCache');
		$cached = $probe->getValue($renderer)[self::OPEN];
		$cached->setObject(['secret' => 'a render would remove this']);

		$this->assertArrayHasKey('secret', $renderer->getObjectsCache()[self::OPEN]);
	}

	public function testEachTableIsAskedOnItsOwn(): void {
		$other = $this->target(self::OPEN);
		$other->setSchema('3');
		$asked = [];
		$this->mapper = $this->createMock(MagicMapper::class);
		$this->mapper->method('filterReadableUuids')->willReturnCallback(
			function (int $registerId, int $schemaId, array $uuids) use (&$asked): array {
				$asked[] = [$registerId, $schemaId, $uuids];

				return $uuids;
			}
		);
		$this->cache = $this->createMock(CacheHandler::class);
		$this->cache->method('preloadObjects')->willReturn([$this->target(self::CLOSED), $other]);

		$this->renderer()->renderRows(entities: [$this->parent(self::CLOSED, [self::OPEN])], selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: ['one', 'many']));

		$this->assertSame([[1, 2, [self::CLOSED]], [1, 3, [self::OPEN]]], array_slice($asked, 0, 2));
	}
}
