<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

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
use OCA\OpenRegister\Service\Object\RenderRequest;
use OCA\OpenRegister\Service\Object\RenderPath;
use OCA\OpenRegister\Service\Object\TranslationHandler;
use OCA\OpenRegister\Service\PropertyRbacHandler;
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
 * Inverse properties hold only the objects the caller may read.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\RenderObject::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RecordAnnotations::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RecurrenceOccurrences::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\VirtualCalculations::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseBatch::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseLookup::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ExtendTargetReads::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseRelationCache::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseRelationPreload::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseRelationRender::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseRenderSupport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseSchemaLookups::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseObjectHooks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseTarget::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Formats\UuidFormat::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ArchivalDecisionResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\UnestablishedValues::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitReveal::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\LinkExposure::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\RelationAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\RelationTypeResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RenderSelection::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ArchivalDecisionSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ArchivalText::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\EntityRead::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ExtendDotRequest::class)]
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
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\RelationBatchLookup::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaPropertyFlags::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\ConfidentialityReading::class)]
class RenderObjectInverseReadCheckTest extends TestCase {
	private const PARENT = '11111111-1111-4111-8111-111111111111';
	private const OPEN = '22222222-2222-4222-8222-222222222222';
	private const CLOSED = '33333333-3333-4333-8333-333333333333';

	/** @var MagicMapper&MockObject */
	private MagicMapper $mapper;

	/** @var PermissionHandlerInterface&MockObject */
	private PermissionHandlerInterface $permissions;

	protected function setUp(): void {
		parent::setUp();
		$this->mapper = $this->createMock(MagicMapper::class);
		$this->permissions = $this->createMock(PermissionHandlerInterface::class);
		$this->permissions->method('hasPermission')->willReturnCallback(PermissionAskArgs::spread(
			static function (Schema $schema, string $action, ?string $userId, ?string $owner, bool $rbac, ?ObjectEntity $object): bool {
				return $rbac === false || ($action === 'read' && $object?->getUuid() !== self::CLOSED);
			}
		));
	}

	/**
	 * A schema with an id and properties.
	 *
	 * @param int   $id         The schema id.
	 * @param array $properties The properties.
	 *
	 * @return Schema
	 */
	private function schema(int $id, array $properties = []): Schema {
		$schema = new Schema();
		(new ReflectionProperty(Schema::class, 'id'))->setValue($schema, $id);
		$schema->setProperties($properties);

		return $schema;
	}

	/**
	 * An object in the register.
	 *
	 * @param string $uuid   The UUID.
	 * @param string $schema The schema id.
	 * @param array  $data   The object data.
	 *
	 * @return ObjectEntity
	 */
	private function object(string $uuid, string $schema, array $data): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setRegister('1');
		$object->setSchema($schema);
		$object->setObject($data);

		return $object;
	}

	/**
	 * The two child objects that point at the parent.
	 *
	 * @return ObjectEntity[]
	 */
	private function children(): array {
		return [
			$this->object(self::OPEN, '2', ['parent' => self::PARENT, 'name' => 'open']),
			$this->object(self::CLOSED, '2', ['parent' => self::PARENT, 'name' => 'closed']),
		];
	}

	/**
	 * A renderer whose parent schema targets the child schema through $ref.
	 *
	 * @param string $ref The reference to the child schema.
	 *
	 * @return RenderObject
	 */
	private function renderer(string $ref = 'child'): RenderObject {
		$parent = $this->schema(1, ['children' => ['type' => 'array', 'items' => ['$ref' => $ref, 'inversedBy' => 'parent']]]);
		$child = $this->schema(2);
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('find')->willReturnCallback(
			static fn ($id): Schema => in_array((string)$id, ['1'], true) ? $parent : $child
		);
		$schemas->method('findAll')->willReturnCallback(
			static fn (...$args): array => ($args[2]['slug'] ?? null) === 'child' ? [$child] : []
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

		$translations = $this->createMock(TranslationHandler::class);
		$translations->method('resolveTranslationsForRender')->willReturnArgument(0);

		return new RenderObject(
			stores: new \OCA\OpenRegister\Service\Object\RenderStores(
				mappers: new \OCA\OpenRegister\Service\Object\RenderMappers(
					catalog: new \OCA\OpenRegister\Db\SchemaCatalog(registers: $this->createMock(RegisterMapper::class), schemas: $schemas, tables: $this->mapper),
					objectCacheService: $this->createMock(CacheHandler::class)
				),
				files: new \OCA\OpenRegister\Service\Object\RenderFileSources(
					fileMapper: $this->createMock(FileMapper::class),
					fileService: $this->createMock(FileService::class),
					systemTagManager: $this->createMock(ISystemTagManager::class),
					systemTagMapper: $this->createMock(ISystemTagObjectMapper::class)
				)
			),
			enrichers: new \OCA\OpenRegister\Service\Object\RenderEnrichers(
				translations: new \OCA\OpenRegister\Service\Object\RenderTranslations(
					translationHandler: $translations,
					translationStatus: $this->createMock(TranslationStatusService::class),
					translationMapper: $this->createMock(TranslationMapper::class),
					languageService: $this->createMock(LanguageService::class)
				),
				derivations: new \OCA\OpenRegister\Service\Object\RenderDerivations(
					computedFieldHandler: $this->createMock(ComputedFieldHandler::class),
					calculationEvaluator: $this->createMock(CalculationEvaluator::class),
					linkedEntityEnricher: $this->createMock(LinkedEntityEnricher::class),
					urnService: $this->createMock(UrnService::class)
				)
			),
			runtime: new \OCA\OpenRegister\Service\Object\RenderRuntime(
				logger: new NullLogger(),
				extensions: new \OCA\OpenRegister\Service\Object\RenderReadExtensions(),
				container: $container
			),
			propertyRbacHandler: $this->createMock(PropertyRbacHandler::class)
		);
	}

	/**
	 * Render the parent through the single-object path.
	 *
	 * @param RenderObject $renderer The renderer.
	 * @param bool         $rbac     The _rbac flag.
	 *
	 * @return array The UUIDs in the inverse property.
	 */
	private function renderedChildren(RenderObject $renderer, bool $rbac = true): array {
		$entity = $this->object(self::PARENT, '1', ['name' => 'parent']);
		$rendered = $renderer->render(entity: $entity, request: RenderRequest::nested(extend: ['children'], path: new RenderPath(depth: 0, visitedIds: [])), _rbac: $rbac)->getObject();

		return array_map(static fn (array $child): string => $child['@self']['id'] ?? $child['id'], $rendered['children'] ?? []);
	}

	public function testTheBatchPathLeavesOutWhatTheCallerMayNotRead(): void {
		$this->mapper->method('findByRelationBatchIn')->willReturn($this->children());
		$renderer = $this->renderer('2');

		$this->assertSame([self::OPEN], $this->renderedChildren($renderer));
		$this->assertArrayNotHasKey(self::CLOSED, $renderer->getObjectsCache());
		$this->assertArrayHasKey(self::OPEN, $renderer->getObjectsCache());
	}

	public function testASlugTargetLeavesOutWhatTheCallerMayNotRead(): void {
		$this->mapper->method('findByRelationBatchIn')->willReturn($this->children());
		$renderer = $this->renderer('child');

		$this->assertSame([self::OPEN], $this->renderedChildren($renderer));
		$this->assertArrayNotHasKey(self::CLOSED, $renderer->getObjectsCache());
	}

	public function testAUuidTargetLeavesOutWhatTheCallerMayNotRead(): void {
		$this->mapper->method('findByRelationBatchIn')->willReturn($this->children());
		$renderer = $this->renderer('aaaaaaaa-4444-4444-8444-444444444444');

		$this->assertSame([self::OPEN], $this->renderedChildren($renderer));
		$this->assertArrayNotHasKey(self::CLOSED, $renderer->getObjectsCache());
	}

	public function testTheFallbackPathLeavesOutWhatTheCallerMayNotRead(): void {
		$this->mapper->method('findByRelationBatchIn')->willThrowException(new RuntimeException('batch down'));
		$this->mapper->method('findByRelation')->willReturn($this->children());
		$renderer = $this->renderer('2');

		$this->assertSame([self::OPEN], $this->renderedChildren($renderer));
		$this->assertArrayNotHasKey(self::CLOSED, $renderer->getObjectsCache());
	}

	public function testThePagePathLeavesOutWhatTheCallerMayNotRead(): void {
		$this->mapper->method('findByRelationBatchIn')->willReturn($this->children());
		$renderer = $this->renderer('2');

		$rendered = $renderer->renderRows(entities: [$this->object(self::PARENT, '1', ['name' => 'parent'])], selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: ['children']));

		$this->assertCount(1, $rendered[0]->getObject()['children']);
		$this->assertArrayNotHasKey(self::CLOSED, $renderer->getObjectsCache());
	}

	public function testATrustedReadKeepsEveryObject(): void {
		$this->mapper->method('findByRelationBatchIn')->willReturn($this->children());

		$this->assertSame([self::OPEN, self::CLOSED], $this->renderedChildren($this->renderer('2'), false));
	}

	public function testATrustedPageReadKeepsEveryObject(): void {
		$this->mapper->method('findByRelationBatchIn')->willReturn($this->children());

		$rendered = $this->renderer('2')->renderRows(entities: [$this->object(self::PARENT, '1', ['name' => 'parent'])], selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: ['children']), _rbac: false);

		$this->assertCount(2, $rendered[0]->getObject()['children']);
	}

	public function testATrustedReadDoesNotFeedALaterUserRead(): void {
		$this->mapper->method('findByRelationBatchIn')->willReturn($this->children());
		$renderer = $this->renderer('2');

		$this->assertCount(2, $this->renderedChildren($renderer, false));
		$renderer->clearCache();

		$this->assertSame([self::OPEN], $this->renderedChildren($renderer));
	}

	public function testAUserPageAfterATrustedReadChecksItsPreload(): void {
		$this->mapper->method('findByRelationBatchIn')->willReturn($this->children());
		$renderer = $this->renderer('2');

		$this->renderedChildren($renderer, false);
		$renderer->clearCache();
		$renderer->renderRows(entities: [$this->object(self::PARENT, '1', ['name' => 'parent'])], selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: ['children']));

		$this->assertArrayNotHasKey(self::CLOSED, $renderer->getObjectsCache());
	}

	public function testAFailedCheckLeavesTheObjectOut(): void {
		$this->permissions = $this->createMock(PermissionHandlerInterface::class);
		$this->permissions->method('hasPermission')->willThrowException(new RuntimeException('no session'));
		$this->mapper->method('findByRelationBatchIn')->willReturn($this->children());

		$this->assertSame([], $this->renderedChildren($this->renderer('2')));
	}
}
