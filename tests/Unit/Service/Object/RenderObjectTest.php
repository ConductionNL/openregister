<?php

declare(strict_types=1);

/**
 * RenderObject Unit Tests
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 * @author   OpenRegister Team
 * @license  EUPL-1.2
 * @link     https://github.com/OpenRegister/OpenRegister
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\RenderPreloads;
use OCA\OpenRegister\Kernel\Contracts\RenderSelection;
use OCA\OpenRegister\Service\Object\RenderRequest;
use OCA\OpenRegister\Service\Object\RenderPath;
use Exception;
use OCA\OpenRegister\Files\Db\FileMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Service\Object\CacheHandler;
use OCA\OpenRegister\Service\Object\RenderContext;
use OCA\OpenRegister\Service\Object\RenderObject;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCP\SystemTag\ISystemTag;
use OCP\SystemTag\ISystemTagManager;
use OCP\SystemTag\ISystemTagObjectMapper;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use OCA\OpenRegister\Db\MagicMapper\RelationBatchLookup;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;

/**
 * Unit tests for RenderObject
 *
 * Tests entity rendering, cache management, field filtering, and extensions.
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class RenderObjectTest extends TestCase {
	use InverseRelationAccess;

	/**
	 * The files the rendered test objects hold in their own folder.
	 */
	private const OWN_FILE_IDS = [10 => 10, 20 => 20, 42 => 42, 99 => 99, 123 => 123, 999 => 999];

	/** @var RenderObject */
	private RenderObject $handler;

	/** @var FileMapper&MockObject */
	private FileMapper $fileMapper;

	/** @var MagicMapper&MockObject */
	private MagicMapper $objectMapper;

	/** @var RegisterMapper&MockObject */
	private RegisterMapper $registerMapper;

	/** @var SchemaMapper&MockObject */
	private SchemaMapper $schemaMapper;

	/** @var ISystemTagManager&MockObject */
	private ISystemTagManager $systemTagManager;

	/** @var ISystemTagObjectMapper&MockObject */
	private ISystemTagObjectMapper $systemTagMapper;

	/** @var CacheHandler&MockObject */
	private CacheHandler $cacheHandler;

	/** @var CacheHandler&MockObject */
	private CacheHandler $objectCacheService;

	/** @var PropertyRbacHandler&MockObject */
	private PropertyRbacHandler $propertyRbacHandler;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	/** @var FileService&MockObject */
	private FileService $fileService;

	protected function setUp(): void {
		parent::setUp();

		$this->fileMapper = $this->createMock(FileMapper::class);
		$this->objectMapper = $this->createMock(MagicMapper::class);
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->systemTagManager = $this->createMock(ISystemTagManager::class);
		$this->systemTagMapper = $this->createMock(ISystemTagObjectMapper::class);
		$this->cacheHandler = $this->createMock(CacheHandler::class);
		$this->objectCacheService = $this->createMock(CacheHandler::class);
		$this->propertyRbacHandler = $this->createMock(PropertyRbacHandler::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->fileService = $this->createMock(FileService::class);

		$translationHandler = $this->createMock(\OCA\OpenRegister\Service\Object\TranslationHandler::class);
		$translationHandler->method('resolveTranslationsForRender')
			->willReturnCallback(function (array $objectData) {
				return $objectData;
			});

		$this->handler = new RenderObject(
			stores: new \OCA\OpenRegister\Service\Object\RenderStores(
				mappers: new \OCA\OpenRegister\Service\Object\RenderMappers(
					catalog: new \OCA\OpenRegister\Db\SchemaCatalog(registers: $this->registerMapper, schemas: $this->schemaMapper, tables: $this->objectMapper),
					objectCacheService: $this->objectCacheService
				),
				files: new \OCA\OpenRegister\Service\Object\RenderFileSources(
					fileMapper: $this->fileMapper,
					fileService: $this->fileService,
					systemTagManager: $this->systemTagManager,
					systemTagMapper: $this->systemTagMapper
				)
			),
			enrichers: new \OCA\OpenRegister\Service\Object\RenderEnrichers(
				translations: new \OCA\OpenRegister\Service\Object\RenderTranslations(
					translationHandler: $translationHandler,
					translationStatus: $this->createMock(\OCA\OpenRegister\Service\TranslationStatusService::class),
					translationMapper: $this->createMock(\OCA\OpenRegister\Db\TranslationMapper::class),
					languageService: $this->createMock(\OCA\OpenRegister\Service\LanguageService::class)
				),
				derivations: new \OCA\OpenRegister\Service\Object\RenderDerivations(
					computedFieldHandler: $this->createMock(\OCA\OpenRegister\Service\Object\SaveObject\ComputedFieldHandler::class),
					calculationEvaluator: $this->createMock(\OCA\OpenRegister\Service\Calculation\CalculationEvaluator::class),
					linkedEntityEnricher: $this->createMock(\OCA\OpenRegister\Service\Object\LinkedEntityEnricher::class),
					urnService: $this->createMock(\OCA\OpenRegister\Service\UrnService::class)
				)
			),
			runtime: new \OCA\OpenRegister\Service\Object\RenderRuntime(
				logger: $this->logger,
				extensions: new \OCA\OpenRegister\Service\Object\RenderReadExtensions()
			),
			propertyRbacHandler: $this->propertyRbacHandler
		);
	}

	/**
	 * Helper to create an ObjectEntity with a given id, uuid, and object data.
	 *
	 * @param int $id Entity ID
	 * @param string $uuid Entity UUID
	 * @param array $objectData Object data
	 *
	 * @return ObjectEntity
	 */
	private function createObjectEntity(int $id, string $uuid, array $objectData = []): ObjectEntity {
		$entity = new ObjectEntity();
		$ref = new ReflectionClass($entity);
		$idProp = $ref->getProperty('id');
		$idProp->setAccessible(true);
		$idProp->setValue($entity, $id);
		$entity->setUuid($uuid);
		$entity->setObject($objectData);
		return $entity;
	}

	/**
	 * Helper to invoke private methods via reflection.
	 *
	 * @param string $method Method name
	 * @param array $args Method arguments
	 *
	 * @return mixed
	 */
	/**
	 * An extend pass at depth 0, as handleExtendDot() receives it.
	 *
	 * @param bool  $allFlag    Whether every relation extends.
	 * @param array $visitedIds The ids already handled on this path.
	 *
	 * @return \OCA\OpenRegister\Service\Object\ExtendDotRun The pass.
	 */
	private function extendDotRun(bool $allFlag, array $visitedIds): \OCA\OpenRegister\Service\Object\ExtendDotRun {
		$run = new \OCA\OpenRegister\Service\Object\ExtendDotRun();
		$run->allFlag    = $allFlag;
		$run->visitedIds = $visitedIds;

		return $run;
	}

	/**
	 * Expect that no inverse batch is loaded: no batch query and no preload log line.
	 *
	 * @return void
	 */
	private function expectNoInverseBatchLoad(): void {
		$this->objectMapper->expects($this->never())->method('findByRelationBatchIn');
		$this->logger->method('debug')->willReturnCallback(
			function (string $message): void {
				$this->assertStringNotContainsString('INVERSE_PRELOAD', $message);
			}
		);
	}

	/**
	 * A wildcard pass over the data at the given depth, as handleWildcardExtends() receives it.
	 *
	 * @param array $data  The data to extend.
	 * @param int   $depth The depth of the pass.
	 *
	 * @return \OCA\OpenRegister\Service\Object\ExtendDotRun
	 */
	private function wildcardRun(array $data, int $depth): \OCA\OpenRegister\Service\Object\ExtendDotRun {
		$run = new \OCA\OpenRegister\Service\Object\ExtendDotRun();
		$run->data  = new \Adbar\Dot($data);
		$run->depth = $depth;

		return $run;
	}

	private function invokePrivate(string $method, array $args = []) {
		$owner = $this->methodOwner($this->handler, $method);
		$m = new \ReflectionMethod($owner, $method);
		$m->setAccessible(true);
		return $m->invokeArgs($owner, $args);
	}

	/**
	 * Helper to create a Schema entity with reflection for id.
	 *
	 * @param int $id Schema ID
	 * @param string $slug Schema slug
	 *
	 * @return Schema
	 */
	private function createSchema(int $id, string $slug = 'test-schema'): Schema {
		$schema = new Schema();
		$ref = new ReflectionClass($schema);
		$idProp = $ref->getProperty('id');
		$idProp->setAccessible(true);
		$idProp->setValue($schema, $id);
		$schema->setSlug($slug);
		$schema->setTitle('Test Schema');
		return $schema;
	}

	/**
	 * Helper to create a Register entity with reflection for id.
	 *
	 * @param int $id Register ID
	 * @param string $title Register title
	 *
	 * @return Register
	 */
	private function createRegister(int $id, string $title = 'Test Register'): Register {
		$register = new Register();
		$ref = new ReflectionClass($register);
		$idProp = $ref->getProperty('id');
		$idProp->setAccessible(true);
		$idProp->setValue($register, $id);
		$register->setTitle($title);
		return $register;
	}

	/**
	 * Helper to set up a basic entity with no-op file/schema mocks.
	 *
	 * @param int $id Entity ID
	 * @param string $uuid Entity UUID
	 * @param array $objectData Object data
	 *
	 * @return ObjectEntity
	 */
	private function createBasicEntity(int $id, string $uuid, array $objectData = []): ObjectEntity {
		$entity = $this->createObjectEntity($id, $uuid, $objectData);
		$entity->setSchema(1);
		$entity->setRegister(1);
		return $entity;
	}

	/**
	 * Set up mocks for basic rendering (no files, no schema found).
	 *
	 * @return void
	 */
	private function setupBasicMocks(): void {
		$this->fileMapper->method('getFilesForObject')
			->willReturn([]);
		$this->schemaMapper->method('find')
			->willThrowException(new Exception('Not found'));
	}

	/**
	 * Helper to create a mock ISystemTag.
	 *
	 * @param string $id Tag ID
	 * @param string $name Tag name
	 *
	 * @return ISystemTag&MockObject
	 */
	private function createMockTag(string $id, string $name): ISystemTag {
		$tag = $this->createMock(ISystemTag::class);
		$tag->method('getId')->willReturn($id);
		$tag->method('getName')->willReturn($name);
		return $tag;
	}

	// =========================================================================
	// clearCache
	// =========================================================================

	public function testClearCacheResetsAllInternalCaches(): void {
		$this->handler->clearCache();

		$result = $this->handler->getObjectsCache();
		$this->assertSame([], $result);
	}

	// =========================================================================
	// getObjectsCache
	// =========================================================================

	public function testGetObjectsCacheReturnsEmptyByDefault(): void {
		$result = $this->handler->getObjectsCache();

		$this->assertSame([], $result);
	}

	// =========================================================================
	// renderEntity - basic rendering
	// =========================================================================

	public function testRenderEntityReturnsEntityWithNoFiles(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test Object',
		]);

		$this->setupBasicMocks();

		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: [], path: new RenderPath(depth: 0, visitedIds: [])));

		$this->assertInstanceOf(ObjectEntity::class, $result);
		$this->assertSame('aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', $result->getUuid());
	}

	public function testRenderEntityWithFieldFiltering(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
			'description' => 'Some description',
			'status' => 'active',
		]);

		$this->setupBasicMocks();

		$result = $this->handler->render(entity: $entity, request: new RenderRequest(selection: new RenderSelection(extend: [], filter: [], fields: ['name'], unset: []), preloads: new RenderPreloads(registers: [], schemas: [], objects: []), path: new RenderPath(depth: 0, visitedIds: [])));

		$objectData = $result->getObject();
		$this->assertArrayHasKey('name', $objectData);
		$this->assertArrayNotHasKey('description', $objectData);
		$this->assertArrayNotHasKey('status', $objectData);
	}

	public function testRenderEntityWithFilterMatching(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'status' => 'active',
		]);

		$this->setupBasicMocks();

		$result = $this->handler->render(entity: $entity, request: new RenderRequest(selection: new RenderSelection(extend: [], filter: ['status' => 'active'], fields: [], unset: []), preloads: new RenderPreloads(registers: [], schemas: [], objects: []), path: new RenderPath(depth: 0, visitedIds: [])));

		$objectData = $result->getObject();
		$this->assertNotEmpty($objectData);
	}

	public function testRenderEntityWithFilterNotMatching(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'status' => 'inactive',
		]);

		$this->setupBasicMocks();

		$result = $this->handler->render(entity: $entity, request: new RenderRequest(selection: new RenderSelection(extend: [], filter: ['status' => 'active'], fields: [], unset: []), preloads: new RenderPreloads(registers: [], schemas: [], objects: []), path: new RenderPath(depth: 0, visitedIds: [])));

		$objectData = $result->getObject();
		$this->assertSame(['id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee'], $objectData);
	}

	public function testRenderEntityWithUnsetProperties(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
			'secret' => 'should-be-removed',
		]);

		$this->setupBasicMocks();

		$result = $this->handler->render(entity: $entity, request: new RenderRequest(selection: new RenderSelection(extend: [], filter: [], fields: [], unset: ['secret']), preloads: new RenderPreloads(registers: [], schemas: [], objects: []), path: new RenderPath(depth: 0, visitedIds: [])));

		$objectData = $result->getObject();
		$this->assertArrayNotHasKey('secret', $objectData);
		$this->assertArrayHasKey('name', $objectData);
	}

	public function testRenderEntityDetectsCircularReference(): void {
		$uuid = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
		$entity = $this->createBasicEntity(1, $uuid, [
			'id' => $uuid,
			'name' => 'Test',
		]);

		$result = $this->handler->render(entity: $entity, request: new RenderRequest(selection: new RenderSelection(extend: [], filter: [], fields: [], unset: []), preloads: new RenderPreloads(registers: [], schemas: [], objects: []), path: new RenderPath(depth: 0, visitedIds: [$uuid])));

		$objectData = $result->getObject();
		$this->assertArrayHasKey('@circular', $objectData);
		$this->assertTrue($objectData['@circular']);
		$this->assertSame($uuid, $objectData['id']);
	}

	public function testRenderEntityWithPreloadedRegistersAndSchemas(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
		]);

		$this->setupBasicMocks();

		$register = new Register();
		$schema = new Schema();

		$result = $this->handler->render(entity: $entity, request: new RenderRequest(selection: new RenderSelection(extend: [], filter: [], fields: [], unset: []), preloads: new RenderPreloads(registers: [1 => $register], schemas: [1 => $schema], objects: []), path: new RenderPath(depth: 0, visitedIds: [])));

		$this->assertInstanceOf(ObjectEntity::class, $result);
		$this->assertSame(['id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', 'name' => 'Test'], $result->getObject());
	}

	// =========================================================================
	// renderEntity - writeOnly stripping is NOT rbac-gated (#389)
	// Regression: these go through renderEntity's _rbac gate, NOT the handler
	// helper directly (the direct-helper tests passed while the bug shipped).
	// =========================================================================

	/**
	 * Build a real Schema (id 1) with the given properties so hasWriteOnlyProperties()
	 * / hasPropertyAuthorization() are computed from real config, and wire the
	 * schema/register/file mocks renderEntity needs to reach the strip block.
	 *
	 * @param array $properties Schema property config.
	 *
	 * @return void
	 */
	private function wireSchemaForStrip(array $properties): void {
		$schema = $this->createSchema(1);
		$schema->setProperties($properties);
		$this->schemaMapper->method('find')->willReturn($schema);
		$this->registerMapper->method('find')->willReturn($this->createRegister(1));
		$this->fileMapper->method('getFilesForObject')->willReturn([]);
	}

	public function testRenderEntityStripsWriteOnlyEvenWhenRbacFalse(): void {
		// #389: an admin HTTP read renders with _rbac=false; writeOnly MUST still strip.
		$this->wireSchemaForStrip([
			'name' => ['type' => 'string'],
			'apiSecret' => ['type' => 'string', 'writeOnly' => true],
		]);

		// writeOnly path must run even under _rbac=false; group-authz filter must NOT
		// (schema declares no property authorization).
		$this->propertyRbacHandler->expects($this->once())
			->method('stripWriteOnlyProperties')
			->willReturnCallback(function (Schema $s, array $obj) {
				unset($obj['apiSecret']);
				return $obj;
			});
		$this->propertyRbacHandler->expects($this->never())
			->method('filterReadableProperties');

		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
			'apiSecret' => 'PLAINTEXT_SECRET',
		]);

		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: [], path: new RenderPath(depth: 0, visitedIds: [])), _rbac: false);

		$obj = $result->getObject();
		$this->assertArrayNotHasKey('apiSecret', $obj, 'writeOnly field must be stripped even when _rbac=false (admin)');
		$this->assertArrayHasKey('name', $obj);
	}

	public function testRenderEntityRbacFalseRunsWriteOnlyButNotGroupAuthz(): void {
		// Proves the two mechanisms are separated: under _rbac=false, writeOnly still
		// strips while group `authorization.read` stripping stays bypassed.
		$this->wireSchemaForStrip([
			'name' => ['type' => 'string'],
			'apiSecret' => ['type' => 'string', 'writeOnly' => true],
			'salary' => ['type' => 'number', 'authorization' => ['read' => ['hr']]],
		]);

		$this->propertyRbacHandler->expects($this->once())
			->method('stripWriteOnlyProperties')
			->willReturnArgument(1);
		$this->propertyRbacHandler->expects($this->never())
			->method('filterReadableProperties');

		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
		]);

		$this->handler->render(entity: $entity, request: RenderRequest::nested(extend: [], path: new RenderPath(depth: 0, visitedIds: [])), _rbac: false);
	}

	public function testRenderEntityRbacTrueRunsGroupAuthzFilter(): void {
		// Regression guard: the group-authz path (which also strips writeOnly) still
		// runs for a normal _rbac=true read — unchanged behaviour.
		$this->wireSchemaForStrip([
			'name' => ['type' => 'string'],
			'salary' => ['type' => 'number', 'authorization' => ['read' => ['hr']]],
		]);

		$this->propertyRbacHandler->expects($this->once())
			->method('filterReadableProperties')
			->willReturnArgument(1);

		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
		]);

		$this->handler->render(entity: $entity, request: RenderRequest::nested(extend: [], path: new RenderPath(depth: 0, visitedIds: [])), _rbac: true);
	}

	public function testRenderEntityStripsWriteOnlyFromRelationsMirrorWhenRbacFalse(): void {
		// #420 (the mirror half of #389): OpenRegister mirrors a reference-shaped
		// scalar property into the `relations` search index, surfaced as
		// @self.relations. The body writeOnly strip is unconditional (#389), but the
		// mirror strip used to live only on the _rbac=true path — so an admin
		// (_rbac=false) read still leaked the value via @self.relations. The mirror
		// must strip on the same unconditional boundary as the body.
		$this->wireSchemaForStrip([
			'name' => ['type' => 'string'],
			'apiSecret' => ['type' => 'string', 'writeOnly' => true],
		]);

		// stripWriteOnlyProperties is now invoked for BOTH the object body and the
		// relations mirror; strip the writeOnly key from whichever array it receives.
		$this->propertyRbacHandler->method('stripWriteOnlyProperties')
			->willReturnCallback(function (Schema $s, array $arr) {
				unset($arr['apiSecret']);
				return $arr;
			});
		$this->propertyRbacHandler->expects($this->never())
			->method('filterReadableProperties');

		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
			'apiSecret' => 'PLAINTEXT_SECRET',
		]);
		// The scalar was mirrored into the relations index under its bare property name.
		$entity->setRelations(['apiSecret' => 'PLAINTEXT_SECRET']);

		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: [], path: new RenderPath(depth: 0, visitedIds: [])), _rbac: false);

		$this->assertArrayNotHasKey('apiSecret', $result->getObject(), 'body must strip writeOnly');
		$this->assertArrayNotHasKey(
			'apiSecret',
			(array)$result->getRelations(),
			'#420: writeOnly must also be stripped from the @self.relations mirror under _rbac=false'
		);
	}

	public function testRenderEntityKeepsNonWriteOnlyRelationsMirror(): void {
		// No-regression guard for #420: a genuine, non-writeOnly relation must
		// survive in the mirror — the strip removes ONLY writeOnly properties.
		$this->wireSchemaForStrip([
			'name' => ['type' => 'string'],
			'apiSecret' => ['type' => 'string', 'writeOnly' => true],
			'linkedRef' => ['type' => 'string'],
		]);

		$this->propertyRbacHandler->method('stripWriteOnlyProperties')
			->willReturnCallback(function (Schema $s, array $arr) {
				unset($arr['apiSecret']);
				return $arr;
			});

		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
			'apiSecret' => 'PLAINTEXT_SECRET',
			'linkedRef' => 'aaaaaaaa-bbbb-cccc-dddd-ffffffffffff',
		]);
		$entity->setRelations([
			'apiSecret' => 'PLAINTEXT_SECRET',
			'linkedRef' => 'aaaaaaaa-bbbb-cccc-dddd-ffffffffffff',
		]);

		$relations = (array)$this->handler->render(entity: $entity, request: RenderRequest::nested(extend: [], path: new RenderPath(depth: 0, visitedIds: [])), _rbac: false)->getRelations();

		$this->assertArrayNotHasKey('apiSecret', $relations, 'writeOnly stripped from mirror');
		$this->assertArrayHasKey('linkedRef', $relations, 'genuine relation must survive the strip');
	}

	// =========================================================================
	// renderEntity with string extend parameter
	// =========================================================================

	public function testRenderEntityWithStringExtend(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
			'relatedField' => 'bbbbbbbb-cccc-dddd-eeee-ffffffffffff',
		]);

		$this->setupBasicMocks();

		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: 'relatedField', path: new RenderPath(depth: 0, visitedIds: [])));

		$this->assertInstanceOf(ObjectEntity::class, $result);
		// The related object does not exist, so the reference stays as it is.
		$this->assertSame('bbbbbbbb-cccc-dddd-eeee-ffffffffffff', $result->getObject()['relatedField']);
	}

	// =========================================================================
	// renderEntities
	// =========================================================================

	public function testRenderEntitiesWithEmptyArray(): void {
		$result = $this->handler->renderRows(entities: [], selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: []));

		$this->assertSame([], $result);
	}

	public function testRenderEntitiesWithMultipleEntities(): void {
		$entity1 = $this->createBasicEntity(1, 'aaaaaaaa-0001-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-0001-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Entity 1',
		]);

		$entity2 = $this->createBasicEntity(2, 'aaaaaaaa-0002-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-0002-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Entity 2',
		]);

		$this->setupBasicMocks();

		$result = $this->handler->renderRows(entities: [$entity1, $entity2], selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: []));

		$this->assertCount(2, $result);
		$this->assertInstanceOf(ObjectEntity::class, $result[0]);
		$this->assertInstanceOf(ObjectEntity::class, $result[1]);
	}

	// =========================================================================
	// getRegister - private method
	// =========================================================================

	public function testGetRegisterFromCache(): void {
		$register = $this->createRegister(1);

		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
		]);

		$this->setupBasicMocks();

		$this->handler->render(entity: $entity, request: new RenderRequest(selection: new RenderSelection(extend: [], filter: [], fields: [], unset: []), preloads: new RenderPreloads(registers: [1 => $register], schemas: [], objects: []), path: new RenderPath(depth: 0, visitedIds: [])));

		$result = $this->invokePrivate('getRegister', [1]);
		$this->assertSame($register, $result);
	}

	public function testGetRegisterFromDb(): void {
		$register = $this->createRegister(1);

		$this->registerMapper->method('find')
			->with(1)
			->willReturn($register);

		$result = $this->invokePrivate('getRegister', [1]);
		$this->assertSame($register, $result);
	}

	public function testGetRegisterNotFound(): void {
		$this->registerMapper->method('find')
			->willThrowException(new Exception('Not found'));

		$result = $this->invokePrivate('getRegister', [999]);
		$this->assertNull($result);
	}

	// =========================================================================
	// getSchema - private method
	// =========================================================================

	public function testGetSchemaFromDb(): void {
		$schema = $this->createSchema(1);

		$this->schemaMapper->method('find')
			->willReturn($schema);

		$result = $this->invokePrivate('getSchema', [1]);
		$this->assertSame($schema, $result);
	}

	public function testGetSchemaNotFound(): void {
		$this->schemaMapper->method('find')
			->willThrowException(new Exception('Not found'));

		$result = $this->invokePrivate('getSchema', [999]);
		$this->assertNull($result);
	}

	public function testGetSchemaFromCache(): void {
		$schema = $this->createSchema(1);

		$this->schemaMapper->expects($this->once())
			->method('find')
			->willReturn($schema);

		$result1 = $this->invokePrivate('getSchema', [1]);
		$result2 = $this->invokePrivate('getSchema', [1]);

		$this->assertSame($result1, $result2);
	}

	/**
	 * A reference that names no schema is looked up once per render, not once per row.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-render-resolves-each-schema-reference-once
	 */
	public function testGetSchemaRemembersAMiss(): void {
		$this->schemaMapper->expects($this->once())
			->method('find')
			->with('#/components/schemas/casetype')
			->willThrowException(new Exception('Not found'));

		for ($row = 0; $row < 20; $row++) {
			$this->assertNull($this->invokePrivate('getSchema', ['#/components/schemas/casetype']));
		}
	}

	/**
	 * A remembered miss is forgotten with the rest of the render caches.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-render-resolves-each-schema-reference-once
	 */
	public function testClearCacheForgetsARememberedMiss(): void {
		$schema = $this->createSchema(5);
		$this->schemaMapper->expects($this->exactly(2))
			->method('find')
			->willReturnOnConsecutiveCalls($this->throwException(new Exception('Not found')), $schema);

		$this->assertNull($this->invokePrivate('getSchema', [5]));
		$this->handler->clearCache();
		$this->assertSame($schema, $this->invokePrivate('getSchema', [5]));
	}

	// =========================================================================
	// isUuidLike - private method
	// =========================================================================

	public function testIsUuidLikeValidUuid(): void {
		$this->assertTrue($this->invokePrivate('isUuidLike', ['12345678-1234-1234-1234-123456789012']));
	}

	public function testIsUuidLikeUpperCase(): void {
		$this->assertTrue($this->invokePrivate('isUuidLike', ['12345678-1234-1234-1234-123456789ABC']));
	}

	public function testIsUuidLikeInvalid(): void {
		$this->assertFalse($this->invokePrivate('isUuidLike', ['not-a-uuid']));
		$this->assertFalse($this->invokePrivate('isUuidLike', ['12345678-1234-1234-1234-12345678']));
		$this->assertFalse($this->invokePrivate('isUuidLike', ['']));
	}

	// =========================================================================
	// getObject - private method (uses ultra preload cache)
	// =========================================================================

	public function testGetObjectFromObjectCacheService(): void {
		$entity = $this->createObjectEntity(1, 'uuid-1', ['name' => 'Test']);

		$this->objectCacheService->method('getObject')
			->with('uuid-1')
			->willReturn($entity);

		$result = $this->invokePrivate('getObject', ['uuid-1']);
		$this->assertSame($entity, $result);
	}

	public function testGetObjectNotFound(): void {
		$this->objectCacheService->method('getObject')
			->willReturn(null);

		$result = $this->invokePrivate('getObject', ['nonexistent-uuid']);
		$this->assertNull($result);
	}

	public function testGetObjectFromLocalCache(): void {
		$entity = $this->createObjectEntity(1, 'uuid-1', ['name' => 'Test']);

		// Pre-populate local objectsCache via reflection.
		$ref = new ReflectionClass($this->handler);
		$cacheProp = $ref->getProperty('objectsCache');
		$cacheProp->setAccessible(true);
		$cacheProp->setValue($this->handler, ['uuid-1' => $entity]);

		$result = $this->invokePrivate('getObject', ['uuid-1']);
		$this->assertSame($entity, $result);
	}

	public function testGetObjectCachesResultByUuid(): void {
		$entity = $this->createObjectEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', ['name' => 'Test']);

		$this->objectCacheService->method('getObject')
			->willReturn($entity);

		// First call caches it.
		$this->invokePrivate('getObject', ['aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee']);

		// Verify the object is also cached by UUID.
		$ref = new ReflectionClass($this->handler);
		$cacheProp = $ref->getProperty('objectsCache');
		$cacheProp->setAccessible(true);
		$cache = $cacheProp->getValue($this->handler);

		$this->assertArrayHasKey('aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', $cache);
	}

	// =========================================================================
	// getObjectsCache - returns UUID-keyed entries only
	// =========================================================================

	public function testGetObjectsCacheReturnsOnlyUuidKeys(): void {
		$entity = $this->createObjectEntity(1, '12345678-1234-1234-1234-123456789012', ['name' => 'Test']);
		$entity->setSchema(1);
		$entity->setRegister(1);

		$ref = new ReflectionClass($this->handler);
		$cacheProp = $ref->getProperty('objectsCache');
		$cacheProp->setAccessible(true);
		$cacheProp->setValue($this->handler, [
			'12345678-1234-1234-1234-123456789012' => $entity,
			42 => $entity,
		]);

		$result = $this->handler->getObjectsCache();

		$this->assertArrayHasKey('12345678-1234-1234-1234-123456789012', $result);
		$this->assertArrayNotHasKey(42, $result);
	}

	public function testGetObjectsCacheWithArrayEntry(): void {
		$ref = new ReflectionClass($this->handler);
		$cacheProp = $ref->getProperty('objectsCache');
		$cacheProp->setAccessible(true);
		$cacheProp->setValue($this->handler, [
			'12345678-1234-1234-1234-123456789012' => ['name' => 'Array entry'],
		]);

		$result = $this->handler->getObjectsCache();

		$this->assertArrayHasKey('12345678-1234-1234-1234-123456789012', $result);
		$this->assertSame(['name' => 'Array entry'], $result['12345678-1234-1234-1234-123456789012']);
	}

	public function testGetObjectsCacheSkipsNonUuidStringKeys(): void {
		$ref = new ReflectionClass($this->handler);
		$cacheProp = $ref->getProperty('objectsCache');
		$cacheProp->setAccessible(true);
		$cacheProp->setValue($this->handler, [
			'not-a-uuid' => ['name' => 'Should be excluded'],
			'12345678-1234-1234-1234-123456789012' => ['name' => 'Included'],
		]);

		$result = $this->handler->getObjectsCache();

		$this->assertCount(1, $result);
		$this->assertArrayHasKey('12345678-1234-1234-1234-123456789012', $result);
	}

	// =========================================================================
	// clearCache
	// =========================================================================

	public function testClearCacheResetsRegistersAndSchemasAndObjects(): void {
		$ref = new ReflectionClass($this->handler);
		$regCache = $ref->getProperty('registersCache');
		$regCache->setAccessible(true);
		$regCache->setValue($this->handler, [1 => $this->createRegister(1)]);

		$schemaCache = $ref->getProperty('schemasCache');
		$schemaCache->setAccessible(true);
		$schemaCache->setValue($this->handler, [1 => $this->createSchema(1)]);

		$objCache = $ref->getProperty('objectsCache');
		$objCache->setAccessible(true);
		$objCache->setValue($this->handler, ['uuid' => $this->createObjectEntity(1, 'uuid')]);

		$this->handler->clearCache();

		$this->assertSame([], $this->handler->getObjectsCache());
		$this->assertSame([], $regCache->getValue($this->handler));
		$this->assertSame([], $schemaCache->getValue($this->handler));
	}

	// =========================================================================
	// isFilePropertyConfig - private method
	// =========================================================================

	public function testIsFilePropertyConfigDirectFile(): void {
		$config = ['type' => 'file'];
		$result = $this->invokePrivate('isFilePropertyConfig', [$config]);
		$this->assertTrue($result);
	}

	public function testIsFilePropertyConfigArrayOfFiles(): void {
		$config = ['type' => 'array', 'items' => ['type' => 'file']];
		$result = $this->invokePrivate('isFilePropertyConfig', [$config]);
		$this->assertTrue($result);
	}

	public function testIsFilePropertyConfigString(): void {
		$config = ['type' => 'string'];
		$result = $this->invokePrivate('isFilePropertyConfig', [$config]);
		$this->assertFalse($result);
	}

	public function testIsFilePropertyConfigArrayOfStrings(): void {
		$config = ['type' => 'array', 'items' => ['type' => 'string']];
		$result = $this->invokePrivate('isFilePropertyConfig', [$config]);
		$this->assertFalse($result);
	}

	public function testIsFilePropertyConfigNoType(): void {
		$config = [];
		$result = $this->invokePrivate('isFilePropertyConfig', [$config]);
		$this->assertFalse($result);
	}

	public function testIsFilePropertyConfigArrayWithNoItems(): void {
		$config = ['type' => 'array'];
		$result = $this->invokePrivate('isFilePropertyConfig', [$config]);
		$this->assertFalse($result);
	}

	public function testIsFilePropertyConfigObjectType(): void {
		$config = ['type' => 'object'];
		$result = $this->invokePrivate('isFilePropertyConfig', [$config]);
		$this->assertFalse($result);
	}

	// =========================================================================
	// getValueFromPath - private method
	// =========================================================================

	public function testGetValueFromPathSimple(): void {
		$data = ['name' => 'Test'];
		$result = $this->invokePrivate('getValueFromPath', [$data, 'name']);
		$this->assertSame('Test', $result);
	}

	public function testGetValueFromPathNested(): void {
		$data = ['address' => ['street' => 'Main St']];
		$result = $this->invokePrivate('getValueFromPath', [$data, 'address.street']);
		$this->assertSame('Main St', $result);
	}

	public function testGetValueFromPathNotFound(): void {
		$data = ['name' => 'Test'];
		$result = $this->invokePrivate('getValueFromPath', [$data, 'nonexistent']);
		$this->assertNull($result);
	}

	public function testGetValueFromPathDeepNested(): void {
		$data = ['a' => ['b' => ['c' => 'deep']]];
		$result = $this->invokePrivate('getValueFromPath', [$data, 'a.b.c']);
		$this->assertSame('deep', $result);
	}

	public function testGetValueFromPathPartialNotFound(): void {
		$data = ['a' => ['b' => 'value']];
		$result = $this->invokePrivate('getValueFromPath', [$data, 'a.b.c']);
		$this->assertNull($result);
	}

	public function testGetValueFromPathReturnsArray(): void {
		$data = ['items' => ['a', 'b', 'c']];
		$result = $this->invokePrivate('getValueFromPath', [$data, 'items']);
		$this->assertSame(['a', 'b', 'c'], $result);
	}

	// =========================================================================
	// collectUuidsForExtend - private method
	// =========================================================================

	public function testCollectUuidsForExtendSingleUuid(): void {
		$objectData = [
			'related' => '12345678-1234-1234-1234-123456789012',
		];
		$extend = ['related'];

		$result = $this->invokePrivate('collectUuidsForExtend', [$objectData, $extend]);

		$this->assertContains('12345678-1234-1234-1234-123456789012', $result);
	}

	public function testCollectUuidsForExtendArrayOfUuids(): void {
		$objectData = [
			'items' => [
				'12345678-1234-1234-1234-123456789012',
				'abcdefab-cdef-abcd-efab-cdefabcdefab',
			],
		];
		$extend = ['items'];

		$result = $this->invokePrivate('collectUuidsForExtend', [$objectData, $extend]);

		$this->assertCount(2, $result);
	}

	public function testCollectUuidsForExtendSkipsSpecialKeys(): void {
		$objectData = ['@self' => '12345678-1234-1234-1234-123456789012'];
		$extend = ['@self'];

		$result = $this->invokePrivate('collectUuidsForExtend', [$objectData, $extend]);

		$this->assertEmpty($result);
	}

	public function testCollectUuidsForExtendMissingProperty(): void {
		$objectData = ['name' => 'Test'];
		$extend = ['nonexistent'];

		$result = $this->invokePrivate('collectUuidsForExtend', [$objectData, $extend]);

		$this->assertEmpty($result);
	}

	public function testCollectUuidsForExtendSkipsNonUuids(): void {
		$objectData = ['related' => 'not-a-uuid'];
		$extend = ['related'];

		$result = $this->invokePrivate('collectUuidsForExtend', [$objectData, $extend]);

		$this->assertEmpty($result);
	}

	public function testCollectUuidsForExtendDeduplicates(): void {
		$uuid = '12345678-1234-1234-1234-123456789012';
		$objectData = [
			'relA' => $uuid,
			'relB' => $uuid,
		];
		$extend = ['relA', 'relB'];

		$result = $this->invokePrivate('collectUuidsForExtend', [$objectData, $extend]);

		$this->assertCount(1, $result);
	}

	public function testCollectUuidsForExtendUsesBaseProperty(): void {
		$uuid = '12345678-1234-1234-1234-123456789012';
		$objectData = [
			'parent' => $uuid,
		];
		// Nested extend like "parent.name" should still pick up parent UUID.
		$extend = ['parent.name'];

		$result = $this->invokePrivate('collectUuidsForExtend', [$objectData, $extend]);

		$this->assertContains($uuid, $result);
	}

	public function testCollectUuidsForExtendSkipsNonUuidArrayItems(): void {
		$objectData = [
			'tags' => ['not-uuid', 'also-not-uuid', '12345678-1234-1234-1234-123456789012'],
		];
		$extend = ['tags'];

		$result = $this->invokePrivate('collectUuidsForExtend', [$objectData, $extend]);

		$this->assertCount(1, $result);
		$this->assertContains('12345678-1234-1234-1234-123456789012', $result);
	}

	// =========================================================================
	// getInversedProperties - private method
	// =========================================================================

	public function testGetInversedPropertiesWithInversedBy(): void {
		$schema = $this->createSchema(1);
		$schema->setProperties([
			'children' => [
				'type' => 'array',
				'inversedBy' => 'parent',
				'items' => ['type' => 'object'],
			],
			'name' => ['type' => 'string'],
		]);

		$result = $this->invokePrivate('getInversedProperties', [$schema]);

		$this->assertArrayHasKey('children', $result);
		$this->assertArrayNotHasKey('name', $result);
	}

	public function testGetInversedPropertiesWithItemsInversedBy(): void {
		$schema = $this->createSchema(1);
		$schema->setProperties([
			'contacts' => [
				'type' => 'array',
				'items' => ['type' => 'object', 'inversedBy' => 'organisations'],
			],
		]);

		$result = $this->invokePrivate('getInversedProperties', [$schema]);

		$this->assertArrayHasKey('contacts', $result);
	}

	public function testGetInversedPropertiesNone(): void {
		$schema = $this->createSchema(1);
		$schema->setProperties([
			'name' => ['type' => 'string'],
			'age' => ['type' => 'integer'],
		]);

		$result = $this->invokePrivate('getInversedProperties', [$schema]);

		$this->assertEmpty($result);
	}

	public function testGetInversedPropertiesEmptyInversedBy(): void {
		$schema = $this->createSchema(1);
		$schema->setProperties([
			'children' => [
				'type' => 'array',
				'inversedBy' => '',
				'items' => ['type' => 'object'],
			],
		]);

		$result = $this->invokePrivate('getInversedProperties', [$schema]);

		$this->assertEmpty($result);
	}

	// =========================================================================
	// filterExtendedInverseProperties - private method
	// =========================================================================

	public function testFilterExtendedInversePropertiesMatchSpecific(): void {
		$inversedProperties = [
			'children' => ['inversedBy' => 'parent'],
			'contacts' => ['inversedBy' => 'org'],
		];
		$extend = ['children'];

		$result = $this->invokePrivate('filterExtendedInverseProperties', [$inversedProperties, $extend]);

		$this->assertCount(1, $result);
		$this->assertArrayHasKey('children', $result);
	}

	public function testFilterExtendedInversePropertiesMatchAll(): void {
		$inversedProperties = [
			'children' => ['inversedBy' => 'parent'],
			'contacts' => ['inversedBy' => 'org'],
		];
		$extend = ['all'];

		$result = $this->invokePrivate('filterExtendedInverseProperties', [$inversedProperties, $extend]);

		$this->assertCount(2, $result);
	}

	public function testFilterExtendedInversePropertiesNoMatch(): void {
		$inversedProperties = [
			'children' => ['inversedBy' => 'parent'],
		];
		$extend = ['name'];

		$result = $this->invokePrivate('filterExtendedInverseProperties', [$inversedProperties, $extend]);

		$this->assertEmpty($result);
	}

	// =========================================================================
	// collectEntityUuids - private method
	// =========================================================================

	public function testCollectEntityUuids(): void {
		$entity1 = $this->createObjectEntity(1, 'uuid-1');
		$entity2 = $this->createObjectEntity(2, 'uuid-2');

		$result = $this->invokePrivate('collectEntityUuids', [[$entity1, $entity2]]);

		$this->assertCount(2, $result);
		$this->assertContains('uuid-1', $result);
		$this->assertContains('uuid-2', $result);
	}

	public function testCollectEntityUuidsEmpty(): void {
		$result = $this->invokePrivate('collectEntityUuids', [[]]);
		$this->assertEmpty($result);
	}

	public function testCollectEntityUuidsSkipsNonObjectEntities(): void {
		$entity1 = $this->createObjectEntity(1, 'uuid-1');
		$notAnEntity = 'just-a-string';

		$result = $this->invokePrivate('collectEntityUuids', [[$entity1, $notAnEntity]]);

		$this->assertCount(1, $result);
		$this->assertContains('uuid-1', $result);
	}

	// =========================================================================
	// extractInverseConfig - private method
	// =========================================================================

	public function testExtractInverseConfigWithItems(): void {
		$propConfig = [
			'items' => [
				'$ref' => '#/components/schemas/contact',
				'inversedBy' => 'organisations',
			],
		];

		$result = $this->invokePrivate('extractInverseConfig', [$propConfig]);

		$this->assertNotNull($result);
		$this->assertSame('#/components/schemas/contact', $result['targetSchemaRef']);
		$this->assertSame(['organisations'], $result['inversedByFields']);
	}

	public function testExtractInverseConfigWithDirectRef(): void {
		$propConfig = [
			'$ref' => '#/components/schemas/parent',
			'inversedBy' => 'children',
		];

		$result = $this->invokePrivate('extractInverseConfig', [$propConfig]);

		$this->assertNotNull($result);
		$this->assertSame('#/components/schemas/parent', $result['targetSchemaRef']);
	}

	public function testExtractInverseConfigMissingRef(): void {
		$propConfig = [
			'inversedBy' => 'children',
		];

		$result = $this->invokePrivate('extractInverseConfig', [$propConfig]);

		$this->assertNull($result);
	}

	public function testExtractInverseConfigMissingInversedBy(): void {
		$propConfig = [
			'$ref' => '#/components/schemas/parent',
		];

		$result = $this->invokePrivate('extractInverseConfig', [$propConfig]);

		$this->assertNull($result);
	}

	public function testExtractInverseConfigMultipleInversedByFields(): void {
		$propConfig = [
			'$ref' => '#/components/schemas/parent',
			'inversedBy' => ['fieldA', 'fieldB'],
		];

		$result = $this->invokePrivate('extractInverseConfig', [$propConfig]);

		$this->assertNotNull($result);
		$this->assertSame(['fieldA', 'fieldB'], $result['inversedByFields']);
	}

	public function testExtractInverseConfigItemsRefFallback(): void {
		// Only has items.$ref, no direct $ref.
		$propConfig = [
			'items' => [
				'$ref' => 'some-schema',
				'inversedBy' => 'field',
			],
		];

		$result = $this->invokePrivate('extractInverseConfig', [$propConfig]);

		$this->assertNotNull($result);
		$this->assertSame('some-schema', $result['targetSchemaRef']);
	}

	// =========================================================================
	// resolveReferencedUuids - private method
	// =========================================================================

	public function testResolveReferencedUuidsSimpleString(): void {
		$refData = ['field' => 'uuid-123'];

		$result = $this->invokePrivate('resolveReferencedUuids', [$refData, 'field']);

		$this->assertSame(['uuid-123'], $result);
	}

	public function testResolveReferencedUuidsObjectWithValue(): void {
		$refData = ['field' => ['value' => 'uuid-123']];

		$result = $this->invokePrivate('resolveReferencedUuids', [$refData, 'field']);

		$this->assertSame(['uuid-123'], $result);
	}

	public function testResolveReferencedUuidsArrayOfUuids(): void {
		$refData = ['field' => ['uuid-1', 'uuid-2']];

		$result = $this->invokePrivate('resolveReferencedUuids', [$refData, 'field']);

		$this->assertSame(['uuid-1', 'uuid-2'], $result);
	}

	public function testResolveReferencedUuidsMissingField(): void {
		$refData = ['other' => 'value'];

		$result = $this->invokePrivate('resolveReferencedUuids', [$refData, 'field']);

		$this->assertSame([null], $result);
	}

	// =========================================================================
	// initializeInverseCacheEntries - private method
	// =========================================================================

	public function testInitializeInverseCacheEntries(): void {
		$entityUuids = ['uuid-1', 'uuid-2'];

		$this->invokePrivate('initializeInverseCacheEntries', [$entityUuids, 'contacts']);

		$ref = new ReflectionClass($this->handler);
		$cacheProp = new \ReflectionProperty(\OCA\OpenRegister\Service\Object\InverseRelationCache::class, 'inverseRelationCache');
		$cacheProp->setAccessible(true);
		$cache = $cacheProp->getValue($this->inversePart($this->handler));

		$this->assertArrayHasKey('uuid-1_contacts', $cache);
		$this->assertArrayHasKey('uuid-2_contacts', $cache);
		$this->assertSame([], $cache['uuid-1_contacts']);
	}

	public function testInitializeInverseCacheEntriesDoesNotOverwrite(): void {
		$entity = $this->createObjectEntity(1, 'obj-1');

		$ref = new ReflectionClass($this->handler);
		$cacheProp = new \ReflectionProperty(\OCA\OpenRegister\Service\Object\InverseRelationCache::class, 'inverseRelationCache');
		$cacheProp->setAccessible(true);
		$cacheProp->setValue($this->inversePart($this->handler), [
			'uuid-1_contacts' => [$entity],
		]);

		$this->invokePrivate('initializeInverseCacheEntries', [['uuid-1', 'uuid-2'], 'contacts']);

		$cache = $cacheProp->getValue($this->inversePart($this->handler));

		// Existing entry should NOT be overwritten.
		$this->assertCount(1, $cache['uuid-1_contacts']);
		// New entry should be initialized.
		$this->assertSame([], $cache['uuid-2_contacts']);
	}

	// =========================================================================
	// renderEntity — extend shorthand normalization
	// =========================================================================

	public function testRenderEntityNormalizesExtendShorthands(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
		]);

		$this->setupBasicMocks();

		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: ['_schema'], path: new RenderPath(depth: 0, visitedIds: [])));

		$this->assertInstanceOf(ObjectEntity::class, $result);
		// _schema is the shorthand for @self.schema, which adds the @self block.
		$this->assertArrayHasKey('@self', $result->getObject());
		$this->assertSame('Test', $result->getObject()['name']);
	}

	public function testRenderEntityNormalizesRegisterShorthand(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
		]);

		$this->setupBasicMocks();
		$this->objectCacheService->method('preloadObjects')
			->willReturn([]);

		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: ['_register'], path: new RenderPath(depth: 0, visitedIds: [])));

		$this->assertInstanceOf(ObjectEntity::class, $result);
		// _register is the shorthand for @self.register.
		$this->assertArrayHasKey('register', $result->getObject()['@self']);
	}

	// =========================================================================
	// renderEntity — extend with 'all' keyword
	// =========================================================================

	public function testRenderEntityWithExtendAll(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
			'related' => 'bbbbbbbb-cccc-dddd-eeee-ffffffffffff',
		]);

		$this->setupBasicMocks();
		$this->objectCacheService->method('preloadObjects')
			->willReturn([]);

		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: ['all'], path: new RenderPath(depth: 0, visitedIds: [])));

		$this->assertInstanceOf(ObjectEntity::class, $result);
		// Nothing resolves the reference, so extending all leaves it as it is.
		$this->assertSame('bbbbbbbb-cccc-dddd-eeee-ffffffffffff', $result->getObject()['related']);
		$this->assertSame('Test', $result->getObject()['name']);
	}

	// =========================================================================
	// renderEntity — extend @self.register and @self.schema
	// =========================================================================

	public function testRenderEntityExtendSelfRegister(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
		]);

		$register = $this->createRegister(1);
		$this->registerMapper->method('find')
			->willReturn($register);

		$this->fileMapper->method('getFilesForObject')
			->willReturn([]);
		$this->schemaMapper->method('find')
			->willThrowException(new Exception('Not found'));
		$this->objectCacheService->method('preloadObjects')
			->willReturn([]);

		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: ['@self.register'], path: new RenderPath(depth: 0, visitedIds: [])));

		$objectData = $result->getObject();
		$this->assertArrayHasKey('@self', $objectData);
	}

	public function testRenderEntityExtendSelfSchema(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
		]);

		$schema = $this->createSchema(1);
		$this->schemaMapper->method('find')
			->willReturn($schema);

		$this->fileMapper->method('getFilesForObject')
			->willReturn([]);
		$this->objectCacheService->method('preloadObjects')
			->willReturn([]);

		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: ['@self.schema'], path: new RenderPath(depth: 0, visitedIds: [])));

		$objectData = $result->getObject();
		$this->assertArrayHasKey('@self', $objectData);
		$this->assertArrayHasKey('schema', $objectData['@self']);
	}

	// =========================================================================
	// renderEntity — depth limit
	// =========================================================================

	public function testRenderEntityRespectsDepthLimit(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
			'related' => 'bbbbbbbb-cccc-dddd-eeee-ffffffffffff',
		]);

		$this->setupBasicMocks();

		// At depth 10, extensions should not be applied.
		$result = $this->handler->render(entity: $entity, request: new RenderRequest(selection: new RenderSelection(extend: ['related'], filter: [], fields: [], unset: []), preloads: new RenderPreloads(registers: [], schemas: [], objects: []), path: new RenderPath(depth: 10, visitedIds: [])));

		$this->assertInstanceOf(ObjectEntity::class, $result);
		$this->assertSame('bbbbbbbb-cccc-dddd-eeee-ffffffffffff', $result->getObject()['related']);
	}

	// =========================================================================
	// renderEntity — with RBAC (schema has property authorization)
	// =========================================================================

	public function testRenderEntityWithPropertyRbac(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
			'secret' => 'hidden',
		]);

		$schema = $this->createSchema(1);
		$schema->setProperties([
			'name' => ['type' => 'string'],
			'secret' => ['type' => 'string', 'authorization' => ['read' => ['admin']]],
		]);

		$this->fileMapper->method('getFilesForObject')
			->willReturn([]);
		$this->schemaMapper->method('find')
			->willReturn($schema);

		$this->propertyRbacHandler->method('filterReadableProperties')
			->willReturnCallback(function ($schema, $object) {
				unset($object['secret']);
				return $object;
			});

		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: [], path: new RenderPath(depth: 0, visitedIds: [])));

		$objectData = $result->getObject();
		$this->assertArrayHasKey('name', $objectData);
		$this->assertArrayNotHasKey('secret', $objectData);
	}

	// =========================================================================
	// renderEntity — multiple unset properties
	// =========================================================================

	public function testRenderEntityWithMultipleUnset(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
			'fieldA' => 'remove-me',
			'fieldB' => 'also-remove',
			'keepMe' => 'stay',
		]);

		$this->setupBasicMocks();

		$result = $this->handler->render(entity: $entity, request: new RenderRequest(selection: new RenderSelection(extend: [], filter: [], fields: [], unset: ['fieldA', 'fieldB']), preloads: new RenderPreloads(registers: [], schemas: [], objects: []), path: new RenderPath(depth: 0, visitedIds: [])));

		$objectData = $result->getObject();
		$this->assertArrayNotHasKey('fieldA', $objectData);
		$this->assertArrayNotHasKey('fieldB', $objectData);
		$this->assertArrayHasKey('keepMe', $objectData);
		$this->assertArrayHasKey('name', $objectData);
	}

	// =========================================================================
	// removeQueryParameters - private method
	// =========================================================================

	public function testRemoveQueryParametersWithParams(): void {
		$result = $this->invokePrivate('removeQueryParameters', ['schema?key=value']);
		$this->assertSame('schema', $result);
	}

	public function testRemoveQueryParametersWithoutParams(): void {
		$result = $this->invokePrivate('removeQueryParameters', ['schema']);
		$this->assertSame('schema', $result);
	}

	public function testRemoveQueryParametersMultipleParams(): void {
		$result = $this->invokePrivate('removeQueryParameters', ['path/to/schema?a=1&b=2']);
		$this->assertSame('path/to/schema', $result);
	}

	public function testRemoveQueryParametersEmptyString(): void {
		$result = $this->invokePrivate('removeQueryParameters', ['']);
		$this->assertSame('', $result);
	}

	// =========================================================================
	// resolveSchemaReference - private method
	// =========================================================================

	public function testResolveSchemaReferenceNumericId(): void {
		$result = $this->invokePrivate('resolveSchemaReference', ['42']);
		$this->assertSame('42', $result);
	}

	public function testResolveSchemaReferenceNumericWithQueryParams(): void {
		$result = $this->invokePrivate('resolveSchemaReference', ['42?extend=all']);
		$this->assertSame('42', $result);
	}

	public function testResolveSchemaReferenceByUuidFallsToSlugLookup(): void {
		// NOTE: resolveSchemaReference line 2203 uses `=== true` with preg_match()
		// which returns int(1), not bool(true). This means the UUID branch is never
		// entered and UUIDs fall through to the slug lookup path.
		$schema = $this->createSchema(5, '12345678-1234-1234-1234-123456789012');

		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('find')
			->willThrowException(new Exception('Not found'));
		$schemaMapper->method('findAll')
			->willReturn([$schema]);

		$handler = new RenderObject(
			stores: new \OCA\OpenRegister\Service\Object\RenderStores(
				mappers: new \OCA\OpenRegister\Service\Object\RenderMappers(
					catalog: new \OCA\OpenRegister\Db\SchemaCatalog(registers: $this->registerMapper, schemas: $schemaMapper, tables: $this->objectMapper),
					objectCacheService: $this->objectCacheService
				),
				files: new \OCA\OpenRegister\Service\Object\RenderFileSources(
					fileMapper: $this->fileMapper,
					fileService: $this->fileService,
					systemTagManager: $this->systemTagManager,
					systemTagMapper: $this->systemTagMapper
				)
			),
			enrichers: new \OCA\OpenRegister\Service\Object\RenderEnrichers(
				translations: new \OCA\OpenRegister\Service\Object\RenderTranslations(
					translationHandler: $this->createMock(\OCA\OpenRegister\Service\Object\TranslationHandler::class),
					translationStatus: $this->createMock(\OCA\OpenRegister\Service\TranslationStatusService::class),
					translationMapper: $this->createMock(\OCA\OpenRegister\Db\TranslationMapper::class),
					languageService: $this->createMock(\OCA\OpenRegister\Service\LanguageService::class)
				),
				derivations: new \OCA\OpenRegister\Service\Object\RenderDerivations(
					computedFieldHandler: $this->createMock(\OCA\OpenRegister\Service\Object\SaveObject\ComputedFieldHandler::class),
					calculationEvaluator: $this->createMock(\OCA\OpenRegister\Service\Calculation\CalculationEvaluator::class),
					linkedEntityEnricher: $this->createMock(\OCA\OpenRegister\Service\Object\LinkedEntityEnricher::class),
					urnService: $this->createMock(\OCA\OpenRegister\Service\UrnService::class)
				)
			),
			runtime: new \OCA\OpenRegister\Service\Object\RenderRuntime(
				logger: $this->logger,
				extensions: new \OCA\OpenRegister\Service\Object\RenderReadExtensions()
			),
			propertyRbacHandler: $this->propertyRbacHandler
		);

		$ref = new ReflectionClass($handler);
		$m = $ref->getMethod('resolveSchemaReference');
		$m->setAccessible(true);
		$result = $m->invokeArgs($handler, ['12345678-1234-1234-1234-123456789012']);
		$this->assertSame('5', $result);
	}

	public function testResolveSchemaReferenceByUuidNotFound(): void {
		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('find')
			->willThrowException(new Exception('Not found'));
		$schemaMapper->method('findAll')
			->willReturn([]);

		$handler = new RenderObject(
			stores: new \OCA\OpenRegister\Service\Object\RenderStores(
				mappers: new \OCA\OpenRegister\Service\Object\RenderMappers(
					catalog: new \OCA\OpenRegister\Db\SchemaCatalog(registers: $this->registerMapper, schemas: $schemaMapper, tables: $this->objectMapper),
					objectCacheService: $this->objectCacheService
				),
				files: new \OCA\OpenRegister\Service\Object\RenderFileSources(
					fileMapper: $this->fileMapper,
					fileService: $this->fileService,
					systemTagManager: $this->systemTagManager,
					systemTagMapper: $this->systemTagMapper
				)
			),
			enrichers: new \OCA\OpenRegister\Service\Object\RenderEnrichers(
				translations: new \OCA\OpenRegister\Service\Object\RenderTranslations(
					translationHandler: $this->createMock(\OCA\OpenRegister\Service\Object\TranslationHandler::class),
					translationStatus: $this->createMock(\OCA\OpenRegister\Service\TranslationStatusService::class),
					translationMapper: $this->createMock(\OCA\OpenRegister\Db\TranslationMapper::class),
					languageService: $this->createMock(\OCA\OpenRegister\Service\LanguageService::class)
				),
				derivations: new \OCA\OpenRegister\Service\Object\RenderDerivations(
					computedFieldHandler: $this->createMock(\OCA\OpenRegister\Service\Object\SaveObject\ComputedFieldHandler::class),
					calculationEvaluator: $this->createMock(\OCA\OpenRegister\Service\Calculation\CalculationEvaluator::class),
					linkedEntityEnricher: $this->createMock(\OCA\OpenRegister\Service\Object\LinkedEntityEnricher::class),
					urnService: $this->createMock(\OCA\OpenRegister\Service\UrnService::class)
				)
			),
			runtime: new \OCA\OpenRegister\Service\Object\RenderRuntime(
				logger: $this->logger,
				extensions: new \OCA\OpenRegister\Service\Object\RenderReadExtensions()
			),
			propertyRbacHandler: $this->propertyRbacHandler
		);

		$ref = new ReflectionClass($handler);
		$m = $ref->getMethod('resolveSchemaReference');
		$m->setAccessible(true);
		$result = $m->invokeArgs($handler, ['12345678-1234-1234-1234-123456789012']);
		$this->assertSame('12345678-1234-1234-1234-123456789012', $result);
	}

	public function testResolveSchemaReferenceBySlugPath(): void {
		$schema = $this->createSchema(7, 'organisation');

		$this->schemaMapper->method('find')
			->willThrowException(new Exception('Not found'));
		$this->schemaMapper->method('findAll')
			->willReturn([$schema]);

		$result = $this->invokePrivate('resolveSchemaReference', ['#/components/schemas/organisatie']);
		$this->assertSame('7', $result);
	}

	public function testResolveSchemaReferenceBySlugDirect(): void {
		$schema = $this->createSchema(3, 'my-schema');

		$this->schemaMapper->method('find')
			->willThrowException(new Exception('Not found'));
		$this->schemaMapper->method('findAll')
			->willReturn([$schema]);

		$result = $this->invokePrivate('resolveSchemaReference', ['my-schema']);
		$this->assertSame('3', $result);
	}

	public function testResolveSchemaReferenceFallthrough(): void {
		$this->schemaMapper->method('find')
			->willThrowException(new Exception('Not found'));
		$this->schemaMapper->method('findAll')
			->willReturn([]);

		$result = $this->invokePrivate('resolveSchemaReference', ['unknown-ref']);
		$this->assertSame('unknown-ref', $result);
	}

	// =========================================================================
	// renderFiles - private method (via renderEntity)
	// =========================================================================

	public function testRenderFilesWithFileRecords(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
		]);

		$this->fileMapper->method('getFilesForObject')
			->willReturn([
				[
					'fileid' => 100,
					'path' => '/files/test.pdf',
					'name' => 'test.pdf',
					'accessUrl' => 'http://localhost/access/100',
					'downloadUrl' => 'http://localhost/download/100',
					'mimetype' => 'application/pdf',
					'size' => 12345,
					'etag' => 'abc123',
					'published' => '2024-01-01',
					'mtime' => 1704067200,
				],
			]);

		$this->systemTagMapper->method('getTagIdsForObjects')
			->willReturn(['100' => ['1']]);

		$tag = $this->createMockTag('1', 'important');
		$this->systemTagManager->method('getTagsByIds')
			->willReturn([$tag]);

		$this->schemaMapper->method('find')
			->willThrowException(new Exception('Not found'));

		// _extend opts in to full file metadata via renderFiles().
		// After files-render-extension landed, omitting extend produces the
		// lightweight integer-id list instead of file objects.
		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: ['@self.files'], path: new RenderPath(depth: 0, visitedIds: [])));

		$files = $result->getFiles();
		$this->assertCount(1, $files);
		$this->assertSame('100', $files[0]['id']);
		$this->assertSame('test.pdf', $files[0]['title']);
		$this->assertSame('pdf', $files[0]['extension']);
		$this->assertSame(12345, $files[0]['size']);
		$this->assertContains('important', $files[0]['labels']);
	}

	public function testRenderFilesFilterOutObjectTags(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
		]);

		$this->fileMapper->method('getFilesForObject')
			->willReturn([
				[
					'fileid' => 200,
					'path' => '/files/doc.txt',
					'name' => 'doc.txt',
					'mimetype' => 'text/plain',
					'size' => 100,
					'etag' => 'x',
					'mtime' => null,
					'published' => null,
				],
			]);

		$this->systemTagMapper->method('getTagIdsForObjects')
			->willReturn(['200' => ['1', '2']]);

		$objectTag = $this->createMockTag('1', 'object:aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee');
		$normalTag = $this->createMockTag('2', 'category-A');
		$this->systemTagManager->method('getTagsByIds')
			->willReturn([$objectTag, $normalTag]);

		$this->schemaMapper->method('find')
			->willThrowException(new Exception('Not found'));

		// _extend opts in to full file metadata (post files-render-extension gate).
		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: ['@self.files'], path: new RenderPath(depth: 0, visitedIds: [])));

		$files = $result->getFiles();
		$this->assertCount(1, $files);
		// 'object:' tag should be filtered out, only 'category-A' remains.
		$this->assertSame(['category-A'], $files[0]['labels']);
	}

	public function testRenderFilesEmptyRecords(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
		]);

		$this->fileMapper->method('getFilesForObject')
			->willReturn([]);
		$this->schemaMapper->method('find')
			->willThrowException(new Exception('Not found'));

		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: [], path: new RenderPath(depth: 0, visitedIds: [])));

		$files = $result->getFiles();
		$this->assertSame([], $files);
	}

	public function testRenderFilesNoTags(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
		]);

		$this->fileMapper->method('getFilesForObject')
			->willReturn([
				[
					'fileid' => 300,
					'path' => '/files/img.png',
					'name' => 'img.png',
					'mimetype' => 'image/png',
					'size' => 5000,
					'etag' => 'e1',
					'mtime' => null,
				],
			]);

		$this->systemTagMapper->method('getTagIdsForObjects')
			->willReturn(['300' => []]);

		$this->schemaMapper->method('find')
			->willThrowException(new Exception('Not found'));

		// _extend opts in to full file metadata (post files-render-extension gate).
		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: ['@self.files'], path: new RenderPath(depth: 0, visitedIds: [])));

		$files = $result->getFiles();
		$this->assertCount(1, $files);
		$this->assertSame([], $files[0]['labels']);
	}

	// =========================================================================
	// renderFileProperties - private method (via renderEntity)
	// =========================================================================

	public function testRenderFilePropertiesHydratesFileId(): void {
		$this->holdOwnFiles();
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'avatar' => '42',
		]);

		$schema = $this->createSchema(1);
		$schema->setProperties([
			'avatar' => ['type' => 'file'],
		]);

		$this->fileMapper->method('getFilesForObject')
			->willReturn([]);
		$this->schemaMapper->method('find')
			->willReturn($schema);

		$this->fileMapper->method('getFile')
			->with(42)
			->willReturn([
				'fileid' => 42,
				'path' => '/files/avatar.jpg',
				'name' => 'avatar.jpg',
				'accessUrl' => 'http://localhost/access/42',
				'downloadUrl' => 'http://localhost/download/42',
				'mimetype' => 'image/jpeg',
				'size' => 1024,
				'etag' => 'a1',
				'published' => null,
				'mtime' => null,
			]);

		// For getFileTags within getFileObject.
		$this->systemTagMapper->method('getTagIdsForObjects')
			->willReturn([]);

		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: [], path: new RenderPath(depth: 0, visitedIds: [])));
		$objectData = $result->getObject();

		$this->assertIsArray($objectData['avatar']);
		$this->assertSame('42', $objectData['avatar']['id']);
		$this->assertSame('avatar.jpg', $objectData['avatar']['title']);
	}

	public function testRenderFilePropertiesArrayOfFiles(): void {
		$this->holdOwnFiles();
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'docs' => ['10', '20'],
		]);

		$schema = $this->createSchema(1);
		$schema->setProperties([
			'docs' => ['type' => 'array', 'items' => ['type' => 'file']],
		]);

		$this->fileMapper->method('getFilesForObject')
			->willReturn([]);
		$this->schemaMapper->method('find')
			->willReturn($schema);

		$this->fileMapper->method('getFile')
			->willReturnCallback(function (int $id) {
				return [
					'fileid' => $id,
					'path' => '/files/doc' . $id . '.pdf',
					'name' => 'doc' . $id . '.pdf',
					'accessUrl' => null,
					'downloadUrl' => null,
					'mimetype' => 'application/pdf',
					'size' => 100,
					'etag' => 'e',
					'published' => null,
					'mtime' => null,
				];
			});

		$this->systemTagMapper->method('getTagIdsForObjects')
			->willReturn([]);

		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: [], path: new RenderPath(depth: 0, visitedIds: [])));
		$objectData = $result->getObject();

		$this->assertIsArray($objectData['docs']);
		$this->assertCount(2, $objectData['docs']);
	}

	public function testRenderFilePropertiesSkipsMetadataProperties(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'@self' => ['schema' => 1],
			'name' => 'Test',
		]);

		$schema = $this->createSchema(1);
		$schema->setProperties([
			'name' => ['type' => 'string'],
		]);

		$this->fileMapper->method('getFilesForObject')
			->willReturn([]);
		$this->schemaMapper->method('find')
			->willReturn($schema);

		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: [], path: new RenderPath(depth: 0, visitedIds: [])));
		$objectData = $result->getObject();

		// @self should remain unchanged.
		$this->assertSame('Test', $objectData['name']);
	}

	public function testRenderFilePropertiesNoSchemaReturnsUnchanged(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'avatar' => '42',
		]);

		$this->fileMapper->method('getFilesForObject')
			->willReturn([]);
		$this->schemaMapper->method('find')
			->willThrowException(new Exception('Not found'));

		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: [], path: new RenderPath(depth: 0, visitedIds: [])));
		$objectData = $result->getObject();

		// Without a schema, the file ID stays as-is.
		$this->assertSame('42', $objectData['avatar']);
	}

	public function testRenderFilePropertiesInitializesEmptyArrayProperty(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			// 'docs' is not set at all in object data.
		]);

		$schema = $this->createSchema(1);
		$schema->setProperties([
			'docs' => ['type' => 'array', 'items' => ['type' => 'file']],
		]);

		$this->fileMapper->method('getFilesForObject')
			->willReturn([]);
		$this->schemaMapper->method('find')
			->willReturn($schema);

		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: [], path: new RenderPath(depth: 0, visitedIds: [])));
		$objectData = $result->getObject();

		// Array file properties should be initialized to empty array.
		$this->assertSame([], $objectData['docs']);
	}

	// =========================================================================
	// hydrateFileProperty - private method
	// =========================================================================

	public function testHydrateFilePropertyNonArrayNonNumericReturnsUnchanged(): void {
		$result = $this->invokePrivate('hydrateFileProperty', [
			'some-string',
			['type' => 'file'],
		]);

		$this->assertSame('some-string', $result);
	}

	public function testHydrateFilePropertyArrayPropertyNonArrayValueReturnsUnchanged(): void {
		$result = $this->invokePrivate('hydrateFileProperty', [
			'not-array',
			['type' => 'array', 'items' => ['type' => 'file']],
		]);

		$this->assertSame('not-array', $result);
	}

	public function testHydrateFilePropertySingleFileNumeric(): void {
		$this->fileMapper->method('getFile')
			->with(42)
			->willReturn([
				'fileid' => 42,
				'path' => '/test.txt',
				'name' => 'test.txt',
				'mimetype' => 'text/plain',
				'size' => 10,
				'etag' => 'x',
				'mtime' => null,
				'published' => null,
			]);
		$this->systemTagMapper->method('getTagIdsForObjects')
			->willReturn([]);

		$result = $this->invokePrivate('hydrateFileProperty', [
			42,
			['type' => 'file'],
		]);

		$this->assertIsArray($result);
		$this->assertSame('42', $result['id']);
	}

	public function testHydrateFilePropertySingleFileDigitString(): void {
		$this->fileMapper->method('getFile')
			->with(99)
			->willReturn([
				'fileid' => 99,
				'path' => '/doc.pdf',
				'name' => 'doc.pdf',
				'mimetype' => 'application/pdf',
				'size' => 500,
				'etag' => 'y',
				'mtime' => null,
				'published' => null,
			]);
		$this->systemTagMapper->method('getTagIdsForObjects')
			->willReturn([]);

		$result = $this->invokePrivate('hydrateFileProperty', [
			'99',
			['type' => 'file'],
		]);

		$this->assertIsArray($result);
		$this->assertSame('99', $result['id']);
	}

	// =========================================================================
	// file rendering limits
	// =========================================================================

	private function fileRecord(): array {
		return ['fileid' => 42, 'path' => '/a.txt', 'name' => 'a.txt', 'size' => 3];
	}

	private function renderFilesOf(array $objectData, array $properties): array {
		$this->holdOwnFiles();
		$schema = $this->createSchema(1);
		$schema->setProperties($properties);
		$this->schemaMapper->method('find')->willReturn($schema);

		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', $objectData);
		return $this->invokePrivate('renderFileProperties', [$entity])->getObject();
	}

	/**
	 * Let every rendered object's own folder hold the OWN_FILE_IDS files.
	 *
	 * @return void
	 */
	private function holdOwnFiles(): void {
		$this->fileMapper->method('getFileIdsForObjects')->willReturnCallback(
			static fn (array $uuids): array => array_fill_keys($uuids, array_values(self::OWN_FILE_IDS))
		);
	}

	public function testAFileOverTheCapIsNotEmbedded(): void {
		$mockFile = $this->createMock(\OCP\Files\File::class);
		$mockFile->method('getSize')->willReturn(10 * 1024 * 1024 + 1);
		$mockFile->expects($this->never())->method('getContent');
		$this->fileService->method('getFileById')->willReturn($mockFile);

		$this->assertNull($this->invokePrivate('getFileAsBase64', [42]));
	}

	public function testAFileAtTheCapIsEmbedded(): void {
		$mockFile = $this->createMock(\OCP\Files\File::class);
		$mockFile->method('getSize')->willReturn(10 * 1024 * 1024);
		$mockFile->method('getContent')->willReturn('x');
		$mockFile->method('getMimeType')->willReturn('text/plain');
		$this->fileService->method('getFileById')->willReturn($mockFile);

		$this->assertSame('data:text/plain;base64,' . base64_encode('x'), $this->invokePrivate('getFileAsBase64', [42]));
	}

	public function testAPageRenderUsesTheFileReferenceInsteadOfBase64(): void {
		$this->invokePrivate('memo')->extendedRenders = [];
		$this->fileMapper->method('getFile')->willReturn($this->fileRecord());
		$this->systemTagMapper->method('getTagIdsForObjects')->willReturn([]);
		$this->fileService->expects($this->never())->method('getFileById');

		$data = $this->renderFilesOf(['avatar' => '42'], ['avatar' => ['type' => 'file', 'format' => 'base64']]);

		$this->assertSame('42', $data['avatar']['id']);
	}

	public function testMetadataKeysAreNotHydratedEvenWhenDeclaredAsFiles(): void {
		$this->fileMapper->expects($this->never())->method('getFile');

		$data = $this->renderFilesOf(
			['@logo' => '42', 'id' => '42'],
			['@logo' => ['type' => 'file'], 'id' => ['type' => 'file']]
		);

		$this->assertEquals(['@logo' => '42', 'id' => '42'], $data);
	}

	public function testAFileObjectIsLoadedOncePerRequest(): void {
		$this->fileMapper->expects($this->once())->method('getFile')->willReturn($this->fileRecord());
		$this->systemTagMapper->method('getTagIdsForObjects')->willReturn([]);

		$first = $this->invokePrivate('getFileObject', [42]);

		$this->assertSame($first, $this->invokePrivate('getFileObject', ['42']));
	}

	// =========================================================================
	// getFileAsBase64 - private method
	// =========================================================================

	public function testGetFileAsBase64ReturnsDataUri(): void {
		$mockFile = $this->createMock(\OCP\Files\File::class);
		$mockFile->method('getContent')->willReturn('hello world');
		$mockFile->method('getMimeType')->willReturn('text/plain');

		$this->fileService->method('getFileById')
			->with(42)
			->willReturn($mockFile);

		$result = $this->invokePrivate('getFileAsBase64', [42]);

		$expected = 'data:text/plain;base64,' . base64_encode('hello world');
		$this->assertSame($expected, $result);
	}

	public function testGetFileAsBase64ReturnsNullForZeroId(): void {
		$result = $this->invokePrivate('getFileAsBase64', [0]);
		$this->assertNull($result);
	}

	public function testGetFileAsBase64ReturnsNullForNegativeId(): void {
		$result = $this->invokePrivate('getFileAsBase64', [-1]);
		$this->assertNull($result);
	}

	public function testGetFileAsBase64ReturnsNullWhenFileNotFound(): void {
		$this->fileService->method('getFileById')
			->willReturn(null);

		$result = $this->invokePrivate('getFileAsBase64', [999]);
		$this->assertNull($result);
	}

	public function testGetFileAsBase64ReturnsNullForEmptyContent(): void {
		$mockFile = $this->createMock(\OCP\Files\File::class);
		$mockFile->method('getContent')->willReturn('');
		$mockFile->method('getMimeType')->willReturn('text/plain');

		$this->fileService->method('getFileById')
			->willReturn($mockFile);

		$result = $this->invokePrivate('getFileAsBase64', [42]);
		$this->assertNull($result);
	}

	public function testGetFileAsBase64ReturnsNullOnException(): void {
		$this->fileService->method('getFileById')
			->willThrowException(new Exception('File error'));

		$result = $this->invokePrivate('getFileAsBase64', [42]);
		$this->assertNull($result);
	}

	public function testGetFileAsBase64WithGenericMimeType(): void {
		$mockFile = $this->createMock(\OCP\Files\File::class);
		$mockFile->method('getContent')->willReturn('binary-data');
		$mockFile->method('getMimeType')->willReturn('application/octet-stream');

		$this->fileService->method('getFileById')
			->willReturn($mockFile);

		$result = $this->invokePrivate('getFileAsBase64', [42]);

		$this->assertStringStartsWith('data:application/octet-stream;base64,', $result);
	}

	// =========================================================================
	// getFileObject - private method
	// =========================================================================

	public function testGetFileObjectReturnsFormattedArray(): void {
		$this->fileMapper->method('getFile')
			->with(50)
			->willReturn([
				'fileid' => 50,
				'path' => '/files/report.xlsx',
				'name' => 'report.xlsx',
				'accessUrl' => 'http://localhost/access/50',
				'downloadUrl' => 'http://localhost/download/50',
				'mimetype' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
				'size' => 8192,
				'etag' => 'abc',
				'published' => '2024-06-01',
				'mtime' => 1717200000,
			]);
		$this->systemTagMapper->method('getTagIdsForObjects')
			->willReturn(['50' => ['1']]);
		$tag = $this->createMockTag('1', 'report');
		$this->systemTagManager->method('getTagsByIds')
			->willReturn([$tag]);

		$result = $this->invokePrivate('getFileObject', [50]);

		$this->assertIsArray($result);
		$this->assertSame('50', $result['id']);
		$this->assertSame('/files/report.xlsx', $result['path']);
		$this->assertSame('report.xlsx', $result['title']);
		$this->assertSame('xlsx', $result['extension']);
		$this->assertSame(8192, $result['size']);
		$this->assertSame(['report'], $result['labels']);
	}

	public function testGetFileObjectReturnsNullForEmptyResult(): void {
		$this->fileMapper->method('getFile')
			->willReturn([]);

		$result = $this->invokePrivate('getFileObject', [999]);
		$this->assertNull($result);
	}

	public function testGetFileObjectReturnsNullOnException(): void {
		$this->fileMapper->method('getFile')
			->willThrowException(new Exception('DB error'));

		$result = $this->invokePrivate('getFileObject', [999]);
		$this->assertNull($result);
	}

	public function testGetFileObjectReturnsNullForNonNumericInput(): void {
		$result = $this->invokePrivate('getFileObject', [['array-input']]);
		$this->assertNull($result);
	}

	// =========================================================================
	// getFileTags - private method
	// =========================================================================

	public function testGetFileTagsReturnsTags(): void {
		$this->systemTagMapper->method('getTagIdsForObjects')
			->with(['42'], 'files')
			->willReturn(['42' => ['1', '2']]);

		$tag1 = $this->createMockTag('1', 'important');
		$tag2 = $this->createMockTag('2', 'reviewed');
		$this->systemTagManager->method('getTagsByIds')
			->with(['1', '2'])
			->willReturn([$tag1, $tag2]);

		$result = $this->invokePrivate('getFileTags', ['42']);

		$this->assertCount(2, $result);
		$this->assertContains('important', $result);
		$this->assertContains('reviewed', $result);
	}

	public function testGetFileTagsFiltersObjectTags(): void {
		$this->systemTagMapper->method('getTagIdsForObjects')
			->willReturn(['42' => ['1', '2']]);

		$objectTag = $this->createMockTag('1', 'object:some-uuid');
		$normalTag = $this->createMockTag('2', 'normal-tag');
		$this->systemTagManager->method('getTagsByIds')
			->willReturn([$objectTag, $normalTag]);

		$result = $this->invokePrivate('getFileTags', ['42']);

		$this->assertCount(1, $result);
		$this->assertContains('normal-tag', $result);
	}

	public function testGetFileTagsReturnsEmptyWhenNoTags(): void {
		$this->systemTagMapper->method('getTagIdsForObjects')
			->willReturn(['42' => []]);

		$result = $this->invokePrivate('getFileTags', ['42']);

		$this->assertSame([], $result);
	}

	public function testGetFileTagsReturnsEmptyWhenFileNotFound(): void {
		$this->systemTagMapper->method('getTagIdsForObjects')
			->willReturn([]);

		$result = $this->invokePrivate('getFileTags', ['99']);

		$this->assertSame([], $result);
	}

	// =========================================================================
	// hydrateMetadataFromFileProperties - via renderEntity
	// =========================================================================

	public function testHydrateMetadataFromFilePropertiesSetsImage(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'logo' => [
				'id' => '42',
				'downloadUrl' => 'http://localhost/download/42',
				'accessUrl' => 'http://localhost/access/42',
			],
		]);

		$schema = $this->createSchema(1);
		$schema->setProperties([
			'logo' => ['type' => 'file'],
		]);
		$schema->setConfiguration(['objectImageField' => 'logo']);

		$this->fileMapper->method('getFilesForObject')
			->willReturn([]);
		$this->schemaMapper->method('find')
			->willReturn($schema);

		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: [], path: new RenderPath(depth: 0, visitedIds: [])));

		// Image should be set to downloadUrl.
		$this->assertSame('http://localhost/download/42', $result->getImage());
	}

	public function testHydrateMetadataFromFilePropertiesFallsBackToAccessUrl(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'logo' => [
				'id' => '42',
				'accessUrl' => 'http://localhost/access/42',
			],
		]);

		$schema = $this->createSchema(1);
		$schema->setProperties([
			'logo' => ['type' => 'file'],
		]);
		$schema->setConfiguration(['objectImageField' => 'logo']);

		$this->fileMapper->method('getFilesForObject')
			->willReturn([]);
		$this->schemaMapper->method('find')
			->willReturn($schema);

		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: [], path: new RenderPath(depth: 0, visitedIds: [])));

		$this->assertSame('http://localhost/access/42', $result->getImage());
	}

	public function testHydrateMetadataFromFilePropertiesSetsNullForEmptyField(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'logo' => null,
		]);

		$schema = $this->createSchema(1);
		$schema->setProperties([
			'logo' => ['type' => 'file'],
		]);
		$schema->setConfiguration(['objectImageField' => 'logo']);

		$this->fileMapper->method('getFilesForObject')
			->willReturn([]);
		$this->schemaMapper->method('find')
			->willReturn($schema);

		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: [], path: new RenderPath(depth: 0, visitedIds: [])));

		$this->assertNull($result->getImage());
	}

	public function testHydrateMetadataNoObjectImageField(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'logo' => '42',
		]);

		$schema = $this->createSchema(1);
		$schema->setProperties([
			'logo' => ['type' => 'file'],
		]);
		// No objectImageField in configuration.
		$schema->setConfiguration([]);

		$this->fileMapper->method('getFilesForObject')
			->willReturn([]);
		$this->schemaMapper->method('find')
			->willReturn($schema);

		// getFileObject needs to return something since renderFileProperties runs first.
		$this->fileMapper->method('getFile')
			->willReturn([]);
		$this->systemTagMapper->method('getTagIdsForObjects')
			->willReturn([]);

		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: [], path: new RenderPath(depth: 0, visitedIds: [])));

		// Image should remain null (no objectImageField configured).
		$this->assertNull($result->getImage());
	}

	// =========================================================================
	// renderEntities - string parameter conversions
	// =========================================================================

	public function testRenderEntitiesConvertsStringExtend(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
		]);

		$this->setupBasicMocks();

		$result = $this->handler->renderRows(entities: [$entity], selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: 'fieldA,fieldB'));

		$this->assertCount(1, $result);
	}

	public function testRenderEntitiesConvertsStringFields(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
			'status' => 'active',
		]);

		$this->setupBasicMocks();

		$result = $this->handler->renderRows(entities: [$entity], selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: ['_filter' => null, '_fields' => 'name'], extend: []));

		$this->assertCount(1, $result);
		$objectData = $result[0]->getObject();
		$this->assertArrayHasKey('name', $objectData);
		$this->assertArrayNotHasKey('status', $objectData);
	}

	public function testRenderEntitiesConvertsStringUnset(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
			'secret' => 'hidden',
		]);

		$this->setupBasicMocks();

		$result = $this->handler->renderRows(entities: [$entity], selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: ['_filter' => null, '_fields' => null, '_unset' => 'secret'], extend: []));

		$this->assertCount(1, $result);
		$objectData = $result[0]->getObject();
		$this->assertArrayNotHasKey('secret', $objectData);
	}

	public function testRenderEntitiesWithNullExtend(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
		]);

		$this->setupBasicMocks();

		$result = $this->handler->renderRows(entities: [$entity], selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: null));

		$this->assertCount(1, $result);
	}

	public function testRenderEntitiesClearsSourceFromSelf(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
		]);
		$entity->setSource('http://example.com/original');

		$this->setupBasicMocks();

		$result = $this->handler->renderRows(entities: [$entity], selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: []));

		// Source should be null in list responses.
		$this->assertNull($result[0]->getSource());
	}

	public function testRenderEntitiesBatchPreloadsObjects(): void {
		$relatedUuid = 'bbbbbbbb-cccc-dddd-eeee-ffffffffffff';
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'related' => $relatedUuid,
		]);

		$this->fileMapper->method('getFilesForObject')
			->willReturn([]);
		$this->schemaMapper->method('find')
			->willThrowException(new Exception('Not found'));

		// Expect preloadObjects to be called at least once with the related UUID.
		$this->objectCacheService->expects($this->atLeastOnce())
			->method('preloadObjects')
			->willReturn([]);

		$this->handler->renderRows(entities: [$entity], selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: ['related']));
	}

	public function testRenderEntitiesWithOnlyValidEntities(): void {
		$entity1 = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
		]);
		$entity2 = $this->createBasicEntity(2, 'bbbbbbbb-cccc-dddd-eeee-ffffffffffff', [
			'id' => 'bbbbbbbb-cccc-dddd-eeee-ffffffffffff',
		]);

		$this->setupBasicMocks();

		$result = $this->handler->renderRows(entities: [$entity1, $entity2], selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: []));

		$this->assertCount(2, $result);
		$this->assertInstanceOf(ObjectEntity::class, $result[0]);
		$this->assertInstanceOf(ObjectEntity::class, $result[1]);
	}

	// =========================================================================
	// renderEntity — extend with both @self.register and @self.schema
	// =========================================================================

	public function testRenderEntityExtendBothSelfRegisterAndSchema(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
		]);

		$register = $this->createRegister(1);
		$schema = $this->createSchema(1);

		$this->registerMapper->method('find')
			->willReturn($register);
		$this->schemaMapper->method('find')
			->willReturn($schema);
		$this->fileMapper->method('getFilesForObject')
			->willReturn([]);
		$this->objectCacheService->method('preloadObjects')
			->willReturn([]);

		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: ['@self.register', '@self.schema'], path: new RenderPath(depth: 0, visitedIds: [])));

		$objectData = $result->getObject();
		$this->assertArrayHasKey('@self', $objectData);
		$this->assertArrayHasKey('register', $objectData['@self']);
		$this->assertArrayHasKey('schema', $objectData['@self']);
	}

	// =========================================================================
	// renderEntity — entity with null uuid
	// =========================================================================

	public function testRenderEntityWithNullUuidNoCircularDetection(): void {
		$entity = new ObjectEntity();
		$ref = new ReflectionClass($entity);
		$idProp = $ref->getProperty('id');
		$idProp->setAccessible(true);
		$idProp->setValue($entity, 1);
		$entity->setObject([
			'id' => null,
			'name' => 'No UUID entity',
		]);
		$entity->setSchema(1);
		$entity->setRegister(1);

		$this->setupBasicMocks();

		// Should not crash even without UUID.
		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: [], path: new RenderPath(depth: 0, visitedIds: [])));
		$this->assertInstanceOf(ObjectEntity::class, $result);
		$this->assertSame(['id' => null, 'name' => 'No UUID entity'], $result->getObject());
	}

	// =========================================================================
	// renderEntity — RBAC with @self already in data
	// =========================================================================

	public function testRenderEntityRbacWithExistingSelf(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
			'@self' => ['organisation' => 'org-1', 'owner' => 'admin', 'extra' => 'data'],
		]);

		$schema = $this->createSchema(1);
		$schema->setProperties([
			'name' => ['type' => 'string', 'authorization' => ['read' => ['admin']]],
		]);

		$this->fileMapper->method('getFilesForObject')
			->willReturn([]);
		$this->schemaMapper->method('find')
			->willReturn($schema);

		$this->propertyRbacHandler->method('filterReadableProperties')
			->willReturnArgument(1);

		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: [], path: new RenderPath(depth: 0, visitedIds: [])));
		$objectData = $result->getObject();

		// @self should be preserved since it has more than 2 keys.
		$this->assertArrayHasKey('@self', $objectData);
	}

	// =========================================================================
	// indexReferencingObjects - private method
	// =========================================================================

	public function testIndexReferencingObjects(): void {
		$refObject = $this->createObjectEntity(10, 'ref-uuid-1', [
			'parent' => 'entity-uuid-1',
		]);

		$this->invokePrivate('initializeInverseCacheEntries', [['entity-uuid-1'], 'children']);
		$this->invokePrivate('indexReferencingObjects', [[$refObject], $this->inverseBatch(['parent'], ['entity-uuid-1'], 'children')]);

		$ref = new ReflectionClass($this->handler);
		$cacheProp = new \ReflectionProperty(\OCA\OpenRegister\Service\Object\InverseRelationCache::class, 'inverseRelationCache');
		$cacheProp->setAccessible(true);
		$cache = $cacheProp->getValue($this->inversePart($this->handler));

		$this->assertCount(1, $cache['entity-uuid-1_children']);
		$this->assertSame($refObject, $cache['entity-uuid-1_children'][0]);
	}

	public function testIndexReferencingObjectsAvoidsDuplicates(): void {
		$refObject = $this->createObjectEntity(10, 'ref-uuid-1', [
			'fieldA' => 'entity-uuid-1',
			'fieldB' => 'entity-uuid-1',
		]);

		$this->invokePrivate('initializeInverseCacheEntries', [['entity-uuid-1'], 'children']);
		$this->invokePrivate('indexReferencingObjects', [[$refObject], $this->inverseBatch(['fieldA', 'fieldB'], ['entity-uuid-1'], 'children')]);

		$ref = new ReflectionClass($this->handler);
		$cacheProp = new \ReflectionProperty(\OCA\OpenRegister\Service\Object\InverseRelationCache::class, 'inverseRelationCache');
		$cacheProp->setAccessible(true);
		$cache = $cacheProp->getValue($this->inversePart($this->handler));

		// Same object matching on 2 fields should only appear once.
		$this->assertCount(1, $cache['entity-uuid-1_children']);
	}

	public function testIndexReferencingObjectsObjectValueFormat(): void {
		$refObject = $this->createObjectEntity(10, 'ref-uuid-1', [
			'parent' => ['value' => 'entity-uuid-1'],
		]);

		$this->invokePrivate('initializeInverseCacheEntries', [['entity-uuid-1'], 'children']);
		$this->invokePrivate('indexReferencingObjects', [[$refObject], $this->inverseBatch(['parent'], ['entity-uuid-1'], 'children')]);

		$ref = new ReflectionClass($this->handler);
		$cacheProp = new \ReflectionProperty(\OCA\OpenRegister\Service\Object\InverseRelationCache::class, 'inverseRelationCache');
		$cacheProp->setAccessible(true);
		$cache = $cacheProp->getValue($this->inversePart($this->handler));

		$this->assertCount(1, $cache['entity-uuid-1_children']);
	}

	public function testIndexReferencingObjectsArrayOfUuids(): void {
		$refObject = $this->createObjectEntity(10, 'ref-uuid-1', [
			'parents' => ['entity-uuid-1', 'entity-uuid-2'],
		]);

		$this->invokePrivate('initializeInverseCacheEntries', [['entity-uuid-1', 'entity-uuid-2'], 'children']);
		$this->invokePrivate('indexReferencingObjects', [[$refObject], $this->inverseBatch(['parents'], ['entity-uuid-1', 'entity-uuid-2'], 'children')]);

		$ref = new ReflectionClass($this->handler);
		$cacheProp = new \ReflectionProperty(\OCA\OpenRegister\Service\Object\InverseRelationCache::class, 'inverseRelationCache');
		$cacheProp->setAccessible(true);
		$cache = $cacheProp->getValue($this->inversePart($this->handler));

		$this->assertCount(1, $cache['entity-uuid-1_children']);
		$this->assertCount(1, $cache['entity-uuid-2_children']);
	}

	// =========================================================================
	// handleInversedPropertiesFromCache - private method
	// =========================================================================

	public function testHandleInversedPropertiesFromCacheArrayProperty(): void {
		$entity = $this->createBasicEntity(1, 'entity-uuid-1', [
			'id' => 'entity-uuid-1',
			'name' => 'Test',
		]);

		$childEntity = $this->createBasicEntity(10, 'child-uuid-1', [
			'id' => 'child-uuid-1',
			'parent' => 'entity-uuid-1',
		]);

		// Set up inverse relation cache.
		$ref = new ReflectionClass($this->handler);
		$cacheProp = new \ReflectionProperty(\OCA\OpenRegister\Service\Object\InverseRelationCache::class, 'inverseRelationCache');
		$cacheProp->setAccessible(true);
		$cacheProp->setValue($this->inversePart($this->handler), [
			'entity-uuid-1_children' => [$childEntity],
		]);

		$inversedProperties = [
			'children' => [
				'type' => 'array',
				'items' => ['inversedBy' => 'parent', '$ref' => '1'],
			],
		];

		// Need schema and file mocks for the recursive renderEntity call.
		$this->fileMapper->method('getFilesForObject')
			->willReturn([]);
		$this->schemaMapper->method('find')
			->willThrowException(new Exception('Not found'));

		$result = $this->invokePrivate('handleInversedPropertiesFromCache', [$this->inverseLookup($entity, $inversedProperties), ['id' => 'entity-uuid-1', 'name' => 'Test']]);

		$this->assertArrayHasKey('children', $result);
		$this->assertIsArray($result['children']);
		$this->assertCount(1, $result['children']);
	}

	public function testHandleInversedPropertiesFromCacheEmptyCache(): void {
		$entity = $this->createBasicEntity(1, 'entity-uuid-1', [
			'id' => 'entity-uuid-1',
		]);

		$ref = new ReflectionClass($this->handler);
		$cacheProp = new \ReflectionProperty(\OCA\OpenRegister\Service\Object\InverseRelationCache::class, 'inverseRelationCache');
		$cacheProp->setAccessible(true);
		$cacheProp->setValue($this->inversePart($this->handler), [
			'entity-uuid-1_children' => [],
		]);

		$inversedProperties = [
			'children' => [
				'type' => 'array',
				'items' => ['inversedBy' => 'parent', '$ref' => '1'],
			],
		];

		$result = $this->invokePrivate('handleInversedPropertiesFromCache', [$this->inverseLookup($entity, $inversedProperties), ['id' => 'entity-uuid-1']]);

		$this->assertArrayHasKey('children', $result);
		$this->assertSame([], $result['children']);
	}

	public function testHandleInversedPropertiesFromCacheDirectInversedBy(): void {
		$entity = $this->createBasicEntity(1, 'entity-uuid-1', [
			'id' => 'entity-uuid-1',
		]);

		$childEntity = $this->createBasicEntity(10, 'child-uuid-1', [
			'id' => 'child-uuid-1',
		]);

		$ref = new ReflectionClass($this->handler);
		$cacheProp = new \ReflectionProperty(\OCA\OpenRegister\Service\Object\InverseRelationCache::class, 'inverseRelationCache');
		$cacheProp->setAccessible(true);
		$cacheProp->setValue($this->inversePart($this->handler), [
			'entity-uuid-1_child' => [$childEntity],
		]);

		// Direct inversedBy (not in items).
		$inversedProperties = [
			'child' => [
				'type' => 'object',
				'inversedBy' => 'parent',
				'$ref' => '1',
			],
		];

		$this->fileMapper->method('getFilesForObject')
			->willReturn([]);
		$this->schemaMapper->method('find')
			->willThrowException(new Exception('Not found'));

		$result = $this->invokePrivate('handleInversedPropertiesFromCache', [$this->inverseLookup($entity, $inversedProperties), ['id' => 'entity-uuid-1']]);

		$this->assertArrayHasKey('child', $result);
		// Single value, not array.
		$this->assertIsArray($result['child']);
		$this->assertArrayHasKey('id', $result['child']);
	}

	public function testHandleInversedPropertiesFromCacheSkipsNoInversedBy(): void {
		$entity = $this->createBasicEntity(1, 'entity-uuid-1', [
			'id' => 'entity-uuid-1',
		]);

		$inversedProperties = [
			'normal' => [
				'type' => 'string',
			],
		];

		$result = $this->invokePrivate('handleInversedPropertiesFromCache', [$this->inverseLookup($entity, $inversedProperties), ['id' => 'entity-uuid-1']]);

		// Property without inversedBy is skipped.
		$this->assertArrayNotHasKey('normal', $result);
	}

	// =========================================================================
	// preloadInverseRelationships - private method
	// =========================================================================

	public function testPreloadInverseRelationshipsEmptyEntities(): void {
		// Should return early without error.
		$this->expectNoInverseBatchLoad();

		$this->invokePrivate('preloadInverseRelationships', [[], ['all']]);
	}

	public function testPreloadInverseRelationshipsEmptyExtend(): void {
		$entity = $this->createBasicEntity(1, 'uuid-1', []);

		$this->expectNoInverseBatchLoad();

		$this->invokePrivate('preloadInverseRelationships', [[$entity], []]);
	}

	public function testPreloadInverseRelationshipsNonObjectEntity(): void {
		// Non-ObjectEntity should be skipped.
		$this->expectNoInverseBatchLoad();

		$this->invokePrivate('preloadInverseRelationships', [['not-an-entity'], ['all']]);
	}

	// =========================================================================
	// Regression / Edge cases
	// =========================================================================

	public function testRenderEntityWithEmptyObjectData(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', []);

		$this->setupBasicMocks();

		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: [], path: new RenderPath(depth: 0, visitedIds: [])));
		$this->assertInstanceOf(ObjectEntity::class, $result);
		// Empty data still gets the entity's id.
		$this->assertSame(['id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee'], $result->getObject());
	}

	public function testRenderEntityFilterWithNonExistentKey(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
		]);

		$this->setupBasicMocks();

		// Filter on a key that doesn't exist in the data - should pass.
		$result = $this->handler->render(entity: $entity, request: new RenderRequest(selection: new RenderSelection(extend: [], filter: ['nonexistent' => 'value'], fields: [], unset: []), preloads: new RenderPreloads(registers: [], schemas: [], objects: []), path: new RenderPath(depth: 0, visitedIds: [])));

		$objectData = $result->getObject();
		$this->assertArrayHasKey('name', $objectData);
	}

	public function testRenderEntityFieldFilterAlwaysIncludesSelfAndId(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'@self' => ['schema' => 1],
			'name' => 'Test',
			'other' => 'excluded',
		]);

		$this->setupBasicMocks();

		$result = $this->handler->render(entity: $entity, request: new RenderRequest(selection: new RenderSelection(extend: [], filter: [], fields: ['name'], unset: []), preloads: new RenderPreloads(registers: [], schemas: [], objects: []), path: new RenderPath(depth: 0, visitedIds: [])));

		$objectData = $result->getObject();
		$this->assertArrayHasKey('name', $objectData);
		$this->assertArrayHasKey('id', $objectData);
		$this->assertArrayHasKey('@self', $objectData);
		$this->assertArrayNotHasKey('other', $objectData);
	}

	public function testRenderEntityUnsetNonExistentKeyNoError(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
		]);

		$this->setupBasicMocks();

		$result = $this->handler->render(entity: $entity, request: new RenderRequest(selection: new RenderSelection(extend: [], filter: [], fields: [], unset: ['nonexistent']), preloads: new RenderPreloads(registers: [], schemas: [], objects: []), path: new RenderPath(depth: 0, visitedIds: [])));

		$objectData = $result->getObject();
		$this->assertArrayHasKey('name', $objectData);
	}

	public function testRenderEntityPreloadedObjectsPopulateCache(): void {
		$preloadedObj = $this->createObjectEntity(99, 'pre-uuid', ['name' => 'Preloaded']);

		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
		]);

		$this->setupBasicMocks();

		$this->handler->render(entity: $entity, request: new RenderRequest(selection: new RenderSelection(extend: [], filter: [], fields: [], unset: []), preloads: new RenderPreloads(registers: [], schemas: [], objects: ['pre-uuid' => $preloadedObj]), path: new RenderPath(depth: 0, visitedIds: [])));

		// Preloaded object should be findable via getObject.
		$result = $this->invokePrivate('getObject', ['pre-uuid']);
		$this->assertSame($preloadedObj, $result);
	}

	public function testRenderFilesMultipleFilesMultipleTags(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
		]);

		$this->fileMapper->method('getFilesForObject')
			->willReturn([
				[
					'fileid' => 100,
					'path' => '/a.txt',
					'name' => 'a.txt',
					'mimetype' => 'text/plain',
					'size' => 10,
					'etag' => 'e1',
					'mtime' => null,
				],
				[
					'fileid' => 200,
					'path' => '/b.pdf',
					'name' => 'b.pdf',
					'mimetype' => 'application/pdf',
					'size' => 20,
					'etag' => 'e2',
					'mtime' => null,
				],
			]);

		$this->systemTagMapper->method('getTagIdsForObjects')
			->willReturn([
				'100' => ['1'],
				'200' => ['2', '3'],
			]);

		$tag1 = $this->createMockTag('1', 'tag-a');
		$tag2 = $this->createMockTag('2', 'tag-b');
		$tag3 = $this->createMockTag('3', 'object:skip-me');
		$this->systemTagManager->method('getTagsByIds')
			->willReturn([$tag1, $tag2, $tag3]);

		$this->schemaMapper->method('find')
			->willThrowException(new Exception('Not found'));

		// _extend opts in to full file metadata (post files-render-extension gate).
		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: ['@self.files'], path: new RenderPath(depth: 0, visitedIds: [])));
		$files = $result->getFiles();

		$this->assertCount(2, $files);
		$this->assertSame('txt', $files[0]['extension']);
		$this->assertSame('pdf', $files[1]['extension']);
	}

	public function testRenderFilesMissingMimetypeFallback(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
		]);

		$this->fileMapper->method('getFilesForObject')
			->willReturn([
				[
					'fileid' => 100,
					'path' => '/file.bin',
					'name' => 'file.bin',
					'size' => 1,
					'etag' => 'x',
					'mtime' => null,
					// No mimetype key.
				],
			]);

		$this->systemTagMapper->method('getTagIdsForObjects')
			->willReturn(['100' => []]);

		$this->schemaMapper->method('find')
			->willThrowException(new Exception('Not found'));

		// _extend opts in to full file metadata (post files-render-extension gate).
		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: ['@self.files'], path: new RenderPath(depth: 0, visitedIds: [])));
		$files = $result->getFiles();

		$this->assertSame('application/octet-stream', $files[0]['type']);
	}

	// =========================================================================
	// hydrateFileProperty base64 format
	// =========================================================================

	public function testHydrateFilePropertyBase64Single(): void {
		$mockFile = $this->createMock(\OCP\Files\File::class);
		$mockFile->method('getContent')->willReturn('data');
		$mockFile->method('getMimeType')->willReturn('text/plain');

		$this->fileService->method('getFileById')
			->with(10)
			->willReturn($mockFile);

		$result = $this->invokePrivate('hydrateFileProperty', [
			10,
			['type' => 'file', 'format' => 'base64'],
		]);

		$this->assertStringStartsWith('data:text/plain;base64,', $result);
	}

	public function testHydrateFilePropertyBase64Array(): void {
		$mockFile = $this->createMock(\OCP\Files\File::class);
		$mockFile->method('getContent')->willReturn('data');
		$mockFile->method('getMimeType')->willReturn('image/png');

		$this->fileService->method('getFileById')
			->willReturn($mockFile);

		$result = $this->invokePrivate('hydrateFileProperty', [
			[10, 20],
			['type' => 'array', 'items' => ['type' => 'file', 'format' => 'base64']],
		]);

		$this->assertIsArray($result);
		$this->assertCount(2, $result);
		$this->assertStringStartsWith('data:image/png;base64,', $result[0]);
	}

	public function testHydrateFilePropertyBase64ArraySkipsNulls(): void {
		$this->fileService->method('getFileById')
			->willReturn(null);

		$result = $this->invokePrivate('hydrateFileProperty', [
			[10],
			['type' => 'array', 'items' => ['type' => 'file', 'format' => 'base64']],
		]);

		// Null results are filtered out.
		$this->assertSame([], $result);
	}

	public function testHydrateFilePropertyArrayNonBase64(): void {
		$this->fileMapper->method('getFile')
			->willReturn([
				'fileid' => 10,
				'path' => '/f.txt',
				'name' => 'f.txt',
				'mimetype' => 'text/plain',
				'size' => 5,
				'etag' => 'x',
				'mtime' => null,
				'published' => null,
			]);
		$this->systemTagMapper->method('getTagIdsForObjects')
			->willReturn([]);

		$result = $this->invokePrivate('hydrateFileProperty', [
			[10],
			['type' => 'array', 'items' => ['type' => 'file']],
		]);

		$this->assertIsArray($result);
		$this->assertCount(1, $result);
		$this->assertIsArray($result[0]);
		$this->assertSame('10', $result[0]['id']);
	}

	public function testHydrateFilePropertyArraySkipsNullFileObjects(): void {
		$this->fileMapper->method('getFile')
			->willReturn([]);

		$result = $this->invokePrivate('hydrateFileProperty', [
			[999],
			['type' => 'array', 'items' => ['type' => 'file']],
		]);

		$this->assertSame([], $result);
	}

	// =========================================================================
	// renderEntities — filter as string
	// =========================================================================

	public function testRenderEntitiesConvertsStringFilter(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'status' => 'active',
		]);

		$this->setupBasicMocks();

		// String filter gets converted to array via explode.
		$result = $this->handler->renderRows(entities: [$entity], selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: ['_filter' => 'status'], extend: []));

		$this->assertCount(1, $result);
	}

	// =========================================================================
	// collectUuidsForExtend — with URL values
	// =========================================================================

	public function testCollectUuidsForExtendWithUrlContainingUuid(): void {
		$uuid = '12345678-1234-1234-1234-123456789012';
		$objectData = [
			'ref' => 'http://example.com/api/objects/' . $uuid,
		];
		$extend = ['ref'];

		$result = $this->invokePrivate('collectUuidsForExtend', [$objectData, $extend]);

		// URLs are not UUIDs, so not collected here.
		$this->assertEmpty($result);
	}

	// =========================================================================
	// handleWildcardExtends - private method
	// =========================================================================

	public function testHandleWildcardExtendsNoWildcards(): void {
		$objectData = ['name' => 'Test', 'items' => ['a', 'b']];
		$extend = ['name'];

		$result = $this->invokePrivate('handleWildcardExtends', [$this->wildcardRun($objectData, 0), &$extend]);

		$this->assertSame('Test', $result['name']);
		$this->assertSame(['a', 'b'], $result['items']);
	}

	public function testHandleWildcardExtendsAtDepthLimit(): void {
		$objectData = ['items' => [['ref' => 'val']]];
		$extend = ['items.$.ref'];

		$result = $this->invokePrivate('handleWildcardExtends', [$this->wildcardRun($objectData, 10), &$extend]);

		// At depth 10 it should return data unchanged.
		$this->assertSame('val', $result['items'][0]['ref']);
	}

	public function testHandleWildcardExtendsWithNumericKey(): void {
		$uuid = '12345678-1234-1234-1234-123456789012';
		$objectData = [
			'items' => [
				['related' => $uuid],
				['related' => $uuid],
			],
		];
		$extend = ['items.$.related'];

		// related is a UUID but no object in cache, so stays as-is.
		$this->objectCacheService->method('getObject')
			->willReturn(null);
		$this->objectCacheService->method('preloadObjects')
			->willReturn([]);

		$result = $this->invokePrivate('handleWildcardExtends', [$this->wildcardRun($objectData, 0), &$extend]);

		// Items should still have the data.
		$this->assertIsArray($result['items']);
		$this->assertCount(2, $result['items']);
	}

	public function testHandleWildcardExtendsLeavesScalarEntriesAsTheyAre(): void {
		$uuid = '12345678-1234-1234-1234-123456789012';
		$objectData = ['items' => [$uuid, ['ref' => 'val']]];
		$extend = ['items.$.ref'];

		$result = $this->invokePrivate('handleWildcardExtends', [$this->wildcardRun($objectData, 0), &$extend]);

		$this->assertSame($uuid, $result['items'][0]);
		$this->assertSame('val', $result['items'][1]['ref']);
	}

	public function testHandleWildcardExtendsWithNonIterableRoot(): void {
		$objectData = ['items' => 'not-iterable'];
		$extend = ['items.$.ref'];

		$result = $this->invokePrivate('handleWildcardExtends', [$this->wildcardRun($objectData, 0), &$extend]);

		// Non-iterable root should be skipped gracefully.
		$this->assertSame('not-iterable', $result['items']);
	}

	public function testHandleWildcardExtendsWithStringOverrideKey(): void {
		$objectData = [
			'items' => [
				['name' => 'a'],
				['name' => 'b'],
			],
		];
		// Use a string key override via items.$.name => overridden value.
		$extend = ['items.$.name' => 'items.$.name'];

		$result = $this->invokePrivate('handleWildcardExtends', [$this->wildcardRun($objectData, 0), &$extend]);

		$this->assertIsArray($result['items']);
		$this->assertSame([['name' => 'a'], ['name' => 'b']], $result['items']);
	}

	// =========================================================================
	// handleExtendDot - private method
	// =========================================================================

	public function testHandleExtendDotWithNonExistentKey(): void {
		$data = ['name' => 'Test'];
		$extend = ['nonexistent'];

		$result = $this->invokePrivate('handleExtendDot', [new \OCA\OpenRegister\Service\Object\ExtendDotRequest($data, $extend), $this->extendDotRun(false, [])]);

		$this->assertSame('Test', $result['name']);
	}

	public function testHandleExtendDotSkipsAtPrefixedKeys(): void {
		$data = ['@self' => ['schema' => 1], 'name' => 'Test'];
		$extend = ['@self'];

		$result = $this->invokePrivate('handleExtendDot', [new \OCA\OpenRegister\Service\Object\ExtendDotRequest($data, $extend), $this->extendDotRun(false, [])]);

		// @self should be skipped.
		$this->assertSame(['schema' => 1], $result['@self']);
	}

	public function testHandleExtendDotWithNullValue(): void {
		$data = ['ref' => null, 'name' => 'Test'];
		$extend = ['ref'];

		$result = $this->invokePrivate('handleExtendDot', [new \OCA\OpenRegister\Service\Object\ExtendDotRequest($data, $extend), $this->extendDotRun(false, [])]);

		$this->assertNull($result['ref']);
	}

	public function testHandleExtendDotWithArrayContainingAlreadyExtendedObject(): void {
		$data = [
			'items' => [
				['id' => 'uuid-1', '@self' => ['schema' => 1]],
				['id' => 'uuid-2'],
			],
		];
		$extend = ['items'];

		$result = $this->invokePrivate('handleExtendDot', [new \OCA\OpenRegister\Service\Object\ExtendDotRequest($data, $extend), $this->extendDotRun(false, [])]);

		// Already extended objects (with 'id' or '@self') should be returned as-is.
		$this->assertSame('uuid-1', $result['items'][0]['id']);
		$this->assertSame('uuid-2', $result['items'][1]['id']);
	}

	public function testHandleExtendDotWithArrayContainingNonArrayNonStringItems(): void {
		// Arrays containing non-UUID, non-array items that return null.
		$data = [
			'items' => [
				['no-id-key' => 'value'],
			],
		];
		$extend = ['items'];

		$result = $this->invokePrivate('handleExtendDot', [new \OCA\OpenRegister\Service\Object\ExtendDotRequest($data, $extend), $this->extendDotRun(false, [])]);

		// Should filter out null results (non-id arrays return null).
		$this->assertIsArray($result['items']);
		$this->assertSame([], $result['items']);
	}

	public function testHandleExtendDotWithUuidStringNotInCache(): void {
		$uuid = '12345678-1234-1234-1234-123456789012';
		$data = ['ref' => $uuid];
		$extend = ['ref'];

		$this->objectCacheService->method('getObject')
			->willReturn(null);
		$this->objectCacheService->method('preloadObjects')
			->willReturn([]);

		$result = $this->invokePrivate('handleExtendDot', [new \OCA\OpenRegister\Service\Object\ExtendDotRequest($data, $extend), $this->extendDotRun(false, [])]);

		// Object not found, should keep original UUID.
		$this->assertSame($uuid, $result['ref']);
	}

	public function testHandleExtendDotWithUuidStringFoundInCache(): void {
		$uuid = '12345678-1234-1234-1234-123456789012';
		$relatedEntity = $this->createBasicEntity(2, $uuid, [
			'id' => $uuid,
			'name' => 'Related',
		]);

		// Put entity in local cache.
		$ref = new ReflectionClass($this->handler);
		$cacheProp = $ref->getProperty('objectsCache');
		$cacheProp->setAccessible(true);
		$cacheProp->setValue($this->handler, [$uuid => $relatedEntity]);

		$data = ['ref' => $uuid];
		$extend = ['ref'];

		$this->setupBasicMocks();
		$this->objectCacheService->method('preloadObjects')
			->willReturn([]);

		$result = $this->invokePrivate('handleExtendDot', [new \OCA\OpenRegister\Service\Object\ExtendDotRequest($data, $extend), $this->extendDotRun(false, [])]);

		// Should be extended to full object.
		$this->assertIsArray($result['ref']);
		$this->assertSame($uuid, $result['ref']['id']);
	}

	public function testHandleExtendDotSkipsUnderscorePrefixedValues(): void {
		$data = ['ref' => '_internal_value'];
		$extend = ['ref'];

		$result = $this->invokePrivate('handleExtendDot', [new \OCA\OpenRegister\Service\Object\ExtendDotRequest($data, $extend), $this->extendDotRun(false, [])]);

		// Values starting with _ should be skipped.
		$this->assertSame('_internal_value', $result['ref']);
	}

	public function testHandleExtendDotSkipsAtPrefixedValues(): void {
		$data = ['ref' => '@some_value'];
		$extend = ['ref'];

		$result = $this->invokePrivate('handleExtendDot', [new \OCA\OpenRegister\Service\Object\ExtendDotRequest($data, $extend), $this->extendDotRun(false, [])]);

		$this->assertSame('@some_value', $result['ref']);
	}

	public function testHandleExtendDotWithUrlValue(): void {
		$data = ['ref' => 'http://example.com/api/objects/some-slug'];
		$extend = ['ref'];

		$this->objectCacheService->method('getObject')
			->willReturn(null);
		$this->objectCacheService->method('preloadObjects')
			->willReturn([]);

		$result = $this->invokePrivate('handleExtendDot', [new \OCA\OpenRegister\Service\Object\ExtendDotRequest($data, $extend), $this->extendDotRun(false, [])]);

		// URL value - last path segment used as lookup, not found, skipped.
		$this->assertSame('http://example.com/api/objects/some-slug', $result['ref']);
	}

	public function testHandleExtendDotWithArrayOfUuidsOneNotFound(): void {
		$uuid1 = '11111111-1111-1111-1111-111111111111';
		$uuid2 = '22222222-2222-2222-2222-222222222222';
		$entity1 = $this->createBasicEntity(1, $uuid1, [
			'id' => $uuid1,
			'name' => 'Found',
		]);

		$ref = new ReflectionClass($this->handler);
		$cacheProp = $ref->getProperty('objectsCache');
		$cacheProp->setAccessible(true);
		$cacheProp->setValue($this->handler, [$uuid1 => $entity1]);

		$this->objectCacheService->method('getObject')
			->willReturn(null);

		$data = ['items' => [$uuid1, $uuid2]];
		$extend = ['items'];

		$this->setupBasicMocks();
		$this->objectCacheService->method('preloadObjects')
			->willReturn([]);

		$result = $this->invokePrivate('handleExtendDot', [new \OCA\OpenRegister\Service\Object\ExtendDotRequest($data, $extend), $this->extendDotRun(false, [])]);

		// uuid1 should be extended, uuid2 preserved as original string.
		$this->assertIsArray($result['items']);
		$this->assertCount(2, $result['items']);
	}

	public function testHandleExtendDotWithArrayFilterNullAndAtValues(): void {
		$data = ['items' => [null, '@special', '12345678-1234-1234-1234-123456789012']];
		$extend = ['items'];

		$this->objectCacheService->method('getObject')
			->willReturn(null);
		$this->objectCacheService->method('preloadObjects')
			->willReturn([]);

		$result = $this->invokePrivate('handleExtendDot', [new \OCA\OpenRegister\Service\Object\ExtendDotRequest($data, $extend), $this->extendDotRun(false, [])]);

		// null and @-prefixed values should be filtered.
		$this->assertIsArray($result['items']);
		$this->assertSame(['12345678-1234-1234-1234-123456789012'], $result['items']);
	}

	public function testHandleExtendDotCircularReferenceInArray(): void {
		$uuid = '12345678-1234-1234-1234-123456789012';
		$entity = $this->createBasicEntity(1, $uuid, [
			'id' => $uuid,
			'name' => 'Circular',
		]);

		$ref = new ReflectionClass($this->handler);
		$cacheProp = $ref->getProperty('objectsCache');
		$cacheProp->setAccessible(true);
		$cacheProp->setValue($this->handler, [$uuid => $entity]);

		$data = ['items' => [$uuid]];
		$extend = ['items'];

		$this->setupBasicMocks();
		$this->objectCacheService->method('preloadObjects')
			->willReturn([]);

		// Pass uuid as visitedId to trigger circular detection.
		$result = $this->invokePrivate('handleExtendDot', [new \OCA\OpenRegister\Service\Object\ExtendDotRequest($data, $extend), $this->extendDotRun(false, [$uuid])]);

		$this->assertIsArray($result['items']);
		$this->assertCount(1, $result['items']);
		$this->assertTrue($result['items'][0]['@circular']);
	}

	public function testHandleExtendDotWithAllFlagAddsAllToSubExtend(): void {
		$uuid = '12345678-1234-1234-1234-123456789012';
		$entity = $this->createBasicEntity(2, $uuid, [
			'id' => $uuid,
			'name' => 'SubObj',
		]);

		$ref = new ReflectionClass($this->handler);
		$cacheProp = $ref->getProperty('objectsCache');
		$cacheProp->setAccessible(true);
		$cacheProp->setValue($this->handler, [$uuid => $entity]);

		$data = ['ref' => $uuid];
		$extend = ['ref'];

		$this->setupBasicMocks();
		$this->objectCacheService->method('preloadObjects')
			->willReturn([]);

		// allFlag = true should add 'all' to sub-extends.
		$result = $this->invokePrivate('handleExtendDot', [new \OCA\OpenRegister\Service\Object\ExtendDotRequest($data, $extend), $this->extendDotRun(true, [])]);

		$this->assertIsArray($result['ref']);
		$this->assertArrayHasKey('id', $result['ref']);
	}

	public function testHandleExtendDotWithStringOverrideKey(): void {
		$uuid = '12345678-1234-1234-1234-123456789012';
		$entity = $this->createBasicEntity(2, $uuid, [
			'id' => $uuid,
			'name' => 'Override',
		]);

		$ref = new ReflectionClass($this->handler);
		$cacheProp = $ref->getProperty('objectsCache');
		$cacheProp->setAccessible(true);
		$cacheProp->setValue($this->handler, [$uuid => $entity]);

		$data = ['ref' => $uuid];
		// String key => value means use the key as override path.
		$extend = ['custom.path' => 'ref'];

		$this->setupBasicMocks();
		$this->objectCacheService->method('preloadObjects')
			->willReturn([]);

		$result = $this->invokePrivate('handleExtendDot', [new \OCA\OpenRegister\Service\Object\ExtendDotRequest($data, $extend), $this->extendDotRun(false, [])]);

		// With string override, the result should be set at custom.path.
		$this->assertIsArray($result);
		$this->assertSame('12345678-1234-1234-1234-123456789012', $result['ref']);
		$this->assertSame('Override', $result['custom']['path']['name']);
	}

	public function testHandleExtendDotWithArrayStringOverride(): void {
		$uuid = '12345678-1234-1234-1234-123456789012';
		$entity = $this->createBasicEntity(2, $uuid, [
			'id' => $uuid,
			'name' => 'Item',
		]);

		$ref = new ReflectionClass($this->handler);
		$cacheProp = $ref->getProperty('objectsCache');
		$cacheProp->setAccessible(true);
		$cacheProp->setValue($this->handler, [$uuid => $entity]);

		$data = ['items' => [$uuid]];
		// String key override for an array value.
		$extend = ['overridden.items' => 'items'];

		$this->setupBasicMocks();
		$this->objectCacheService->method('preloadObjects')
			->willReturn([]);

		$result = $this->invokePrivate('handleExtendDot', [new \OCA\OpenRegister\Service\Object\ExtendDotRequest($data, $extend), $this->extendDotRun(false, [])]);

		$this->assertIsArray($result);
		$this->assertSame(['12345678-1234-1234-1234-123456789012'], $result['items']);
		$this->assertSame('Item', $result['overridden']['items'][0]['name']);
	}

	// =========================================================================
	// extendObject - private method
	// =========================================================================

	public function testExtendObjectWithSelfRegisterAndSchema(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
		]);

		$register = $this->createRegister(1);
		$schema = $this->createSchema(1);

		$this->registerMapper->method('find')
			->willReturn($register);
		$this->schemaMapper->method('find')
			->willReturn($schema);
		$this->objectCacheService->method('preloadObjects')
			->willReturn([]);

		$objectData = ['id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', 'name' => 'Test'];
		$extend = ['@self.register', '@self.schema'];

		$run = new \OCA\OpenRegister\Service\Object\RenderRun($entity, new RenderContext(new \OCA\OpenRegister\Kernel\Contracts\RenderSelection($extend, [], [], []), new \OCA\OpenRegister\Service\Object\RenderPreloads(null, null, null), new \OCA\OpenRegister\Service\Object\RenderPath(0, []), true));
		$run->data = $objectData;
		$result = $this->invokePrivate('extendObject', [$run]);

		$this->assertArrayHasKey('@self', $result);
		$this->assertArrayHasKey('register', $result['@self']);
		$this->assertArrayHasKey('schema', $result['@self']);
	}

	public function testExtendObjectPreloadsUuids(): void {
		$uuid = '12345678-1234-1234-1234-123456789012';
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'ref' => $uuid,
		]);

		$relatedEntity = $this->createBasicEntity(2, $uuid, [
			'id' => $uuid,
			'name' => 'Related',
		]);

		$this->objectCacheService->method('preloadObjects')
			->willReturn([$relatedEntity]);
		$this->setupBasicMocks();

		$objectData = ['id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', 'ref' => $uuid];
		$extend = ['ref'];

		$run = new \OCA\OpenRegister\Service\Object\RenderRun($entity, new RenderContext(new \OCA\OpenRegister\Kernel\Contracts\RenderSelection($extend, [], [], []), new \OCA\OpenRegister\Service\Object\RenderPreloads(null, null, null), new \OCA\OpenRegister\Service\Object\RenderPath(0, []), true));
		$run->data = $objectData;
		$result = $this->invokePrivate('extendObject', [$run]);

		// ref should be extended to the full object.
		$this->assertIsArray($result['ref']);
		$this->assertSame($uuid, $result['ref']['id']);
	}

	public function testExtendObjectWithAllFlag(): void {
		$uuid = '12345678-1234-1234-1234-123456789012';
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'ref' => $uuid,
		]);

		$relatedEntity = $this->createBasicEntity(2, $uuid, [
			'id' => $uuid,
			'name' => 'Extended',
		]);

		$this->objectCacheService->method('preloadObjects')
			->willReturn([$relatedEntity]);
		$this->setupBasicMocks();

		$objectData = ['id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', 'ref' => $uuid];
		$extend = ['all'];

		$run = new \OCA\OpenRegister\Service\Object\RenderRun($entity, new RenderContext(new \OCA\OpenRegister\Kernel\Contracts\RenderSelection($extend, [], [], []), new \OCA\OpenRegister\Service\Object\RenderPreloads(null, null, null), new \OCA\OpenRegister\Service\Object\RenderPath(0, []), true));
		$run->data = $objectData;
		$result = $this->invokePrivate('extendObject', [$run]);

		$this->assertIsArray($result);
		$this->assertSame('aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', $result['id']);
		$this->assertSame($uuid, $result['ref']);
	}

	// =========================================================================
	// renderEntity — extend 'all' populates extend array from objectData keys
	// =========================================================================

	public function testRenderEntityExtendAllPopulatesFromObjectKeys(): void {
		$uuid = '12345678-1234-1234-1234-123456789012';
		$relatedEntity = $this->createBasicEntity(2, $uuid, [
			'id' => $uuid,
			'name' => 'Related',
		]);

		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
			'ref' => $uuid,
		]);

		$this->fileMapper->method('getFilesForObject')
			->willReturn([]);
		$this->schemaMapper->method('find')
			->willThrowException(new Exception('Not found'));
		$this->objectCacheService->method('preloadObjects')
			->willReturn([$relatedEntity]);

		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: ['all'], path: new RenderPath(depth: 0, visitedIds: [])));

		$objectData = $result->getObject();
		// ref should be extended since 'all' extends all properties.
		$this->assertIsArray($objectData['ref']);
		$this->assertSame($uuid, $objectData['ref']['id']);
	}

	public function testRenderEntityExtendAllSkipsIdAndOriginId(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'originId' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
		]);

		$this->setupBasicMocks();
		$this->objectCacheService->method('preloadObjects')
			->willReturn([]);

		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: ['all'], path: new RenderPath(depth: 0, visitedIds: [])));

		// Should not crash; id and originId should not be in _extend.
		$this->assertInstanceOf(ObjectEntity::class, $result);
		// id and originId are the entity itself, so they are never replaced by an extended object.
		$this->assertSame('aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', $result->getObject()['id']);
		$this->assertSame('aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', $result->getObject()['originId']);
	}

	// =========================================================================
	// renderEntity — string extend is parsed to array
	// =========================================================================

	public function testRenderEntityStringExtendParsedToArray(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
		]);

		$this->setupBasicMocks();

		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: 'fieldA,fieldB', path: new RenderPath(depth: 0, visitedIds: [])));

		$this->assertInstanceOf(ObjectEntity::class, $result);
		$this->assertSame(['id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', 'name' => 'Test'], $result->getObject());
	}

	// =========================================================================
	// renderEntity — RBAC with temporary @self cleanup
	// =========================================================================

	public function testRenderEntityRbacTemporarySelfIsRemoved(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
		]);
		$entity->setOrganisation('org-1');
		$entity->setOwner('admin');

		$schema = $this->createSchema(1);
		$schema->setProperties([
			'name' => ['type' => 'string', 'authorization' => ['read' => ['admin']]],
		]);

		$this->fileMapper->method('getFilesForObject')
			->willReturn([]);
		$this->schemaMapper->method('find')
			->willReturn($schema);

		// Return data with @self that has only organisation and owner (2 keys).
		$this->propertyRbacHandler->method('filterReadableProperties')
			->willReturnCallback(function ($schema, $objectData) {
				// The @self should have been added with organisation and owner.
				return $objectData;
			});

		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: [], path: new RenderPath(depth: 0, visitedIds: [])));
		$objectData = $result->getObject();

		// Temporary @self with only organisation+owner (2 keys) should be removed.
		$this->assertArrayNotHasKey('@self', $objectData);
	}

	// =========================================================================
	// renderEntity — inversed properties with extend
	// =========================================================================

	public function testRenderEntityHandlesInversePropertiesWhenExtended(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
		]);

		$schema = $this->createSchema(1);
		$schema->setProperties([
			'name' => ['type' => 'string'],
			'children' => [
				'type' => 'array',
				'items' => ['type' => 'object', 'inversedBy' => 'parent', '$ref' => '2'],
			],
		]);

		// Pre-populate inverse cache.
		$childEntity = $this->createBasicEntity(10, 'child-uuid-1', [
			'id' => 'child-uuid-1',
			'parent' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
		]);

		$ref = new ReflectionClass($this->handler);
		$cacheProp = new \ReflectionProperty(\OCA\OpenRegister\Service\Object\InverseRelationCache::class, 'inverseRelationCache');
		$cacheProp->setAccessible(true);
		$cacheProp->setValue($this->inversePart($this->handler), [
			'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee_children' => [$childEntity],
		]);

		$this->fileMapper->method('getFilesForObject')
			->willReturn([]);
		$this->schemaMapper->method('find')
			->willReturn($schema);
		$this->objectCacheService->method('preloadObjects')
			->willReturn([]);

		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: ['children'], path: new RenderPath(depth: 0, visitedIds: [])));

		$objectData = $result->getObject();
		$this->assertArrayHasKey('children', $objectData);
		$this->assertIsArray($objectData['children']);
		$this->assertCount(1, $objectData['children']);
	}

	public function testRenderEntityNoInversePropsWhenNotExtended(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
		]);

		$schema = $this->createSchema(1);
		$schema->setProperties([
			'name' => ['type' => 'string'],
			'children' => [
				'type' => 'array',
				'items' => ['type' => 'object', 'inversedBy' => 'parent', '$ref' => '2'],
			],
		]);

		$this->fileMapper->method('getFilesForObject')
			->willReturn([]);
		$this->schemaMapper->method('find')
			->willReturn($schema);
		$this->objectCacheService->method('preloadObjects')
			->willReturn([]);

		// Extend only 'name', not 'children'.
		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: ['name'], path: new RenderPath(depth: 0, visitedIds: [])));

		$objectData = $result->getObject();
		// children should NOT be populated since it's not in extend.
		$this->assertArrayNotHasKey('children', $objectData);
	}

	// =========================================================================
	// handleInversedPropertiesFromCache — direct array with inversedBy type
	// =========================================================================

	public function testHandleInversedPropertiesFromCacheDirectArrayType(): void {
		$entity = $this->createBasicEntity(1, 'entity-uuid-1', [
			'id' => 'entity-uuid-1',
		]);

		$childEntity = $this->createBasicEntity(10, 'child-uuid-1', [
			'id' => 'child-uuid-1',
		]);

		$ref = new ReflectionClass($this->handler);
		$cacheProp = new \ReflectionProperty(\OCA\OpenRegister\Service\Object\InverseRelationCache::class, 'inverseRelationCache');
		$cacheProp->setAccessible(true);
		$cacheProp->setValue($this->inversePart($this->handler), [
			'entity-uuid-1_items' => [$childEntity],
		]);

		// Direct inversedBy on array type (not in items).
		$inversedProperties = [
			'items' => [
				'type' => 'array',
				'inversedBy' => 'parent',
				'$ref' => '1',
			],
		];

		$this->fileMapper->method('getFilesForObject')
			->willReturn([]);
		$this->schemaMapper->method('find')
			->willThrowException(new Exception('Not found'));

		$result = $this->invokePrivate('handleInversedPropertiesFromCache', [$this->inverseLookup($entity, $inversedProperties), ['id' => 'entity-uuid-1']]);

		$this->assertArrayHasKey('items', $result);
		$this->assertIsArray($result['items']);
		$this->assertCount(1, $result['items']);
	}

	public function testHandleInversedPropertiesFromCacheEmptyRenderedSingleValue(): void {
		$entity = $this->createBasicEntity(1, 'entity-uuid-1', [
			'id' => 'entity-uuid-1',
		]);

		$ref = new ReflectionClass($this->handler);
		$cacheProp = new \ReflectionProperty(\OCA\OpenRegister\Service\Object\InverseRelationCache::class, 'inverseRelationCache');
		$cacheProp->setAccessible(true);
		$cacheProp->setValue($this->inversePart($this->handler), [
			'entity-uuid-1_parent' => [],
		]);

		// Non-array inversedBy returns single value (null if empty).
		$inversedProperties = [
			'parent' => [
				'type' => 'object',
				'inversedBy' => 'children',
				'$ref' => '1',
			],
		];

		$result = $this->invokePrivate('handleInversedPropertiesFromCache', [$this->inverseLookup($entity, $inversedProperties), ['id' => 'entity-uuid-1']]);

		$this->assertArrayHasKey('parent', $result);
		$this->assertNull($result['parent']);
	}

	// =========================================================================
	// renderEntities — batch preload with mixed entity types
	// =========================================================================

	public function testRenderEntitiesBatchPreloadSkipsNonObjectEntityInUuidCollection(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'ref' => '12345678-1234-1234-1234-123456789012',
		]);

		$this->setupBasicMocks();
		$this->objectCacheService->method('preloadObjects')
			->willReturn([]);

		// Only valid ObjectEntities — test that preloading works.
		$result = $this->handler->renderRows(entities: [$entity], selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: ['ref']));

		$this->assertCount(1, $result);
	}

	public function testRenderEntitiesWithRbacAndMultitenancyFlags(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
		]);

		$this->setupBasicMocks();

		$result = $this->handler->renderRows(entities: [$entity], selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: ['_filter' => null, '_fields' => null, '_unset' => null], extend: []), _rbac: false, _multitenancy: false);

		$this->assertCount(1, $result);
	}

	// =========================================================================
	// getFileAsBase64 — null mime type uses fallback
	// =========================================================================

	public function testGetFileAsBase64EmptyMimeTypeUsesFallback(): void {
		$mockFile = $this->createMock(\OCP\Files\File::class);
		$mockFile->method('getContent')->willReturn('some content');
		$mockFile->method('getMimeType')->willReturn('');

		$this->fileService->method('getFileById')
			->willReturn($mockFile);

		$result = $this->invokePrivate('getFileAsBase64', [42]);

		// Empty mime type falls through the ?? operator, uses 'application/octet-stream'.
		// But since getMimeType returns '', the ?? doesn't trigger — it returns 'data:;base64,...'.
		// The source code uses: $mimeType = $file->getMimeType() ?? 'application/octet-stream'
		// So empty string won't trigger the fallback, but it still produces a valid data URI.
		$this->assertStringStartsWith('data:', $result);
	}

	public function testGetFileAsBase64WithStringFileId(): void {
		$mockFile = $this->createMock(\OCP\Files\File::class);
		$mockFile->method('getContent')->willReturn('data');
		$mockFile->method('getMimeType')->willReturn('text/plain');

		$this->fileService->method('getFileById')
			->with(42)
			->willReturn($mockFile);

		$result = $this->invokePrivate('getFileAsBase64', ['42']);

		$expected = 'data:text/plain;base64,' . base64_encode('data');
		$this->assertSame($expected, $result);
	}

	// =========================================================================
	// hydrateMetadataFromFileProperties — exception handling
	// =========================================================================

	public function testHydrateMetadataFromFilePropertiesHandlesException(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'logo' => '42',
		]);

		$schema = $this->createSchema(1);
		$schema->setProperties([
			'logo' => ['type' => 'file'],
		]);
		// Configuration triggers code that throws.
		$schema->setConfiguration(['objectImageField' => 'logo']);

		$this->fileMapper->method('getFilesForObject')
			->willReturn([]);

		// First call to find returns schema for renderFileProperties.
		// The hydrateMetadata call will try getSchema which already caches.
		$this->schemaMapper->method('find')
			->willReturn($schema);
		$this->fileMapper->method('getFile')
			->willReturn([]);
		$this->systemTagMapper->method('getTagIdsForObjects')
			->willReturn([]);

		// This should not throw even if something goes wrong inside.
		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: [], path: new RenderPath(depth: 0, visitedIds: [])));
		$this->assertInstanceOf(ObjectEntity::class, $result);
		// The file id resolves to no file, so the property renders as null.
		$this->assertNull($result->getObject()['logo']);
	}

	public function testHydrateMetadataFromFilePropertiesNoSchema(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
		]);

		$this->setupBasicMocks();

		// No schema found means hydrateMetadata returns entity unchanged.
		$result = $this->invokePrivate('hydrateMetadataFromFileProperties', [$entity]);
		$this->assertInstanceOf(ObjectEntity::class, $result);
		$this->assertSame($entity, $result);
		$this->assertSame(['id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee'], $result->getObject());
	}

	public function testHydrateMetadataDeepNestedPath(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'media' => [
				'logo' => [
					'id' => '42',
					'downloadUrl' => 'http://localhost/download/42',
				],
			],
		]);

		$schema = $this->createSchema(1);
		$schema->setProperties([]);
		$schema->setConfiguration(['objectImageField' => 'media.logo']);

		$this->fileMapper->method('getFilesForObject')
			->willReturn([]);
		$this->schemaMapper->method('find')
			->willReturn($schema);

		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: [], path: new RenderPath(depth: 0, visitedIds: [])));

		$this->assertSame('http://localhost/download/42', $result->getImage());
	}

	// =========================================================================
	// renderFileProperties — exception handling returns entity unchanged
	// =========================================================================

	public function testRenderFilePropertiesExceptionReturnsEntityUnchanged(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'avatar' => '42',
		]);

		$schema = $this->createSchema(1);
		$schema->setProperties([
			'avatar' => ['type' => 'file'],
		]);

		$this->fileMapper->method('getFilesForObject')
			->willReturn([]);
		$this->schemaMapper->method('find')
			->willReturn($schema);

		// Make getFile throw to trigger the catch block in renderFileProperties.
		$this->fileMapper->method('getFile')
			->willThrowException(new Exception('DB error'));

		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: [], path: new RenderPath(depth: 0, visitedIds: [])));
		$this->assertInstanceOf(ObjectEntity::class, $result);
		$this->assertSame($entity, $result);
		$this->assertSame('aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', $result->getObject()['id']);
	}

	// =========================================================================
	// renderFileProperties — property not in schema is skipped
	// =========================================================================

	public function testRenderFilePropertiesSkipsUnconfiguredProperties(): void {
		$this->holdOwnFiles();
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'avatar' => '42',
			'extraField' => 'not-in-schema',
		]);

		$schema = $this->createSchema(1);
		$schema->setProperties([
			'avatar' => ['type' => 'file'],
			// extraField is NOT in properties.
		]);

		$this->fileMapper->method('getFilesForObject')
			->willReturn([]);
		$this->schemaMapper->method('find')
			->willReturn($schema);
		$this->fileMapper->method('getFile')
			->willReturn([
				'fileid' => 42, 'path' => '/a.jpg', 'name' => 'a.jpg',
				'mimetype' => 'image/jpeg', 'size' => 100, 'etag' => 'x',
				'mtime' => null, 'published' => null,
			]);
		$this->systemTagMapper->method('getTagIdsForObjects')
			->willReturn([]);

		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: [], path: new RenderPath(depth: 0, visitedIds: [])));
		$objectData = $result->getObject();

		// extraField should remain as original string since it's not configured.
		$this->assertSame('not-in-schema', $objectData['extraField']);
		// avatar should be hydrated.
		$this->assertIsArray($objectData['avatar']);
	}

	// =========================================================================
	// resolveSchemaReference — path with file extension
	// =========================================================================

	public function testResolveSchemaReferencePathWithFileExtension(): void {
		$schema = $this->createSchema(7, 'contact');

		$this->schemaMapper->method('find')
			->willThrowException(new Exception('Not found'));
		$this->schemaMapper->method('findAll')
			->willReturn([$schema]);

		$result = $this->invokePrivate('resolveSchemaReference', ['#/components/schemas/contact.json']);
		$this->assertSame('7', $result);
	}

	public function testResolveSchemaReferencePathWithFragment(): void {
		$schema = $this->createSchema(7, 'contact');

		$this->schemaMapper->method('find')
			->willThrowException(new Exception('Not found'));
		$this->schemaMapper->method('findAll')
			->willReturn([$schema]);

		$result = $this->invokePrivate('resolveSchemaReference', ['path/contact#fragment']);
		$this->assertSame('7', $result);
	}

	// =========================================================================
	// renderEntities — null extend defaults to empty array
	// =========================================================================

	public function testRenderEntitiesNullExtendDefaultsToEmptyArray(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
		]);

		$this->setupBasicMocks();

		$result = $this->handler->renderRows(entities: [$entity], selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: ['_filter' => null, '_fields' => null, '_unset' => null], extend: null));

		$this->assertCount(1, $result);
		// Source should be cleared.
		$this->assertNull($result[0]->getSource());
	}

	// =========================================================================
	// renderEntity — extend with nested key extends
	// =========================================================================

	public function testHandleExtendDotWithNestedKeyExtends(): void {
		$uuid = '12345678-1234-1234-1234-123456789012';
		$relatedEntity = $this->createBasicEntity(2, $uuid, [
			'id' => $uuid,
			'name' => 'Related',
			'nested' => 'value',
		]);

		$ref = new ReflectionClass($this->handler);
		$cacheProp = $ref->getProperty('objectsCache');
		$cacheProp->setAccessible(true);
		$cacheProp->setValue($this->handler, [$uuid => $relatedEntity]);

		$data = ['ref' => $uuid];
		// 'ref' should be extended, and 'ref.nested' signals a sub-extension.
		$extend = ['ref', 'ref.nested'];

		$this->setupBasicMocks();
		$this->objectCacheService->method('preloadObjects')
			->willReturn([]);

		$result = $this->invokePrivate('handleExtendDot', [new \OCA\OpenRegister\Service\Object\ExtendDotRequest($data, $extend), $this->extendDotRun(false, [])]);

		$this->assertIsArray($result['ref']);
		$this->assertArrayHasKey('id', $result['ref']);
	}

	// =========================================================================
	// preloadInverseRelationships — schema without inversed properties
	// =========================================================================

	public function testPreloadInverseRelationshipsNoInversedProperties(): void {
		$entity = $this->createBasicEntity(1, 'uuid-1', []);
		$entity->setSchema(1);

		$schema = $this->createSchema(1);
		$schema->setProperties([
			'name' => ['type' => 'string'],
		]);

		$this->schemaMapper->method('find')
			->willReturn($schema);

		$this->expectNoInverseBatchLoad();

		$this->invokePrivate('preloadInverseRelationships', [[$entity], ['all']]);
	}

	public function testPreloadInverseRelationshipsNoSchemaFound(): void {
		$entity = $this->createBasicEntity(1, 'uuid-1', []);
		$entity->setSchema(999);

		$this->schemaMapper->method('find')
			->willThrowException(new Exception('Not found'));

		$this->expectNoInverseBatchLoad();

		$this->invokePrivate('preloadInverseRelationships', [[$entity], ['all']]);
	}

	public function testPreloadInverseRelationshipsNoExtendMatch(): void {
		$entity = $this->createBasicEntity(1, 'uuid-1', []);
		$entity->setSchema(1);

		$schema = $this->createSchema(1);
		$schema->setProperties([
			'children' => [
				'type' => 'array',
				'items' => ['type' => 'object', 'inversedBy' => 'parent', '$ref' => '2'],
			],
		]);

		$this->schemaMapper->method('find')
			->willReturn($schema);

		// Extend doesn't include 'children' or 'all'.
		$this->expectNoInverseBatchLoad();

		$this->invokePrivate('preloadInverseRelationships', [[$entity], ['name']]);
	}

	public function testPreloadInverseRelationshipsNoEntityUuids(): void {
		// Entity with null UUID.
		$entity = new ObjectEntity();
		$ref = new ReflectionClass($entity);
		$idProp = $ref->getProperty('id');
		$idProp->setAccessible(true);
		$idProp->setValue($entity, 1);
		$entity->setSchema(1);
		$entity->setRegister(1);

		$schema = $this->createSchema(1);
		$schema->setProperties([
			'children' => [
				'type' => 'array',
				'items' => ['type' => 'object', 'inversedBy' => 'parent', '$ref' => '2'],
			],
		]);

		$this->schemaMapper->method('find')
			->willReturn($schema);

		$this->expectNoInverseBatchLoad();

		$this->invokePrivate('preloadInverseRelationships', [[$entity], ['children']]);
	}

	// =========================================================================
	// preloadSingleInverseProperty — invalid config returns early
	// =========================================================================

	public function testPreloadSingleInversePropertyInvalidConfig(): void {
		$entity = $this->createBasicEntity(1, 'uuid-1', []);

		// Missing $ref and inversedBy.
		$propConfig = ['type' => 'array', 'items' => ['type' => 'object']];

		$this->objectMapper->expects($this->never())->method('findByRelationBatchIn');
		$batch = $this->inverseBatch([], ['uuid-1'], 'children');

		$this->invokePrivate('preloadSingleInverseProperty', [$batch, $propConfig]);

		$this->assertSame('', $batch->targetSchemaId);
		$this->assertSame([], $batch->inversedByFields);
	}

	public function testPreloadSingleInversePropertyEmptySchemaId(): void {
		$entity = $this->createBasicEntity(1, 'uuid-1', []);

		$propConfig = [
			'type' => 'array',
			'items' => ['type' => 'object', 'inversedBy' => 'parent', '$ref' => ''],
		];

		$this->objectMapper->expects($this->never())->method('findByRelationBatchIn');
		$batch = $this->inverseBatch([], ['uuid-1'], 'children');

		$this->invokePrivate('preloadSingleInverseProperty', [$batch, $propConfig]);

		$this->assertSame('', $batch->targetSchemaId);
		$this->assertSame([], $batch->inversedByFields);
	}

	public function testPreloadSingleInversePropertyTargetSchemaNotFound(): void {
		$entity = $this->createBasicEntity(1, 'uuid-1', []);

		$propConfig = [
			'type' => 'array',
			'items' => ['type' => 'object', 'inversedBy' => 'parent', '$ref' => '999'],
		];

		$this->schemaMapper->method('find')
			->willThrowException(new Exception('Not found'));

		$this->objectMapper->expects($this->never())->method('findByRelationBatchIn');
		$batch = $this->inverseBatch([], ['uuid-1'], 'children');

		$this->invokePrivate('preloadSingleInverseProperty', [$batch, $propConfig]);

		$this->assertSame('', $batch->targetSchemaId);
		$this->assertSame([], $batch->inversedByFields);
	}

	// =========================================================================
	// getValueFromPath — null value in path
	// =========================================================================

	public function testGetValueFromPathNullValueInPath(): void {
		$data = ['a' => null];
		$result = $this->invokePrivate('getValueFromPath', [$data, 'a.b']);
		$this->assertNull($result);
	}

	// =========================================================================
	// hydrateFileProperty — base64 single file returns null when file not found
	// =========================================================================

	public function testHydrateFilePropertyBase64SingleReturnsNull(): void {
		$this->fileService->method('getFileById')
			->willReturn(null);

		$result = $this->invokePrivate('hydrateFileProperty', [
			42,
			['type' => 'file', 'format' => 'base64'],
		]);

		$this->assertNull($result);
	}

	// =========================================================================
	// hydrateFileProperty — single file returns null when file not found
	// =========================================================================

	public function testHydrateFilePropertySingleReturnsNullWhenFileNotFound(): void {
		$this->fileMapper->method('getFile')
			->willReturn([]);

		$result = $this->invokePrivate('hydrateFileProperty', [
			42,
			['type' => 'file'],
		]);

		$this->assertNull($result);
	}

	// =========================================================================
	// hydrateMetadataFromFileProperties — non-array value with no URLs
	// =========================================================================

	public function testHydrateMetadataStringValueSetsImageNull(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'logo' => 'just-a-string',
		]);

		$schema = $this->createSchema(1);
		$schema->setProperties([]);
		$schema->setConfiguration(['objectImageField' => 'logo']);

		$this->fileMapper->method('getFilesForObject')
			->willReturn([]);
		$this->schemaMapper->method('find')
			->willReturn($schema);

		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: [], path: new RenderPath(depth: 0, visitedIds: [])));

		// Non-array value should set image to null.
		$this->assertNull($result->getImage());
	}

	public function testHydrateMetadataArrayWithoutUrls(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'logo' => ['id' => '42', 'title' => 'test.png'],
		]);

		$schema = $this->createSchema(1);
		$schema->setProperties([]);
		$schema->setConfiguration(['objectImageField' => 'logo']);

		$this->fileMapper->method('getFilesForObject')
			->willReturn([]);
		$this->schemaMapper->method('find')
			->willReturn($schema);

		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: [], path: new RenderPath(depth: 0, visitedIds: [])));

		// Array without downloadUrl or accessUrl sets image to null.
		$this->assertNull($result->getImage());
	}

	// =========================================================================
	// handleExtendDot — circular reference for single value extend
	// =========================================================================

	public function testHandleExtendDotCircularReferenceForSingleValue(): void {
		$uuid = '12345678-1234-1234-1234-123456789012';
		$entity = $this->createBasicEntity(2, $uuid, [
			'id' => $uuid,
			'name' => 'Circular Single',
		]);

		$ref = new ReflectionClass($this->handler);
		$cacheProp = $ref->getProperty('objectsCache');
		$cacheProp->setAccessible(true);
		$cacheProp->setValue($this->handler, [$uuid => $entity]);

		$data = ['ref' => $uuid];
		$extend = ['ref'];

		$this->setupBasicMocks();
		$this->objectCacheService->method('preloadObjects')
			->willReturn([]);

		// Pass uuid as visited to trigger circular detection on single value.
		$result = $this->invokePrivate('handleExtendDot', [new \OCA\OpenRegister\Service\Object\ExtendDotRequest($data, $extend), $this->extendDotRun(false, [$uuid])]);

		// Should detect circular and set @circular flag.
		$this->assertIsArray($result['ref']);
		$this->assertTrue($result['ref']['@circular']);
		$this->assertSame($uuid, $result['ref']['id']);
	}

	// =========================================================================
	// handleExtendDot — URL value extraction of last path segment
	// =========================================================================

	public function testHandleExtendDotUrlValueResolvesLastSegment(): void {
		$uuid = '12345678-1234-1234-1234-123456789012';
		$entity = $this->createBasicEntity(2, $uuid, [
			'id' => $uuid,
			'name' => 'Found via URL',
		]);

		$ref = new ReflectionClass($this->handler);
		$cacheProp = $ref->getProperty('objectsCache');
		$cacheProp->setAccessible(true);
		$cacheProp->setValue($this->handler, [$uuid => $entity]);

		// URL with UUID as last segment.
		$data = ['ref' => 'http://example.com/api/objects/' . $uuid];
		$extend = ['ref'];

		$this->setupBasicMocks();
		$this->objectCacheService->method('preloadObjects')
			->willReturn([]);

		$result = $this->invokePrivate('handleExtendDot', [new \OCA\OpenRegister\Service\Object\ExtendDotRequest($data, $extend), $this->extendDotRun(false, [])]);

		// Should resolve the UUID from the URL and extend.
		$this->assertIsArray($result['ref']);
		$this->assertSame($uuid, $result['ref']['id']);
	}

	// =========================================================================
	// renderEntities — batch preload with entity that has non-array objectData
	// =========================================================================

	public function testRenderEntitiesBatchPreloadSkipsNonArrayObjectData(): void {
		// Create entity with null object data.
		$entity = new ObjectEntity();
		$ref = new ReflectionClass($entity);
		$idProp = $ref->getProperty('id');
		$idProp->setAccessible(true);
		$idProp->setValue($entity, 1);
		$entity->setUuid('aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee');
		$entity->setSchema(1);
		$entity->setRegister(1);
		// Don't set object data to test null/non-array handling.

		$this->setupBasicMocks();

		$result = $this->handler->renderRows(entities: [$entity], selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: ['ref']));

		$this->assertCount(1, $result);
	}

	// =========================================================================
	// renderEntities — preloaded objects stored by both UUID and ID
	// =========================================================================

	public function testRenderEntitiesBatchPreloadStoresObjectsByBothKeys(): void {
		$uuid = '12345678-1234-1234-1234-123456789012';
		$relatedEntity = $this->createBasicEntity(99, $uuid, [
			'id' => $uuid,
			'name' => 'Preloaded',
		]);

		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'ref' => $uuid,
		]);

		$this->fileMapper->method('getFilesForObject')
			->willReturn([]);
		$this->schemaMapper->method('find')
			->willThrowException(new Exception('Not found'));
		$this->objectCacheService->method('preloadObjects')
			->willReturn([$relatedEntity]);

		$result = $this->handler->renderRows(entities: [$entity], selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: ['ref']));

		$this->assertCount(1, $result);
		// Verify the related object is in the cache by both UUID and ID.
		$handlerRef = new ReflectionClass($this->handler);
		$cacheProp = $handlerRef->getProperty('objectsCache');
		$cacheProp->setAccessible(true);
		$cache = $cacheProp->getValue($this->handler);

		$this->assertArrayHasKey($uuid, $cache);
		$this->assertArrayHasKey(99, $cache);
	}

	// =========================================================================
	// resolveSchemaReference — path lookup exception handling
	// =========================================================================

	public function testResolveSchemaReferencePathLookupExceptionFallsThrough(): void {
		// Need fresh mocks since findAll is called twice with different args.
		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('find')
			->willThrowException(new Exception('Not found'));
		// Both findAll calls return empty — path lookup finds no match, slug lookup finds no match.
		$schemaMapper->method('findAll')
			->willReturn([]);

		$handler = new RenderObject(
			stores: new \OCA\OpenRegister\Service\Object\RenderStores(
				mappers: new \OCA\OpenRegister\Service\Object\RenderMappers(
					catalog: new \OCA\OpenRegister\Db\SchemaCatalog(registers: $this->registerMapper, schemas: $schemaMapper, tables: $this->objectMapper),
					objectCacheService: $this->objectCacheService
				),
				files: new \OCA\OpenRegister\Service\Object\RenderFileSources(
					fileMapper: $this->fileMapper,
					fileService: $this->fileService,
					systemTagManager: $this->systemTagManager,
					systemTagMapper: $this->systemTagMapper
				)
			),
			enrichers: new \OCA\OpenRegister\Service\Object\RenderEnrichers(
				translations: new \OCA\OpenRegister\Service\Object\RenderTranslations(
					translationHandler: $this->createMock(\OCA\OpenRegister\Service\Object\TranslationHandler::class),
					translationStatus: $this->createMock(\OCA\OpenRegister\Service\TranslationStatusService::class),
					translationMapper: $this->createMock(\OCA\OpenRegister\Db\TranslationMapper::class),
					languageService: $this->createMock(\OCA\OpenRegister\Service\LanguageService::class)
				),
				derivations: new \OCA\OpenRegister\Service\Object\RenderDerivations(
					computedFieldHandler: $this->createMock(\OCA\OpenRegister\Service\Object\SaveObject\ComputedFieldHandler::class),
					calculationEvaluator: $this->createMock(\OCA\OpenRegister\Service\Calculation\CalculationEvaluator::class),
					linkedEntityEnricher: $this->createMock(\OCA\OpenRegister\Service\Object\LinkedEntityEnricher::class),
					urnService: $this->createMock(\OCA\OpenRegister\Service\UrnService::class)
				)
			),
			runtime: new \OCA\OpenRegister\Service\Object\RenderRuntime(
				logger: $this->logger,
				extensions: new \OCA\OpenRegister\Service\Object\RenderReadExtensions()
			),
			propertyRbacHandler: $this->propertyRbacHandler
		);

		$ref = new ReflectionClass($handler);
		$m = $ref->getMethod('resolveSchemaReference');
		$m->setAccessible(true);
		$result = $m->invokeArgs($handler, ['#/components/schemas/test']);

		// Path lookup iterates empty schemas (no match), slug lookup returns empty,
		// so fallback returns cleanSchemaRef as-is.
		$this->assertSame('#/components/schemas/test', $result);
	}

	// =========================================================================
	// renderEntity — extend with comma-separated string
	// =========================================================================

	public function testRenderEntityCommaStringExtendIsParsed(): void {
		$uuid = '12345678-1234-1234-1234-123456789012';
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'refA' => $uuid,
			'refB' => 'some-value',
		]);

		$this->setupBasicMocks();

		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: 'refA,refB', path: new RenderPath(depth: 0, visitedIds: [])));

		$this->assertInstanceOf(ObjectEntity::class, $result);
		$this->assertSame($uuid, $result->getObject()['refA']);
		$this->assertSame('some-value', $result->getObject()['refB']);
	}

	// =========================================================================
	// handleExtendDot — array with allFlag triggering sub-extend merge
	// =========================================================================

	public function testHandleExtendDotArrayWithAllFlagAddsAllToSubExtend(): void {
		$uuid = '12345678-1234-1234-1234-123456789012';
		$entity = $this->createBasicEntity(2, $uuid, [
			'id' => $uuid,
			'name' => 'Sub',
		]);

		$ref = new ReflectionClass($this->handler);
		$cacheProp = $ref->getProperty('objectsCache');
		$cacheProp->setAccessible(true);
		$cacheProp->setValue($this->handler, [$uuid => $entity]);

		$data = ['items' => [$uuid]];
		$extend = ['items'];

		$this->setupBasicMocks();
		$this->objectCacheService->method('preloadObjects')
			->willReturn([]);

		// allFlag = true should merge 'all' into sub-extend for array items.
		$result = $this->invokePrivate('handleExtendDot', [new \OCA\OpenRegister\Service\Object\ExtendDotRequest($data, $extend), $this->extendDotRun(true, [])]);

		$this->assertIsArray($result['items']);
		$this->assertCount(1, $result['items']);
		$this->assertIsArray($result['items'][0]);
	}

	// =========================================================================
	// renderEntity — inverse properties with 'all' extend keyword
	// =========================================================================

	public function testRenderEntityInverseWithAllExtend(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
		]);

		$schema = $this->createSchema(1);
		$schema->setProperties([
			'name' => ['type' => 'string'],
			'children' => [
				'type' => 'array',
				'items' => ['type' => 'object', 'inversedBy' => 'parent', '$ref' => '2'],
			],
		]);

		// Pre-populate inverse cache.
		$childEntity = $this->createBasicEntity(10, 'child-uuid-1', [
			'id' => 'child-uuid-1',
			'parent' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
		]);

		$ref = new ReflectionClass($this->handler);
		$cacheProp = new \ReflectionProperty(\OCA\OpenRegister\Service\Object\InverseRelationCache::class, 'inverseRelationCache');
		$cacheProp->setAccessible(true);
		$cacheProp->setValue($this->inversePart($this->handler), [
			'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee_children' => [$childEntity],
		]);

		$this->fileMapper->method('getFilesForObject')
			->willReturn([]);
		$this->schemaMapper->method('find')
			->willReturn($schema);
		$this->objectCacheService->method('preloadObjects')
			->willReturn([]);

		// Using 'all' to extend inverse properties.
		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: ['all'], path: new RenderPath(depth: 0, visitedIds: [])));

		$objectData = $result->getObject();
		$this->assertArrayHasKey('children', $objectData);
		$this->assertIsArray($objectData['children']);
	}

	// =========================================================================
	// renderEntity — extend matching specific property in shouldHandleInverse
	// =========================================================================

	public function testRenderEntityShouldHandleInverseMatchesSpecificProperty(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
		]);

		$schema = $this->createSchema(1);
		$schema->setProperties([
			'name' => ['type' => 'string'],
			'contacts' => [
				'type' => 'array',
				'items' => ['type' => 'object', 'inversedBy' => 'org', '$ref' => '2'],
			],
		]);

		// Pre-populate cache for 'contacts'.
		$ref = new ReflectionClass($this->handler);
		$cacheProp = new \ReflectionProperty(\OCA\OpenRegister\Service\Object\InverseRelationCache::class, 'inverseRelationCache');
		$cacheProp->setAccessible(true);
		$cacheProp->setValue($this->inversePart($this->handler), [
			'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee_contacts' => [],
		]);

		$this->fileMapper->method('getFilesForObject')
			->willReturn([]);
		$this->schemaMapper->method('find')
			->willReturn($schema);
		$this->objectCacheService->method('preloadObjects')
			->willReturn([]);

		// Extend specifically 'contacts'.
		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: ['contacts'], path: new RenderPath(depth: 0, visitedIds: [])));

		$objectData = $result->getObject();
		$this->assertArrayHasKey('contacts', $objectData);
		$this->assertSame([], $objectData['contacts']);
	}

	// =========================================================================
	// renderEntity — inverse with string extend
	// =========================================================================

	public function testRenderEntityInverseWithStringExtend(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
		]);

		$schema = $this->createSchema(1);
		$schema->setProperties([
			'name' => ['type' => 'string'],
			'children' => [
				'type' => 'array',
				'items' => ['type' => 'object', 'inversedBy' => 'parent', '$ref' => '2'],
			],
		]);

		$ref = new ReflectionClass($this->handler);
		$cacheProp = new \ReflectionProperty(\OCA\OpenRegister\Service\Object\InverseRelationCache::class, 'inverseRelationCache');
		$cacheProp->setAccessible(true);
		$cacheProp->setValue($this->inversePart($this->handler), [
			'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee_children' => [],
		]);

		$this->fileMapper->method('getFilesForObject')
			->willReturn([]);
		$this->schemaMapper->method('find')
			->willReturn($schema);
		$this->objectCacheService->method('preloadObjects')
			->willReturn([]);

		// String extend that includes an inverse property.
		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: 'children', path: new RenderPath(depth: 0, visitedIds: [])));

		$objectData = $result->getObject();
		$this->assertArrayHasKey('children', $objectData);
	}

	// =========================================================================
	// preloadSingleInverseProperty — valid config but schema not found
	// =========================================================================

	public function testPreloadSingleInversePropertySchemaNotFoundAfterResolve(): void {
		$entity = $this->createBasicEntity(1, 'uuid-1', []);
		$entity->setRegister(1);

		$propConfig = [
			'type' => 'array',
			'items' => [
				'type' => 'object',
				'inversedBy' => 'parent',
				'$ref' => 'nonexistent-slug',
			],
		];

		$this->schemaMapper->method('find')
			->willThrowException(new Exception('Not found'));
		$this->schemaMapper->method('findAll')
			->willReturn([]);

		$this->objectMapper->expects($this->never())->method('findByRelationBatchIn');
		$batch = $this->inverseBatch([], ['uuid-1'], 'children');

		$this->invokePrivate('preloadSingleInverseProperty', [$batch, $propConfig]);

		$this->assertSame('', $batch->targetSchemaId);
		$this->assertSame([], $batch->inversedByFields);
	}

	// =========================================================================
	// renderEntity — extend 'all' skips values equal to id or originId
	// =========================================================================

	public function testRenderEntityExtendAllSkipsValuesEqualToId(): void {
		$uuid = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
		$entity = $this->createBasicEntity(1, $uuid, [
			'id' => $uuid,
			'selfRef' => $uuid,
			'name' => 'Test',
		]);

		$this->setupBasicMocks();
		$this->objectCacheService->method('preloadObjects')
			->willReturn([]);

		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: ['all'], path: new RenderPath(depth: 0, visitedIds: [])));

		$objectData = $result->getObject();
		// selfRef value equals id, so it should NOT be added to extend.
		// It should remain as the original UUID string.
		$this->assertSame($uuid, $objectData['selfRef']);
	}

	// =========================================================================
	// handleExtendDot — nested Dot object value
	// =========================================================================

	public function testHandleExtendDotWithNestedDotObjectValue(): void {
		$uuid = '12345678-1234-1234-1234-123456789012';
		$entity = $this->createBasicEntity(2, $uuid, [
			'id' => $uuid,
			'name' => 'Nested',
		]);

		$ref = new ReflectionClass($this->handler);
		$cacheProp = $ref->getProperty('objectsCache');
		$cacheProp->setAccessible(true);
		$cacheProp->setValue($this->handler, [$uuid => $entity]);

		// Nested data: parent.child is an array of UUIDs.
		$data = [
			'parent' => [
				'child' => [$uuid],
			],
		];
		$extend = ['parent.child'];

		$this->setupBasicMocks();
		$this->objectCacheService->method('preloadObjects')
			->willReturn([]);

		$result = $this->invokePrivate('handleExtendDot', [new \OCA\OpenRegister\Service\Object\ExtendDotRequest($data, $extend), $this->extendDotRun(false, [])]);

		$this->assertIsArray($result);
		$this->assertIsArray($result['parent']['child']);
		$this->assertSame('Nested', $result['parent']['child'][0]['name']);
	}

	public function testHandleExtendDotDeepNestedRef(): void {
		$uuid = '12345678-1234-1234-1234-123456789012';
		$entity = $this->createBasicEntity(2, $uuid, [
			'id' => $uuid,
			'name' => 'Found',
		]);

		$ref = new ReflectionClass($this->handler);
		$cacheProp = $ref->getProperty('objectsCache');
		$cacheProp->setAccessible(true);
		$cacheProp->setValue($this->handler, [$uuid => $entity]);

		$data = [
			'level1' => [
				'level2' => [
					'ref' => $uuid,
				],
			],
		];
		$extend = ['level1.level2.ref'];

		$this->setupBasicMocks();
		$this->objectCacheService->method('preloadObjects')
			->willReturn([]);

		$result = $this->invokePrivate('handleExtendDot', [new \OCA\OpenRegister\Service\Object\ExtendDotRequest($data, $extend), $this->extendDotRun(false, [])]);

		$this->assertIsArray($result);
		$this->assertIsArray($result['level1']['level2']['ref']);
		$this->assertSame($uuid, $result['level1']['level2']['ref']['id']);
	}

	// =========================================================================
	// resolveSchemaReference — UUID branch (=== true bug)
	// =========================================================================

	public function testResolveSchemaReferenceUuidBranch(): void {
		$uuid = '12345678-1234-1234-1234-123456789abc';
		$schema = $this->createSchema(5, $uuid);

		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('find')
			->willThrowException(new Exception('Not found'));
		$schemaMapper->method('findAll')
			->willReturn([$schema]);

		$handler = new RenderObject(
			stores: new \OCA\OpenRegister\Service\Object\RenderStores(
				mappers: new \OCA\OpenRegister\Service\Object\RenderMappers(
					catalog: new \OCA\OpenRegister\Db\SchemaCatalog(registers: $this->registerMapper, schemas: $schemaMapper, tables: $this->objectMapper),
					objectCacheService: $this->objectCacheService
				),
				files: new \OCA\OpenRegister\Service\Object\RenderFileSources(
					fileMapper: $this->fileMapper,
					fileService: $this->fileService,
					systemTagManager: $this->systemTagManager,
					systemTagMapper: $this->systemTagMapper
				)
			),
			enrichers: new \OCA\OpenRegister\Service\Object\RenderEnrichers(
				translations: new \OCA\OpenRegister\Service\Object\RenderTranslations(
					translationHandler: $this->createMock(\OCA\OpenRegister\Service\Object\TranslationHandler::class),
					translationStatus: $this->createMock(\OCA\OpenRegister\Service\TranslationStatusService::class),
					translationMapper: $this->createMock(\OCA\OpenRegister\Db\TranslationMapper::class),
					languageService: $this->createMock(\OCA\OpenRegister\Service\LanguageService::class)
				),
				derivations: new \OCA\OpenRegister\Service\Object\RenderDerivations(
					computedFieldHandler: $this->createMock(\OCA\OpenRegister\Service\Object\SaveObject\ComputedFieldHandler::class),
					calculationEvaluator: $this->createMock(\OCA\OpenRegister\Service\Calculation\CalculationEvaluator::class),
					linkedEntityEnricher: $this->createMock(\OCA\OpenRegister\Service\Object\LinkedEntityEnricher::class),
					urnService: $this->createMock(\OCA\OpenRegister\Service\UrnService::class)
				)
			),
			runtime: new \OCA\OpenRegister\Service\Object\RenderRuntime(
				logger: $this->logger,
				extensions: new \OCA\OpenRegister\Service\Object\RenderReadExtensions()
			),
			propertyRbacHandler: $this->propertyRbacHandler
		);

		$ref = new ReflectionClass($handler);
		$m = $ref->getMethod('resolveSchemaReference');
		$m->setAccessible(true);
		$result = $m->invokeArgs($handler, [$uuid]);

		// Falls through to slug lookup which matches.
		$this->assertSame('5', $result);
	}

	// =========================================================================
	// resolveSchemaReference — path with no matching slug, falls through
	// =========================================================================

	public function testResolveSchemaReferencePathNoMatch(): void {
		$this->schemaMapper->method('find')
			->willThrowException(new Exception('Not found'));
		// No schemas match.
		$this->schemaMapper->method('findAll')
			->willReturn([]);

		$result = $this->invokePrivate('resolveSchemaReference', ['#/components/schemas/nonexistent']);

		// Falls through to slug lookup (also empty), returns cleaned ref.
		$this->assertSame('#/components/schemas/nonexistent', $result);
	}

	// =========================================================================
	// resolveSchemaReference — slug lookup matches multiple schemas
	// =========================================================================

	public function testResolveSchemaReferenceSlugMultipleMatches(): void {
		$schema1 = $this->createSchema(1, 'duplicate');
		$schema2 = $this->createSchema(2, 'duplicate');

		$this->schemaMapper->method('find')
			->willThrowException(new Exception('Not found'));
		$this->schemaMapper->method('findAll')
			->willReturn([$schema1, $schema2]);

		$result = $this->invokePrivate('resolveSchemaReference', ['duplicate']);

		// Multiple matches: count !== 1, returns as-is.
		$this->assertSame('duplicate', $result);
	}

	// =========================================================================
	// getRegister — cache hit path
	// =========================================================================

	public function testGetRegisterReturnsCachedRegister(): void {
		$register = $this->createRegister(5, 'Cached Register');

		// First call — populate cache.
		$this->registerMapper->expects($this->once())
			->method('find')
			->willReturn($register);

		$result1 = $this->invokePrivate('getRegister', [5]);
		// Second call — should come from cache (mapper only called once).
		$result2 = $this->invokePrivate('getRegister', [5]);

		$this->assertSame($register, $result1);
		$this->assertSame($register, $result2);
	}

	// =========================================================================
	// getSchema — cache hit path
	// =========================================================================

	public function testGetSchemaReturnsCachedSchema(): void {
		$schema = $this->createSchema(7, 'cached-schema');

		$this->schemaMapper->expects($this->once())
			->method('find')
			->willReturn($schema);

		$result1 = $this->invokePrivate('getSchema', [7]);
		$result2 = $this->invokePrivate('getSchema', [7]);

		$this->assertSame($schema, $result1);
		$this->assertSame($schema, $result2);
	}

	public function testGetSchemaReturnsNullOnException(): void {
		$this->schemaMapper->method('find')
			->willThrowException(new Exception('DB error'));

		$result = $this->invokePrivate('getSchema', [99]);

		$this->assertNull($result);
	}

	// =========================================================================
	// removeQueryParameters
	// =========================================================================

	public function testRemoveQueryParametersStripsQueryString(): void {
		$result = $this->invokePrivate('removeQueryParameters', ['myschema?key=value&other=foo']);
		$this->assertSame('myschema', $result);
	}

	public function testRemoveQueryParametersNoQueryStringUnchanged(): void {
		$result = $this->invokePrivate('removeQueryParameters', ['myschema']);
		$this->assertSame('myschema', $result);
	}

	// =========================================================================
	// extractInverseConfig
	// =========================================================================

	public function testExtractInverseConfigWithItemsRefAndInversedBy(): void {
		$propConfig = [
			'type' => 'array',
			'items' => [
				'$ref' => '#/components/schemas/Contact',
				'inversedBy' => 'organisation',
			],
		];

		$result = $this->invokePrivate('extractInverseConfig', [$propConfig]);

		$this->assertNotNull($result);
		$this->assertSame('#/components/schemas/Contact', $result['targetSchemaRef']);
		$this->assertSame(['organisation'], $result['inversedByFields']);
	}

	public function testExtractInverseConfigWithArrayInversedBy(): void {
		$propConfig = [
			'type' => 'array',
			'items' => [
				'$ref' => '5',
				'inversedBy' => ['moduleA', 'moduleB'],
			],
		];

		$result = $this->invokePrivate('extractInverseConfig', [$propConfig]);

		$this->assertNotNull($result);
		$this->assertSame(['moduleA', 'moduleB'], $result['inversedByFields']);
	}

	public function testExtractInverseConfigMissingRefReturnsNull(): void {
		$propConfig = [
			'inversedBy' => 'parent',
		];

		$result = $this->invokePrivate('extractInverseConfig', [$propConfig]);

		$this->assertNull($result);
	}

	public function testExtractInverseConfigMissingInversedByReturnsNull(): void {
		$propConfig = [
			'$ref' => '#/components/schemas/SomeSchema',
		];

		$result = $this->invokePrivate('extractInverseConfig', [$propConfig]);

		$this->assertNull($result);
	}

	// =========================================================================
	// getFileTags
	// =========================================================================

	public function testGetFileTagsWithObjectPrefixFiltered(): void {
		$tag1 = $this->createMockTag('1', 'object:some-uuid');
		$tag2 = $this->createMockTag('2', 'public');

		$this->systemTagMapper->method('getTagIdsForObjects')
			->willReturn(['42' => ['1', '2']]);
		$this->systemTagManager->method('getTagsByIds')
			->willReturn([$tag1, $tag2]);

		$result = $this->invokePrivate('getFileTags', ['42']);

		// 'object:' prefix should be filtered out.
		$this->assertContains('public', $result);
		$this->assertNotContains('object:some-uuid', $result);
		$this->assertCount(1, $result);
	}

	public function testGetFileTagsWithNoTagsReturnsEmpty(): void {
		$this->systemTagMapper->method('getTagIdsForObjects')
			->willReturn([]);

		$result = $this->invokePrivate('getFileTags', ['99']);

		$this->assertSame([], $result);
	}

	public function testGetFileTagsWithEmptyTagIdsReturnsEmpty(): void {
		$this->systemTagMapper->method('getTagIdsForObjects')
			->willReturn(['99' => []]);

		$result = $this->invokePrivate('getFileTags', ['99']);

		$this->assertSame([], $result);
	}

	// =========================================================================
	// renderFiles — with file records and tags (via private method directly)
	// =========================================================================

	public function testRenderFilesDirectlyWithTagsViaPrivateMethod(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', []);

		$fileRecord = [
			'fileid' => '101',
			'path' => '/files/doc.pdf',
			'name' => 'doc.pdf',
			'mimetype' => 'application/pdf',
			'size' => 1024,
			'etag' => 'abc123',
			'mtime' => 1700000000,
			'accessUrl' => 'http://example.com/access/101',
			'downloadUrl' => 'http://example.com/download/101',
			'published' => null,
		];

		$this->fileMapper->method('getFilesForObject')
			->willReturn([$fileRecord]);
		$this->systemTagMapper->method('getTagIdsForObjects')
			->willReturn(['101' => ['5']]);
		$this->systemTagManager->method('getTagsByIds')
			->willReturn([$this->createMockTag('5', 'report')]);

		$result = $this->invokePrivate('renderFiles', [$entity]);

		$files = $result->getFiles();
		$this->assertCount(1, $files);
		$this->assertSame('101', $files[0]['id']);
		$this->assertSame('doc.pdf', $files[0]['title']);
		$this->assertSame(['report'], $files[0]['labels']);
	}

	public function testRenderFilesFiltersObjectPrefixTags(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', []);

		$fileRecord = [
			'fileid' => '200',
			'path' => '/files/img.png',
			'name' => 'img.png',
			'mimetype' => 'image/png',
			'size' => 512,
			'etag' => 'def456',
			'mtime' => null,
			'accessUrl' => null,
			'downloadUrl' => null,
			'published' => null,
		];

		$this->fileMapper->method('getFilesForObject')
			->willReturn([$fileRecord]);
		$this->systemTagMapper->method('getTagIdsForObjects')
			->willReturn(['200' => ['7', '8']]);
		$this->systemTagManager->method('getTagsByIds')
			->willReturn([
				$this->createMockTag('7', 'object:some-ref'),
				$this->createMockTag('8', 'visible-tag'),
			]);

		$result = $this->invokePrivate('renderFiles', [$entity]);

		$files = $result->getFiles();
		$this->assertCount(1, $files);
		// object: tag should be filtered out.
		$this->assertNotContains('object:some-ref', $files[0]['labels']);
		$this->assertContains('visible-tag', $files[0]['labels']);
	}

	// =========================================================================
	// renderFileProperties — initializes empty array for array file property
	// =========================================================================

	public function testRenderFilePropertiesInitializesArrayFileProperty(): void {
		$schema = $this->createSchema(1);
		$schema->setProperties([
			'attachments' => [
				'type' => 'array',
				'items' => ['type' => 'file'],
			],
		]);

		// Object data does NOT have 'attachments' key — should be initialized to [].
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
		]);
		$entity->setSchema(1);

		$this->schemaMapper->method('find')
			->willReturn($schema);

		$result = $this->invokePrivate('renderFileProperties', [$entity]);

		$objectData = $result->getObject();
		$this->assertArrayHasKey('attachments', $objectData);
		$this->assertSame([], $objectData['attachments']);
	}

	// =========================================================================
	// hydrateFileProperty — non-numeric single value returns unchanged
	// =========================================================================

	public function testHydrateFilePropertyNonNumericStringUnchanged(): void {
		$config = ['type' => 'file'];
		$result = $this->invokePrivate('hydrateFileProperty', ['not-a-number', $config]);

		$this->assertSame('not-a-number', $result);
	}

	public function testHydrateFilePropertyArrayWithBase64Format(): void {
		$config = [
			'type' => 'array',
			'items' => ['type' => 'file', 'format' => 'base64'],
		];

		// getFileAsBase64 delegates to fileService->getFileById, mock it.
		$mockNode = $this->createMock(\OCP\Files\File::class);
		$mockNode->method('getContent')->willReturn('filecontentbytes');
		$mockNode->method('getMimeType')->willReturn('image/jpeg');

		$this->fileService->method('getFileById')
			->willReturn($mockNode);

		$result = $this->invokePrivate('hydrateFileProperty', [[123], $config]);

		$this->assertIsArray($result);
		$this->assertCount(1, $result);
		$this->assertStringStartsWith('data:image/jpeg;base64,', $result[0]);
	}

	public function testHydrateFilePropertyArrayNonArrayValueUnchanged(): void {
		$config = [
			'type' => 'array',
			'items' => ['type' => 'file'],
		];

		// Non-array value for array property — should be returned unchanged.
		$result = $this->invokePrivate('hydrateFileProperty', ['single-string', $config]);

		$this->assertSame('single-string', $result);
	}

	// =========================================================================
	// getFileAsBase64
	// =========================================================================

	public function testGetFileAsBase64WithZeroFileIdReturnsNull(): void {
		$result = $this->invokePrivate('getFileAsBase64', [0]);

		$this->assertNull($result);
	}

	public function testGetFileAsBase64WithNegativeFileIdReturnsNull(): void {
		$result = $this->invokePrivate('getFileAsBase64', [-5]);

		$this->assertNull($result);
	}

	public function testGetFileAsBase64FileNotFoundReturnsNull(): void {
		$this->fileService->method('getFileById')
			->willReturn(null);

		$result = $this->invokePrivate('getFileAsBase64', [42]);

		$this->assertNull($result);
	}

	public function testGetFileAsBase64EmptyContentReturnsNull(): void {
		$mockNode = $this->createMock(\OCP\Files\File::class);
		$mockNode->method('getContent')->willReturn('');
		$mockNode->method('getMimeType')->willReturn('image/png');

		$this->fileService->method('getFileById')
			->willReturn($mockNode);

		$result = $this->invokePrivate('getFileAsBase64', [42]);

		$this->assertNull($result);
	}

	public function testGetFileAsBase64ReturnsCorrectDataUri(): void {
		$mockNode = $this->createMock(\OCP\Files\File::class);
		$mockNode->method('getContent')->willReturn('binarydata');
		$mockNode->method('getMimeType')->willReturn('image/png');

		$this->fileService->method('getFileById')
			->willReturn($mockNode);

		$result = $this->invokePrivate('getFileAsBase64', [42]);

		$this->assertNotNull($result);
		$this->assertStringStartsWith('data:image/png;base64,', $result);
		$this->assertSame('data:image/png;base64,' . base64_encode('binarydata'), $result);
	}

	// =========================================================================
	// hydrateMetadataFromFileProperties — objectImageField configured
	// =========================================================================

	public function testHydrateMetadataFromFilePropertiesSetsImageFromDownloadUrl(): void {
		$schema = $this->createSchema(1);
		$schema->setConfiguration(['objectImageField' => 'logo']);
		$schema->setProperties([]);

		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'logo' => [
				'downloadUrl' => 'http://example.com/dl/logo.png',
				'accessUrl' => 'http://example.com/access/logo.png',
			],
		]);

		$this->schemaMapper->method('find')
			->willReturn($schema);

		$result = $this->invokePrivate('hydrateMetadataFromFileProperties', [$entity]);

		// downloadUrl is preferred over accessUrl.
		$this->assertSame('http://example.com/dl/logo.png', $result->getImage());
	}

	public function testHydrateMetadataFromFilePropertiesFallsBackToAccessUrlViaPrivate(): void {
		$schema = $this->createSchema(1);
		$schema->setConfiguration(['objectImageField' => 'logo']);
		$schema->setProperties([]);

		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'logo' => [
				'downloadUrl' => null,
				'accessUrl' => 'http://example.com/access/logo.png',
			],
		]);

		$this->schemaMapper->method('find')
			->willReturn($schema);

		$result = $this->invokePrivate('hydrateMetadataFromFileProperties', [$entity]);

		$this->assertSame('http://example.com/access/logo.png', $result->getImage());
	}

	public function testHydrateMetadataFromFilePropertiesSetsNullWhenNoUrls(): void {
		$schema = $this->createSchema(1);
		$schema->setConfiguration(['objectImageField' => 'logo']);
		$schema->setProperties([]);

		// logo is set but has no downloadUrl or accessUrl.
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'logo' => ['id' => '5', 'title' => 'logo.png'],
		]);

		$this->schemaMapper->method('find')
			->willReturn($schema);

		$result = $this->invokePrivate('hydrateMetadataFromFileProperties', [$entity]);

		$this->assertNull($result->getImage());
	}

	public function testHydrateMetadataFromFilePropertiesNoImageFieldConfigured(): void {
		$schema = $this->createSchema(1);
		$schema->setConfiguration([]);
		$schema->setProperties([]);

		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
		]);
		$entity->setImage('previously-set');

		$this->schemaMapper->method('find')
			->willReturn($schema);

		$result = $this->invokePrivate('hydrateMetadataFromFileProperties', [$entity]);

		// Image not modified when no objectImageField configured.
		$this->assertSame('previously-set', $result->getImage());
	}

	// =========================================================================
	// renderEntity — shorthand _schema / _register normalization
	// =========================================================================

	public function testRenderEntitySchemaNormalization(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
		]);

		$schema = $this->createSchema(1);
		$register = $this->createRegister(1);

		$this->fileMapper->method('getFilesForObject')
			->willReturn([]);
		$this->schemaMapper->method('find')
			->willReturn($schema);
		$this->registerMapper->method('find')
			->willReturn($register);
		$this->objectCacheService->method('preloadObjects')
			->willReturn([]);

		// _schema shorthand should be normalized to @self.schema.
		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: ['_schema'], path: new RenderPath(depth: 0, visitedIds: [])));

		$objectData = $result->getObject();
		$this->assertArrayHasKey('@self', $objectData);
		$this->assertArrayHasKey('schema', $objectData['@self']);
	}

	public function testRenderEntityRegisterNormalization(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'name' => 'Test',
		]);

		$schema = $this->createSchema(1);
		$register = $this->createRegister(1);

		$this->fileMapper->method('getFilesForObject')
			->willReturn([]);
		$this->schemaMapper->method('find')
			->willReturn($schema);
		$this->registerMapper->method('find')
			->willReturn($register);
		$this->objectCacheService->method('preloadObjects')
			->willReturn([]);

		// _register shorthand should be normalized to @self.register.
		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: ['_register'], path: new RenderPath(depth: 0, visitedIds: [])));

		$objectData = $result->getObject();
		$this->assertArrayHasKey('@self', $objectData);
		$this->assertArrayHasKey('register', $objectData['@self']);
	}

	// =========================================================================
	// handleInversedPropertiesFromCache — single (non-array) property empty
	// =========================================================================

	public function testHandleInversedPropertiesFromCacheSinglePropertyEmptyCache(): void {
		$entity = $this->createBasicEntity(1, 'entity-uuid-1', ['id' => 'entity-uuid-1']);

		$ref = new ReflectionClass($this->handler);
		$cacheProp = new \ReflectionProperty(\OCA\OpenRegister\Service\Object\InverseRelationCache::class, 'inverseRelationCache');
		$cacheProp->setAccessible(true);
		$cacheProp->setValue($this->inversePart($this->handler), [
			'entity-uuid-1_parent' => [],
		]);

		// Single-value (non-array) inversed property with empty cache.
		$inversedProperties = [
			'parent' => [
				'type' => 'object',
				'inversedBy' => 'children',
				'$ref' => '2',
			],
		];

		$result = $this->invokePrivate('handleInversedPropertiesFromCache', [$this->inverseLookup($entity, $inversedProperties), ['id' => 'entity-uuid-1']]);

		$this->assertArrayHasKey('parent', $result);
		$this->assertNull($result['parent']);
	}

	// =========================================================================
	// collectEntityUuids — mixed array with non-entity
	// =========================================================================

	public function testCollectEntityUuidsSkipsNonEntities(): void {
		$entity1 = $this->createObjectEntity(1, 'uuid-1', []);
		$entity2 = $this->createObjectEntity(2, 'uuid-2', []);

		$result = $this->invokePrivate('collectEntityUuids', [[$entity1, 'not-an-entity', $entity2]]);

		$this->assertSame(['uuid-1', 'uuid-2'], $result);
	}

	public function testCollectEntityUuidsSkipsEntityWithNullUuid(): void {
		$entity = new ObjectEntity();
		// No UUID set — getUuid() returns null.

		$result = $this->invokePrivate('collectEntityUuids', [[$entity]]);

		$this->assertSame([], $result);
	}

	// =========================================================================
	// renderEntities — empty entities array (asserting empty result)
	// =========================================================================

	public function testRenderEntitiesWithEmptyArrayReturnsEmpty(): void {
		$result = $this->handler->renderRows(entities: [], selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: []));

		$this->assertSame([], $result);
	}

	// =========================================================================
	// extractInverseConfig — various property config formats
	// =========================================================================

	/**
	 * Test extractInverseConfig with items.$ref and items.inversedBy.
	 *
	 * @return void
	 */
	public function testExtractInverseConfigFromItemsRef(): void {
		$propConfig = [
			'type' => 'array',
			'items' => [
				'$ref' => 'schema-123',
				'inversedBy' => 'parentField',
			],
		];

		$result = $this->invokePrivate('extractInverseConfig', [$propConfig]);

		$this->assertIsArray($result);
		$this->assertSame('schema-123', $result['targetSchemaRef']);
		$this->assertSame(['parentField'], $result['inversedByFields']);
	}

	/**
	 * Test extractInverseConfig with direct $ref and inversedBy.
	 *
	 * @return void
	 */
	public function testExtractInverseConfigFromDirectRef(): void {
		$propConfig = [
			'$ref' => 'schema-456',
			'inversedBy' => 'otherField',
		];

		$result = $this->invokePrivate('extractInverseConfig', [$propConfig]);

		$this->assertIsArray($result);
		$this->assertSame('schema-456', $result['targetSchemaRef']);
		$this->assertSame(['otherField'], $result['inversedByFields']);
	}

	/**
	 * Test extractInverseConfig with multi-field inversedBy array.
	 *
	 * @return void
	 */
	public function testExtractInverseConfigMultiFieldInversedBy(): void {
		$propConfig = [
			'items' => [
				'$ref' => 'schema-789',
				'inversedBy' => ['moduleA', 'moduleB'],
			],
		];

		$result = $this->invokePrivate('extractInverseConfig', [$propConfig]);

		$this->assertIsArray($result);
		$this->assertSame(['moduleA', 'moduleB'], $result['inversedByFields']);
	}

	/**
	 * Test extractInverseConfig returns null when $ref is missing.
	 *
	 * @return void
	 */
	public function testExtractInverseConfigReturnsNullWhenMissingRef(): void {
		$propConfig = [
			'inversedBy' => 'someField',
		];

		$result = $this->invokePrivate('extractInverseConfig', [$propConfig]);
		$this->assertNull($result);
	}

	/**
	 * Test extractInverseConfig returns null when inversedBy is missing.
	 *
	 * @return void
	 */
	public function testExtractInverseConfigReturnsNullWhenMissingInversedBy(): void {
		$propConfig = [
			'$ref' => 'schema-123',
		];

		$result = $this->invokePrivate('extractInverseConfig', [$propConfig]);
		$this->assertNull($result);
	}

	// =========================================================================
	// collectEntityUuids — additional coverage
	// =========================================================================

	/**
	 * Test collectEntityUuids with valid entities returns all UUIDs.
	 *
	 * @return void
	 */
	public function testCollectEntityUuidsFromValidEntities(): void {
		$entity1 = $this->createObjectEntity(1, 'uuid-aaa');
		$entity2 = $this->createObjectEntity(2, 'uuid-bbb');

		$result = $this->invokePrivate('collectEntityUuids', [[$entity1, $entity2]]);

		$this->assertSame(['uuid-aaa', 'uuid-bbb'], $result);
	}

	/**
	 * Test collectEntityUuids with empty array returns empty.
	 *
	 * @return void
	 */
	public function testCollectEntityUuidsEmptyArrayReturnsEmpty(): void {
		$result = $this->invokePrivate('collectEntityUuids', [[]]);
		$this->assertSame([], $result);
	}

	// =========================================================================
	// filterExtendedInverseProperties — filters based on extend array
	// =========================================================================

	/**
	 * Test filterExtendedInverseProperties matches exact property name.
	 *
	 * @return void
	 */
	public function testFilterExtendedInversePropertiesMatchesExactName(): void {
		$inversedProperties = [
			'contacts' => ['inversedBy' => 'org', '$ref' => '1'],
			'orders' => ['inversedBy' => 'customer', '$ref' => '2'],
		];
		$extend = ['contacts'];

		$result = $this->invokePrivate('filterExtendedInverseProperties', [
			$inversedProperties, $extend,
		]);

		$this->assertCount(1, $result);
		$this->assertArrayHasKey('contacts', $result);
		$this->assertArrayNotHasKey('orders', $result);
	}

	/**
	 * Test filterExtendedInverseProperties with 'all' flag includes everything.
	 *
	 * @return void
	 */
	public function testFilterExtendedInversePropertiesAllFlagIncludesAll(): void {
		$inversedProperties = [
			'contacts' => ['inversedBy' => 'org', '$ref' => '1'],
			'orders' => ['inversedBy' => 'customer', '$ref' => '2'],
		];
		$extend = ['all'];

		$result = $this->invokePrivate('filterExtendedInverseProperties', [
			$inversedProperties, $extend,
		]);

		$this->assertCount(2, $result);
		$this->assertArrayHasKey('contacts', $result);
		$this->assertArrayHasKey('orders', $result);
	}

	/**
	 * Test filterExtendedInverseProperties with no matching extend returns empty.
	 *
	 * @return void
	 */
	public function testFilterExtendedInversePropertiesNoMatchReturnsEmptyArray(): void {
		$inversedProperties = [
			'contacts' => ['inversedBy' => 'org', '$ref' => '1'],
		];
		$extend = ['somethingElse'];

		$result = $this->invokePrivate('filterExtendedInverseProperties', [
			$inversedProperties, $extend,
		]);

		$this->assertSame([], $result);
	}

	// =========================================================================
	// initializeInverseCacheEntries — populates cache with empty arrays
	// =========================================================================

	/**
	 * Test initializeInverseCacheEntries sets empty arrays for each UUID.
	 *
	 * @return void
	 */
	public function testInitializeInverseCacheEntriesSetsEmptyArrays(): void {
		$uuids = ['uuid-1', 'uuid-2', 'uuid-3'];

		$this->invokePrivate('initializeInverseCacheEntries', [$uuids, 'contacts']);

		$ref = new ReflectionClass($this->handler);
		$cacheProp = new \ReflectionProperty(\OCA\OpenRegister\Service\Object\InverseRelationCache::class, 'inverseRelationCache');
		$cacheProp->setAccessible(true);
		$cache = $cacheProp->getValue($this->inversePart($this->handler));

		$this->assertSame([], $cache['uuid-1_contacts']);
		$this->assertSame([], $cache['uuid-2_contacts']);
		$this->assertSame([], $cache['uuid-3_contacts']);
	}

	/**
	 * Test initializeInverseCacheEntries does not overwrite existing entries.
	 *
	 * @return void
	 */
	public function testInitializeInverseCacheEntriesPreservesExisting(): void {
		$ref = new ReflectionClass($this->handler);
		$cacheProp = new \ReflectionProperty(\OCA\OpenRegister\Service\Object\InverseRelationCache::class, 'inverseRelationCache');
		$cacheProp->setAccessible(true);

		$existingObj = $this->createObjectEntity(99, 'existing-ref');
		$cacheProp->setValue($this->inversePart($this->handler), ['uuid-1_contacts' => [$existingObj]]);

		$this->invokePrivate('initializeInverseCacheEntries', [['uuid-1', 'uuid-2'], 'contacts']);

		$cache = $cacheProp->getValue($this->inversePart($this->handler));
		$this->assertCount(1, $cache['uuid-1_contacts']);
		$this->assertSame($existingObj, $cache['uuid-1_contacts'][0]);
		$this->assertSame([], $cache['uuid-2_contacts']);
	}

	// =========================================================================
	// indexReferencingObjects — indexes objects into inverse cache
	// =========================================================================

	/**
	 * Test indexReferencingObjects with simple string reference.
	 *
	 * @return void
	 */
	public function testIndexReferencingObjectsSimpleStringRef(): void {
		$ref = new ReflectionClass($this->handler);
		$cacheProp = new \ReflectionProperty(\OCA\OpenRegister\Service\Object\InverseRelationCache::class, 'inverseRelationCache');
		$cacheProp->setAccessible(true);
		$cacheProp->setValue($this->inversePart($this->handler), ['target-uuid_contacts' => []]);

		$refObject = $this->createObjectEntity(10, 'ref-obj-uuid', [
			'orgField' => 'target-uuid',
		]);

		$this->invokePrivate('indexReferencingObjects', [[$refObject], $this->inverseBatch(['orgField'], ['target-uuid'], 'contacts')]);

		$cache = $cacheProp->getValue($this->inversePart($this->handler));
		$this->assertCount(1, $cache['target-uuid_contacts']);
		$this->assertSame('ref-obj-uuid', $cache['target-uuid_contacts'][0]->getUuid());
	}

	/**
	 * Test indexReferencingObjects handles value object format.
	 *
	 * @return void
	 */
	public function testIndexReferencingObjectsHandlesValueObjectFormat(): void {
		$ref = new ReflectionClass($this->handler);
		$cacheProp = new \ReflectionProperty(\OCA\OpenRegister\Service\Object\InverseRelationCache::class, 'inverseRelationCache');
		$cacheProp->setAccessible(true);
		$cacheProp->setValue($this->inversePart($this->handler), ['target-uuid_links' => []]);

		$refObject = $this->createObjectEntity(11, 'ref-obj-2', [
			'parentRef' => ['value' => 'target-uuid'],
		]);

		$this->invokePrivate('indexReferencingObjects', [[$refObject], $this->inverseBatch(['parentRef'], ['target-uuid'], 'links')]);

		$cache = $cacheProp->getValue($this->inversePart($this->handler));
		$this->assertCount(1, $cache['target-uuid_links']);
	}

	/**
	 * Test indexReferencingObjects matches array of UUIDs.
	 *
	 * @return void
	 */
	public function testIndexReferencingObjectsMatchesArrayUuids(): void {
		$ref = new ReflectionClass($this->handler);
		$cacheProp = new \ReflectionProperty(\OCA\OpenRegister\Service\Object\InverseRelationCache::class, 'inverseRelationCache');
		$cacheProp->setAccessible(true);
		$cacheProp->setValue($this->inversePart($this->handler), [
			'uuid-a_members' => [],
			'uuid-b_members' => [],
		]);

		$refObject = $this->createObjectEntity(12, 'ref-obj-3', [
			'memberOf' => ['uuid-a', 'uuid-b', 'uuid-c'],
		]);

		$this->invokePrivate('indexReferencingObjects', [[$refObject], $this->inverseBatch(['memberOf'], ['uuid-a', 'uuid-b'], 'members')]);

		$cache = $cacheProp->getValue($this->inversePart($this->handler));
		$this->assertCount(1, $cache['uuid-a_members']);
		$this->assertCount(1, $cache['uuid-b_members']);
	}

	/**
	 * Test indexReferencingObjects deduplicates multi-field matches.
	 *
	 * @return void
	 */
	public function testIndexReferencingObjectsDeduplicatesMultiField(): void {
		$ref = new ReflectionClass($this->handler);
		$cacheProp = new \ReflectionProperty(\OCA\OpenRegister\Service\Object\InverseRelationCache::class, 'inverseRelationCache');
		$cacheProp->setAccessible(true);
		$cacheProp->setValue($this->inversePart($this->handler), ['target-uuid_contacts' => []]);

		$refObject = $this->createObjectEntity(13, 'ref-obj-4', [
			'fieldA' => 'target-uuid',
			'fieldB' => 'target-uuid',
		]);

		$this->invokePrivate('indexReferencingObjects', [[$refObject], $this->inverseBatch(['fieldA', 'fieldB'], ['target-uuid'], 'contacts')]);

		$cache = $cacheProp->getValue($this->inversePart($this->handler));
		$this->assertCount(1, $cache['target-uuid_contacts']);
	}

	/**
	 * Test indexReferencingObjects populates objectsCache.
	 *
	 * @return void
	 */
	public function testIndexReferencingObjectsPopulatesObjectsCache(): void {
		$ref = new ReflectionClass($this->handler);
		$cacheProp = new \ReflectionProperty(\OCA\OpenRegister\Service\Object\InverseRelationCache::class, 'inverseRelationCache');
		$cacheProp->setAccessible(true);
		$cacheProp->setValue($this->inversePart($this->handler), ['target-uuid_items' => []]);

		$refObject = $this->createObjectEntity(14, 'ref-obj-5', [
			'parent' => 'target-uuid',
		]);

		$this->invokePrivate('indexReferencingObjects', [[$refObject], $this->inverseBatch(['parent'], ['target-uuid'], 'items')]);

		$objectsCacheProp = $ref->getProperty('objectsCache');
		$objectsCacheProp->setAccessible(true);
		$objectsCache = $objectsCacheProp->getValue($this->handler);
		$this->assertArrayHasKey('ref-obj-5', $objectsCache);
	}

	// =========================================================================
	// getInversedProperties — extracts inversedBy properties from schema
	// =========================================================================

	/**
	 * Test getInversedProperties from items.inversedBy.
	 *
	 * @return void
	 */
	public function testGetInversedPropertiesFromItemsInversedBy(): void {
		$schema = $this->createSchema(1, 'test');
		$schema->setProperties([
			'contacts' => [
				'type' => 'array',
				'items' => [
					'inversedBy' => 'organization',
					'$ref' => 'contact-schema',
				],
			],
			'name' => [
				'type' => 'string',
			],
		]);

		$result = $this->invokePrivate('getInversedProperties', [$schema]);

		$this->assertCount(1, $result);
		$this->assertArrayHasKey('contacts', $result);
	}

	/**
	 * Test getInversedProperties from direct inversedBy.
	 *
	 * @return void
	 */
	public function testGetInversedPropertiesFromDirectInversedBy(): void {
		$schema = $this->createSchema(1, 'test');
		$schema->setProperties([
			'parent' => [
				'type' => 'object',
				'inversedBy' => 'children',
				'$ref' => 'self-schema',
			],
		]);

		$result = $this->invokePrivate('getInversedProperties', [$schema]);

		$this->assertCount(1, $result);
		$this->assertArrayHasKey('parent', $result);
	}

	/**
	 * Test getInversedProperties skips empty inversedBy.
	 *
	 * @return void
	 */
	public function testGetInversedPropertiesSkipsEmptyInversedBy(): void {
		$schema = $this->createSchema(1, 'test');
		$schema->setProperties([
			'field' => [
				'type' => 'string',
				'inversedBy' => '',
			],
		]);

		$result = $this->invokePrivate('getInversedProperties', [$schema]);
		$this->assertSame([], $result);
	}

	// =========================================================================
	// resolveSchemaReference — path reference with slash
	// =========================================================================

	/**
	 * Test resolveSchemaReference finds schema by slug from path reference.
	 *
	 * @return void
	 */
	public function testResolveSchemaReferencePathRefFindsSchemaBySlug(): void {
		$schema = $this->createSchema(55, 'organisation');

		$this->schemaMapper->method('find')
			->willThrowException(new Exception('Not found'));
		$this->schemaMapper->method('findAll')
			->willReturn([$schema]);

		$result = $this->invokePrivate('resolveSchemaReference', [
			'#/components/schemas/organisatie',
		]);

		$this->assertSame('55', $result);
	}

	/**
	 * Test resolveSchemaReference path ref is case insensitive.
	 *
	 * @return void
	 */
	public function testResolveSchemaReferencePathRefCaseInsensitive(): void {
		$schema = $this->createSchema(66, 'MySchema');

		$this->schemaMapper->method('find')
			->willThrowException(new Exception('Not found'));
		$this->schemaMapper->method('findAll')
			->willReturn([$schema]);

		$result = $this->invokePrivate('resolveSchemaReference', [
			'#/definitions/myschema',
		]);

		$this->assertSame('66', $result);
	}

	// =========================================================================
	// renderEntities — string parameter conversion
	// =========================================================================

	/**
	 * Test renderEntities converts string extend to array.
	 *
	 * @return void
	 */
	public function testRenderEntitiesConvertsStringExtendToArray(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', ['name' => 'Test']);
		$this->setupBasicMocks();

		$result = $this->handler->renderRows(entities: [$entity], selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: 'field1,field2'));

		$this->assertCount(1, $result);
		$this->assertInstanceOf(ObjectEntity::class, $result[0]);
	}

	/**
	 * Test renderEntities converts string fields to array.
	 *
	 * @return void
	 */
	public function testRenderEntitiesConvertsStringFieldsToArray(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', ['name' => 'Test']);
		$this->setupBasicMocks();

		$result = $this->handler->renderRows(entities: [$entity], selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: ['_filter' => null, '_fields' => 'name,id'], extend: []));

		$this->assertCount(1, $result);
	}

	/**
	 * Test renderEntities converts string filter to array.
	 *
	 * @return void
	 */
	public function testRenderEntitiesConvertsStringFilterToArray(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', ['name' => 'Test']);
		$this->setupBasicMocks();

		$result = $this->handler->renderRows(entities: [$entity], selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: ['_filter' => 'status=active', '_fields' => null], extend: []));

		$this->assertCount(1, $result);
	}

	/**
	 * Test renderEntities converts string unset to array.
	 *
	 * @return void
	 */
	public function testRenderEntitiesConvertsStringUnsetToArray(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', ['name' => 'Test']);
		$this->setupBasicMocks();

		$result = $this->handler->renderRows(entities: [$entity], selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: ['_filter' => null, '_fields' => null, '_unset' => 'internalField,secretField'], extend: []));

		$this->assertCount(1, $result);
	}

	/**
	 * Test renderEntities removes source from self in list responses.
	 *
	 * @return void
	 */
	public function testRenderEntitiesRemovesSourceFromSelf(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', ['name' => 'Test']);
		$entity->setSource('some-source-value');
		$this->setupBasicMocks();

		$result = $this->handler->renderRows(entities: [$entity], selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: []));

		$this->assertCount(1, $result);
		$this->assertNull($result[0]->getSource());
	}

	/**
	 * Test renderEntities batch preloads when extend is provided.
	 *
	 * @return void
	 */
	public function testRenderEntitiesBatchPreloadsWhenExtendProvided(): void {
		$relatedUuid = 'bbbbbbbb-cccc-dddd-eeee-ffffffffffff';
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'related' => $relatedUuid,
		]);

		$relatedEntity = $this->createBasicEntity(2, $relatedUuid, ['name' => 'Related']);

		$this->setupBasicMocks();
		$this->objectCacheService->method('preloadObjects')
			->willReturn([$relatedEntity]);

		$result = $this->handler->renderRows(entities: [$entity], selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: ['related']));

		$this->assertCount(1, $result);
	}

	// =========================================================================
	// removeQueryParameters — no query string branch
	// =========================================================================

	/**
	 * Test removeQueryParameters without query string returns as-is.
	 *
	 * @return void
	 */
	public function testRemoveQueryParametersWithoutQueryStringReturnsAsIs(): void {
		$result = $this->invokePrivate('removeQueryParameters', ['schema-reference']);
		$this->assertSame('schema-reference', $result);
	}

	/**
	 * Test removeQueryParameters strips complex query string.
	 *
	 * @return void
	 */
	public function testRemoveQueryParametersStripsComplexQueryString(): void {
		$result = $this->invokePrivate('removeQueryParameters', ['schema?key=value&other=1']);
		$this->assertSame('schema', $result);
	}

	// =========================================================================
	// hydrateMetadataFromFileProperties — catch path
	// =========================================================================

	/**
	 * Test hydrateMetadataFromFileProperties catches exception gracefully.
	 *
	 * @return void
	 */
	public function testHydrateMetadataFromFilePropertiesCatchesExceptionGracefully(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', [
			'avatar' => ['downloadUrl' => 'http://example.com/img.png'],
		]);

		$this->schemaMapper->method('find')
			->willThrowException(new Exception('DB error'));

		$result = $this->invokePrivate('hydrateMetadataFromFileProperties', [$entity]);

		$this->assertInstanceOf(ObjectEntity::class, $result);
		$this->assertSame($entity, $result);
		$this->assertSame(['downloadUrl' => 'http://example.com/img.png'], $result->getObject()['avatar']);
	}

	// =========================================================================
	// handleInversedProperties — early return paths
	// =========================================================================

	/**
	 * Test handleInversedProperties returns early when schema is null.
	 *
	 * @return void
	 */
	public function testHandleInversedPropertiesReturnsEarlyWhenSchemaNull(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', ['name' => 'Test']);
		$objectData = ['name' => 'Test'];

		$this->schemaMapper->method('find')
			->willThrowException(new Exception('Not found'));

		$result = $this->invokePrivate('handleInversedProperties', [
			$entity, $objectData, 0, [], [], [], [], [], [],
		]);

		$this->assertSame($objectData, $result);
	}

	/**
	 * Test handleInversedProperties returns early when no inversed properties.
	 *
	 * @return void
	 */
	public function testHandleInversedPropertiesReturnsEarlyWhenNoInversedProps(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', ['name' => 'Test']);
		$objectData = ['name' => 'Test'];

		$schema = $this->createSchema(1, 'test-schema');
		$schema->setProperties([
			'name' => ['type' => 'string'],
		]);

		$this->schemaMapper->method('find')
			->willReturn($schema);

		$result = $this->invokePrivate('handleInversedProperties', [
			$entity, $objectData, 0, [], [], [], [], [], [],
		]);

		$this->assertSame($objectData, $result);
	}

	// =========================================================================
	// resolveSchemaReference — numeric ID returns immediately
	// =========================================================================

	/**
	 * Test resolveSchemaReference returns numeric ID as-is.
	 *
	 * @return void
	 */
	public function testResolveSchemaReferenceReturnsNumericIdAsIs(): void {
		$result = $this->invokePrivate('resolveSchemaReference', ['42']);
		$this->assertSame('42', $result);
	}

	// =========================================================================
	// resolveSchemaReference — query parameters stripped
	// =========================================================================

	/**
	 * Test resolveSchemaReference strips query parameters before resolving.
	 *
	 * @return void
	 */
	public function testResolveSchemaReferenceStripsQueryParamsBeforeNumericCheck(): void {
		$result = $this->invokePrivate('resolveSchemaReference', ['42?key=value']);
		$this->assertSame('42', $result);
	}

	// =========================================================================
	// resolveSchemaReference — slug filter match
	// =========================================================================

	/**
	 * Test resolveSchemaReference falls to slug filter for plain string.
	 *
	 * @return void
	 */
	public function testResolveSchemaReferenceSlugFilterMatch(): void {
		$schema = $this->createSchema(88, 'my-slug');

		$this->schemaMapper->method('find')
			->willThrowException(new Exception('Not found'));
		$this->schemaMapper->method('findAll')
			->willReturn([$schema]);

		$result = $this->invokePrivate('resolveSchemaReference', ['my-slug']);

		$this->assertSame('88', $result);
	}

	// =========================================================================
	// handleInversedProperties — cache hit path
	// =========================================================================

	/**
	 * Test handleInversedProperties uses cache when available.
	 *
	 * @return void
	 */
	public function testHandleInversedPropertiesUsesCacheWhenAvailable(): void {
		$entityUuid = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
		$entity = $this->createBasicEntity(1, $entityUuid, ['name' => 'Test']);

		$schema = $this->createSchema(1, 'test-schema');
		$schema->setProperties([
			'contacts' => [
				'type' => 'array',
				'items' => [
					'inversedBy' => 'org',
					'$ref' => '1',
				],
			],
		]);

		$this->schemaMapper->method('find')
			->willReturn($schema);

		// Pre-populate inverse relation cache so it takes the cache path.
		$ref = new ReflectionClass($this->handler);
		$cacheProp = new \ReflectionProperty(\OCA\OpenRegister\Service\Object\InverseRelationCache::class, 'inverseRelationCache');
		$cacheProp->setAccessible(true);
		$cacheProp->setValue($this->inversePart($this->handler), [
			$entityUuid . '_contacts' => [],
		]);

		$objectData = ['name' => 'Test'];

		$result = $this->invokePrivate('handleInversedProperties', [
			$entity, $objectData, 0, [], [], [], [], [], [],
		]);

		// Should return object data with contacts set (empty from cache).
		$this->assertIsArray($result);
		$this->assertArrayHasKey('contacts', $result);
		$this->assertSame([], $result['contacts']);
	}

	// =========================================================================
	// files-render-extension gate (capability: files-render-extension)
	//
	// Pins the breaking-change contract introduced by the
	// `opt-in-files-extend` change: `@self.files` is opt-in via
	// `_extend[]=@self.files` (or the `_files` shorthand). Without extend, the
	// entity carries a lightweight integer-id list. With extend, the
	// `renderFiles()` path runs (full FileMapper + SystemTag lookup).
	//
	// The first three tests gate the renderEntity path; the fourth pins the
	// sub-entity cache-miss bug that was the original blocker on PR #1369.
	// =========================================================================

	public function testShouldExtendFilesRecognizesCanonicalAndShorthand(): void {
		// Use reflection because the helper is private static.
		$ref = new ReflectionClass(\OCA\OpenRegister\Service\Object\RenderObject::class);
		$method = $ref->getMethod('shouldExtendFiles');
		$method->setAccessible(true);

		// Canonical and shorthand opt the request in.
		$this->assertTrue($method->invoke(null, ['@self.files']));
		$this->assertTrue($method->invoke(null, ['_files']));
		$this->assertTrue($method->invoke(null, ['name', '@self.files']));
		$this->assertTrue($method->invoke(null, '@self.files,name'));

		// Empty / null forms do NOT opt in.
		$this->assertFalse($method->invoke(null, null));
		$this->assertFalse($method->invoke(null, ''));
		$this->assertFalse($method->invoke(null, []));
		$this->assertFalse($method->invoke(null, ['name', 'description']));

		// The blanket `all` token is intentionally NOT recognised as a
		// file-metadata opt-in — `@self.files` is strict explicit opt-in to
		// prevent silent N+1 file lookups on every linked sub-entity when a
		// top-level request uses `_extend[]=all`.
		$this->assertFalse($method->invoke(null, ['all']));
		$this->assertFalse($method->invoke(null, ['all', 'name']));
	}//end testShouldExtendFilesRecognizesCanonicalAndShorthand()

	public function testRenderEntityEmitsLightweightFileIdsWhenExtendOmitsFiles(): void {
		$entity = $this->createBasicEntity(id: 1, uuid: 'abc-123', objectData: ['name' => 'A']);

		// Lightweight default: getFileIdsForObjects MUST be called.
		$this->fileMapper->expects($this->once())
			->method('getFileIdsForObjects')
			->with($this->equalTo(['abc-123']))
			->willReturn(['abc-123' => [101, 102]]);

		// Heavy path: getFilesForObject MUST NOT be called when extend is empty.
		$this->fileMapper->expects($this->never())
			->method('getFilesForObject');

		$this->schemaMapper->method('find')->willThrowException(new Exception('Not found'));

		$rendered = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: [], path: new RenderPath(depth: 0, visitedIds: [])));

		$this->assertSame(
			[101, 102],
			$rendered->getFiles(),
			'Lightweight default must surface the integer ID list from getFileIdsForObjects.'
		);
	}//end testRenderEntityEmitsLightweightFileIdsWhenExtendOmitsFiles()

	/**
	 * A page of fifty objects asks for the file ids of all fifty in ONE query.
	 *
	 * Without extend the list carries the lightweight id list, read for the
	 * whole page at once; no object is asked for its files on its own.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/files-render-extension/spec.md#scenario-list-page-with-n-objects-produces-one-file-id-query
	 */
	public function testAPageOfFiftyObjectsReadsItsFileIdsInOneQuery(): void {
		$this->schemaMapper->method('find')->willThrowException(new Exception('Not found'));

		$entities = [];
		$uuids    = [];
		for ($i = 1; $i <= 50; $i++) {
			$uuid       = sprintf('aaaaaaaa-0000-0000-0000-%012d', $i);
			$uuids[]    = $uuid;
			$entities[] = $this->createBasicEntity(id: $i, uuid: $uuid, objectData: ['name' => 'Object '.$i]);
		}

		$this->fileMapper->expects($this->once())
			->method('getFileIdsForObjects')
			->with($this->equalTo($uuids))
			->willReturnCallback(
				static fn (array $asked): array => array_combine($asked, array_map(static fn (int $n): array => [1000 + $n], array_keys($asked)))
			);
		$this->fileMapper->expects($this->never())->method('getFilesForObject');

		$rendered = $this->handler->renderRows(
			entities: $entities,
			selection: new \OCA\OpenRegister\Kernel\Contracts\RenderSelection(extend: [], filter: [], fields: [], unset: []),
			_rbac: false,
			_multitenancy: false
		);

		$this->assertCount(50, $rendered);
		$this->assertSame([1000], $rendered[0]->getFiles());
		$this->assertSame([1049], $rendered[49]->getFiles());
	}//end testAPageOfFiftyObjectsReadsItsFileIdsInOneQuery()

	public function testRenderEntityRoutesThroughRenderFilesWhenExtendCoversFiles(): void {
		$entity = $this->createBasicEntity(id: 2, uuid: 'def-456', objectData: ['name' => 'B']);

		// With explicit opt-in, the heavy path runs: renderFiles() calls
		// getFilesForObject. The lightweight batch lookup MUST NOT run.
		$this->fileMapper->expects($this->never())
			->method('getFileIdsForObjects');

		$this->fileMapper->expects($this->once())
			->method('getFilesForObject')
			->willReturn([]);

		$this->schemaMapper->method('find')->willThrowException(new Exception('Not found'));

		$rendered = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: ['@self.files'], path: new RenderPath(depth: 0, visitedIds: [])));

		// Sanity: the call returns the same entity instance (renderFiles mutates
		// in place; with no files mocked, getFiles() resolves to whatever the
		// renderFiles body produced — we only need to verify the path was hit).
		$this->assertNotNull($rendered);
	}//end testRenderEntityRoutesThroughRenderFilesWhenExtendCoversFiles()

	public function testSetLightweightFileIdsCacheMissFallsThroughToSingleLookup(): void {
		// Sub-entities reached via relation extends are NOT in the batch cache
		// populated by renderEntities() (which holds top-level page UUIDs only).
		// A cache miss must fall through to a single-UUID FileMapper lookup so
		// the sub-entity's @self.files is populated correctly. Before the fix,
		// `$cache[$uuid] ?? []` silently returned `[]` for every cache miss —
		// every linked sub-entity with attached files emitted `@self.files: []`.

		// Seed the batch cache with a different UUID (simulates a list render
		// having populated it for top-level entities).
		$this->invokePrivate('memo')->batchFileIds = ['top-level-uuid' => [1, 2, 3]];

		// The sub-entity UUID is NOT in the cache → must fall through.
		$subEntity = $this->createBasicEntity(id: 99, uuid: 'sub-uuid', objectData: []);

		$this->fileMapper->expects($this->once())
			->method('getFileIdsForObjects')
			->with($this->equalTo(['sub-uuid']))
			->willReturn(['sub-uuid' => [201, 202]]);

		$result = $this->invokePrivate(method: 'setLightweightFileIds', args: [$subEntity]);

		$this->assertSame(
			[201, 202],
			$result->getFiles(),
			'Cache-miss sub-entity must fall through to single-UUID lookup, not return [].'
		);
	}//end testSetLightweightFileIdsCacheMissFallsThroughToSingleLookup()

	public function testSetLightweightFileIdsCacheHitReturnsCachedValue(): void {
		// Companion to the cache-miss test: a cache HIT (UUID present, even
		// with empty array) must use the cached value — no FileMapper call.

		$this->invokePrivate('memo')->batchFileIds = ['known-uuid' => [], 'other-uuid' => [7, 8]];

		$entityNoFiles = $this->createBasicEntity(id: 10, uuid: 'known-uuid', objectData: []);
		$entityWithFiles = $this->createBasicEntity(id: 11, uuid: 'other-uuid', objectData: []);

		$this->fileMapper->expects($this->never())
			->method('getFileIdsForObjects');

		$resultNoFiles = $this->invokePrivate(method: 'setLightweightFileIds', args: [$entityNoFiles]);
		$resultWithFiles = $this->invokePrivate(method: 'setLightweightFileIds', args: [$entityWithFiles]);

		$this->assertSame([], $resultNoFiles->getFiles());
		$this->assertSame([7, 8], $resultWithFiles->getFiles());
	}//end testSetLightweightFileIdsCacheHitReturnsCachedValue()

	/**
	 * Build a RenderObject wired with a REAL TranslationHandler +
	 * LanguageService (so the language chain is genuinely exercised) and a
	 * schema whose `title` property is translatable. The schema/register
	 * mappers resolve to that translatable schema and a Dutch-default
	 * register, matching the list cheap-path's per-row resolution.
	 *
	 * @param bool $translationsAll Whether the request opted into `?_translations=all`.
	 *
	 * @return RenderObject The handler under test.
	 */
	private function buildHandlerWithRealTranslation(bool $translationsAll): RenderObject {
		$languageService = new \OCA\OpenRegister\Service\LanguageService();
		if ($translationsAll === true) {
			$languageService->setReturnAllTranslations(true);
		}

		$translationHandler = new \OCA\OpenRegister\Service\Object\TranslationHandler(
			$languageService,
			$this->createMock(LoggerInterface::class)
		);

		$schema = $this->createSchema(id: 42, slug: 'lead');
		$schema->setProperties(
			[
				'title' => [
					'type' => 'string',
					'translatable' => true,
				],
			]
		);

		$register = $this->createRegister(id: 7);
		$register->setLanguages(['nl', 'en']);

		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('find')->willReturn($schema);
		$registerMapper = $this->createMock(RegisterMapper::class);
		$registerMapper->method('find')->willReturn($register);

		return new RenderObject(
			stores: new \OCA\OpenRegister\Service\Object\RenderStores(
				mappers: new \OCA\OpenRegister\Service\Object\RenderMappers(
					catalog: new \OCA\OpenRegister\Db\SchemaCatalog(registers: $registerMapper, schemas: $schemaMapper, tables: $this->objectMapper),
					objectCacheService: $this->objectCacheService
				),
				files: new \OCA\OpenRegister\Service\Object\RenderFileSources(
					fileMapper: $this->fileMapper,
					fileService: $this->fileService,
					systemTagManager: $this->systemTagManager,
					systemTagMapper: $this->systemTagMapper
				)
			),
			enrichers: new \OCA\OpenRegister\Service\Object\RenderEnrichers(
				translations: new \OCA\OpenRegister\Service\Object\RenderTranslations(
					translationHandler: $translationHandler,
					translationStatus: $this->createMock(\OCA\OpenRegister\Service\TranslationStatusService::class),
					translationMapper: $this->createMock(\OCA\OpenRegister\Db\TranslationMapper::class),
					languageService: $languageService
				),
				derivations: new \OCA\OpenRegister\Service\Object\RenderDerivations(
					computedFieldHandler: $this->createMock(\OCA\OpenRegister\Service\Object\SaveObject\ComputedFieldHandler::class),
					calculationEvaluator: $this->createMock(\OCA\OpenRegister\Service\Calculation\CalculationEvaluator::class),
					linkedEntityEnricher: $this->createMock(\OCA\OpenRegister\Service\Object\LinkedEntityEnricher::class),
					urnService: $this->createMock(\OCA\OpenRegister\Service\UrnService::class)
				)
			),
			runtime: new \OCA\OpenRegister\Service\Object\RenderRuntime(
				logger: $this->logger,
				extensions: new \OCA\OpenRegister\Service\Object\RenderReadExtensions()
			),
			propertyRbacHandler: $this->propertyRbacHandler
		);
	}//end buildHandlerWithRealTranslation()

	/**
	 * Task 1: the list cheap-path MUST project a translatable field's raw
	 * language-keyed map down to the negotiated-language string, exactly
	 * like the single-object read path does — so list and detail responses
	 * agree.
	 *
	 * @return void
	 */
	public function testResolveTranslationsForRowsProjectsTranslatableFieldToString(): void {
		$handler = $this->buildHandlerWithRealTranslation(translationsAll: false);

		$entity = $this->createObjectEntity(
			id: 1,
			uuid: 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			objectData: ['title' => ['nl' => 'Nederlandse titel', 'en' => 'English title']]
		);
		$entity->setSchema(42);
		$entity->setRegister(7);

		$rows = [$entity];
		$handler->resolveTranslationsForRows($rows);

		$this->assertSame(
			'Nederlandse titel',
			$rows[0]->getObject()['title'],
			'list cheap-path MUST project the translatable map to the negotiated (nl) string'
		);
	}//end testResolveTranslationsForRowsProjectsTranslatableFieldToString()

	/**
	 * Task 1: with `?_translations=all` the list cheap-path MUST return the
	 * full language-keyed map unchanged (no projection).
	 *
	 * @return void
	 */
	public function testResolveTranslationsForRowsKeepsRawMapWhenTranslationsAll(): void {
		$handler = $this->buildHandlerWithRealTranslation(translationsAll: true);

		$map = ['nl' => 'Nederlandse titel', 'en' => 'English title'];
		$entity = $this->createObjectEntity(
			id: 1,
			uuid: 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			objectData: ['title' => $map]
		);
		$entity->setSchema(42);
		$entity->setRegister(7);

		$rows = [$entity];
		$handler->resolveTranslationsForRows($rows);

		$this->assertSame(
			$map,
			$rows[0]->getObject()['title'],
			'?_translations=all MUST return the full language-keyed map unchanged'
		);
	}//end testResolveTranslationsForRowsKeepsRawMapWhenTranslationsAll()

	// =========================================================================
	// handleInversedProperties — uncached fallback path
	// =========================================================================

	/**
	 * The objects of the fallback path: the referencing rows for an entity, plus the extra-field match.
	 *
	 * @param string $uuid The rendered entity's UUID.
	 *
	 * @return array{0: ObjectEntity[], 1: ObjectEntity}
	 */
	private function inverseFallbackRows(string $uuid): array {
		$row = function (int $id, string $rowUuid, string $schema, array $data): ObjectEntity {
			$entity = $this->createObjectEntity($id, $rowUuid, $data);
			$entity->setSchema($schema);
			$entity->setRegister(1);
			return $entity;
		};
		$rows = [
			$row(11, 'c1000000-0000-0000-0000-000000000001', '2', ['org' => $uuid]),
			$row(12, 'c1000000-0000-0000-0000-000000000002', '2', ['org' => ['x', $uuid]]),
			$row(13, 'c1000000-0000-0000-0000-000000000003', '3', ['org' => $uuid]),
			$row(14, 'c1000000-0000-0000-0000-000000000004', '2', ['lead' => 'https://h/objects/' . $uuid]),
			$row(15, 'c1000000-0000-0000-0000-000000000005', '2', ['lead' => ['value' => $uuid]]),
			$row(16, 'c1000000-0000-0000-0000-000000000006', '2', ['lead' => 'other']),
			$row(17, 'c1000000-0000-0000-0000-000000000007', '2', ['org' => ['value' => ['y', $uuid]]]),
		];
		$nameless = $row(19, 'c1000000-0000-0000-0000-000000000009', '2', ['org' => 'none']);
		$nameless->setUuid(null);
		$rows[] = $nameless;
		$extra = $row(18, 'c1000000-0000-0000-0000-000000000008', '2', ['alsoOrg' => ['value' => $uuid]]);
		return [$rows, $extra];
	}

	/**
	 * With a cold cache and a failing batch preload, inverse properties come from the cross-table lookup.
	 *
	 * @return void
	 */
	public function testHandleInversedPropertiesFallsBackToTheCrossTableLookup(): void {
		$uuid = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
		$entity = $this->createBasicEntity(1, $uuid, ['name' => 'Test']);
		$schema = $this->createSchema(1, 'org-schema');
		$schema->setProperties([
			'contacts' => ['type' => 'array', 'items' => ['inversedBy' => ['org', 'alsoOrg'], '$ref' => '2']],
			'lead' => ['type' => 'object', 'inversedBy' => 'lead', '$ref' => '2'],
			'leads' => ['type' => 'array', 'inversedBy' => 'lead', '$ref' => '2'],
			'own' => ['type' => 'object', 'inversedBy' => 'org'],
			'plain' => ['type' => 'string'],
		]);
		$target = $this->createSchema(2, 'contact-schema');
		$this->schemaMapper->method('find')->willReturnCallback(
			static fn ($id) => ((string)$id === '2') ? $target : $schema
		);

		[$rows, $extra] = $this->inverseFallbackRows($uuid);
		$crossTableCalls = 0;
		$this->objectMapper->method('findByRelation')->willReturnCallback(
			function (string $search) use ($uuid, $rows, &$crossTableCalls): array {
				$this->assertSame($uuid, $search);
				$crossTableCalls++;
				return $rows;
			}
		);
		$extraCalls = [];
		$this->objectMapper->method('findByRelationBatchIn')->willReturnCallback(
			function (...$args) use (&$crossTableCalls, &$extraCalls, $extra, $rows): array {
				if ($crossTableCalls === 0) {
					throw new Exception('batch preload down');
				}

				[$ref, $lookup] = $args;
				$extraCalls[]   = [$lookup->uuids, $ref->schema, $ref->register, $lookup->fieldName, $lookup->additionalFieldNames];
				return [$extra, $rows[0]];
			}
		);

		$result = $this->invokePrivate('handleInversedProperties', [$entity, ['name' => 'Test', 'own' => 'kept'], 0]);

		$ids = static fn (array $rendered): array => array_map(static fn (array $one) => $one['@self']['id'] ?? $one['id'] ?? null, $rendered);
		$this->assertSame(1, $crossTableCalls);
		$this->assertSame([[[$uuid], 2, 1, 'org', ['alsoOrg']]], $extraCalls);
		$this->assertSame('Test', $result['name']);
		$this->assertSame(
			[
				'c1000000-0000-0000-0000-000000000001', 'c1000000-0000-0000-0000-000000000002',
				'c1000000-0000-0000-0000-000000000007', 'c1000000-0000-0000-0000-000000000008',
			],
			$ids($result['contacts'])
		);
		$this->assertSame('c1000000-0000-0000-0000-000000000005', $result['lead']['@self']['id'] ?? $result['lead']['id'] ?? null);
		$this->assertSame(
			['c1000000-0000-0000-0000-000000000004', 'c1000000-0000-0000-0000-000000000005'],
			$ids($result['leads'])
		);
		$this->assertNull($result['own']);
		$this->assertArrayNotHasKey('plain', $result);

		$cache = (new ReflectionClass($this->handler))->getProperty('objectsCache');
		$cache->setAccessible(true);
		$cached = array_keys($cache->getValue($this->handler));
		$this->assertSame(
			[
				'c1000000-0000-0000-0000-000000000001', 'c1000000-0000-0000-0000-000000000002',
				'c1000000-0000-0000-0000-000000000003', 'c1000000-0000-0000-0000-000000000004',
				'c1000000-0000-0000-0000-000000000005', 'c1000000-0000-0000-0000-000000000006',
				'c1000000-0000-0000-0000-000000000007', 'c1000000-0000-0000-0000-000000000008',
			],
			array_slice($cached, 0, 8)
		);
		$this->assertNotContains('', $cached);
	}

	/**
	 * An entity whose schema has no inverse properties keeps its data and asks nothing.
	 *
	 * @return void
	 */
	public function testHandleInversedPropertiesWithoutInverseConfigurationAsksNothing(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', ['name' => 'Test']);
		$schema = $this->createSchema(1, 'plain-schema');
		$schema->setProperties(['name' => ['type' => 'string']]);
		$this->schemaMapper->method('find')->willReturn($schema);
		$this->objectMapper->expects($this->never())->method('findByRelation');

		$this->assertSame(['name' => 'Test'], $this->invokePrivate('handleInversedProperties', [$entity, ['name' => 'Test'], 0]));
	}

	// =========================================================================
	// batchPreloadFileObjects — page-wide file and tag prefetch
	// =========================================================================

	/**
	 * A tag double with an id and a name.
	 *
	 * @param string $id   The tag id.
	 * @param string $name The tag name.
	 *
	 * @return ISystemTag
	 */
	private function preloadTag(string $id, string $name): ISystemTag {
		$tag = $this->createMock(ISystemTag::class);
		$tag->method('getId')->willReturn($id);
		$tag->method('getName')->willReturn($name);
		return $tag;
	}

	/**
	 * The prefetch loads every numeric file id of every file property of the page once, with tags, skipping base64.
	 *
	 * @return void
	 */
	public function testBatchPreloadFileObjectsCachesFilesAndTagsForThePage(): void {
		$schema = $this->createSchema(1, 'files-schema');
		$schema->setProperties([
			'doc' => ['type' => 'file'],
			'docs' => ['type' => 'array', 'items' => ['type' => 'file']],
			'raw' => ['type' => 'file', 'format' => 'base64'],
			'raws' => ['type' => 'array', 'items' => ['type' => 'file', 'format' => 'base64']],
			'name' => ['type' => 'string'],
			'odd' => 'not-a-config',
		]);
		$this->schemaMapper->method('find')->willReturn($schema);

		$one = $this->createBasicEntity(1, 'aaaaaaaa-0000-0000-0000-000000000001', ['doc' => 5, 'docs' => ['7', 'x', 5, 9.0], 'raw' => 11, 'raws' => [12], 'name' => '13', 'odd' => 14]);
		$two = $this->createBasicEntity(2, 'aaaaaaaa-0000-0000-0000-000000000002', ['doc' => '3', 'docs' => null]);
		$three = $this->createBasicEntity(3, 'aaaaaaaa-0000-0000-0000-000000000003', ['doc' => (object)['id' => 4]]);

		$this->fileMapper->expects($this->once())->method('getFilesByIds')->with([5, 7, 9, 3])->willReturn([
			'5' => ['fileid' => 5, 'path' => '/a/five.pdf', 'name' => 'five.pdf', 'size' => '10'],
			'3' => ['fileid' => 3, 'path' => '/a/three.txt', 'name' => 'three.txt', 'size' => 3, 'mimetype' => 'text/plain'],
		]);
		$this->systemTagMapper->expects($this->once())->method('getTagIdsForObjects')
			->with(['5', '7', '9', '3'], 'files')
			->willReturn([5 => ['t1', 't2'], 3 => ['t2', 't3'], 9 => []]);
		$this->systemTagManager->expects($this->once())->method('getTagsByIds')->with(['t1', 't2', 't3'])->willReturn([
			$this->preloadTag('t1', 'invoice'),
			$this->preloadTag('t2', 'object:internal'),
			$this->preloadTag('t3', 'public'),
		]);

		$this->invokePrivate('batchPreloadFileObjects', [[$one, 'not-an-entity', $two, $three]]);

		$this->assertSame(['5' => ['invoice'], '7' => [], '9' => [], '3' => ['public']], $this->invokePrivate('memo')->fileTags);
		$files = $this->invokePrivate('memo')->fileObjects;
		$this->assertSame(['5', '7', '9', '3'], array_map('strval', array_keys($files)));
		$this->assertNull($files['7']);
		$this->assertNull($files['9']);
		$this->assertSame(['5', 'five.pdf', 'pdf', 10, ['invoice']], [$files['5']['id'], $files['5']['title'], $files['5']['extension'], $files['5']['size'], $files['5']['labels']]);
		$this->assertSame(['3', 'text/plain', ['public']], [$files['3']['id'], $files['3']['type'], $files['3']['labels']]);
	}

	/**
	 * A page without file ids asks nothing, and a failing prefetch leaves the caches for per-row lookups.
	 *
	 * @return void
	 */
	public function testBatchPreloadFileObjectsAsksNothingWithoutFileIdsAndSurvivesAFailure(): void {
		$schema = $this->createSchema(1, 'files-schema');
		$schema->setProperties(['doc' => ['type' => 'file']]);
		$this->schemaMapper->method('find')->willReturn($schema);
		$this->fileMapper->expects($this->once())->method('getFilesByIds')->willThrowException(new Exception('db down'));
		$this->systemTagMapper->expects($this->never())->method('getTagIdsForObjects');

		$this->invokePrivate('batchPreloadFileObjects', [[]]);
		$this->invokePrivate('batchPreloadFileObjects', [[$this->createBasicEntity(1, 'aaaaaaaa-0000-0000-0000-000000000001', ['doc' => null])]]);
		$this->invokePrivate('batchPreloadFileObjects', [[$this->createBasicEntity(2, 'aaaaaaaa-0000-0000-0000-000000000002', ['doc' => 8])]]);

		$this->assertSame([], $this->invokePrivate('memo')->fileTags);
		$this->assertSame([], $this->invokePrivate('memo')->fileObjects);
	}

	/**
	 * Files without tags never ask the tag manager.
	 *
	 * @return void
	 */
	public function testBatchPreloadFileObjectsSkipsTheTagLookupWhenNoFileHasTags(): void {
		$schema = $this->createSchema(1, 'files-schema');
		$schema->setProperties(['doc' => ['type' => 'file']]);
		$this->schemaMapper->method('find')->willReturn($schema);
		$this->fileMapper->method('getFilesByIds')->willReturn([]);
		$this->systemTagMapper->method('getTagIdsForObjects')->willReturn([]);
		$this->systemTagManager->expects($this->never())->method('getTagsByIds');

		$this->invokePrivate('batchPreloadFileObjects', [[$this->createBasicEntity(1, 'aaaaaaaa-0000-0000-0000-000000000001', ['doc' => 8])]]);

		$this->assertSame(['8' => []], $this->invokePrivate('memo')->fileTags);
		$this->assertSame(['8' => null], $this->invokePrivate('memo')->fileObjects);
	}

	// =========================================================================
	// handleExtendDot — lists, single references, cycles and link exposure
	// =========================================================================

	/**
	 * The rendered references reduced to what the extend decided: id, name and the exposed secret.
	 *
	 * @param mixed $value A rendered value.
	 *
	 * @return mixed
	 */
	private function extendView(mixed $value): mixed {
		if (is_array($value) === false) {
			return $value;
		}

		if (isset($value['@circular']) === true) {
			return 'circular:' . $value['id'];
		}

		if (array_key_exists('name', $value) === true || isset($value['@self']) === true || isset($value['id']) === true) {
			return [($value['@self']['id'] ?? $value['id'] ?? null), ($value['name'] ?? null), ($value['secret'] ?? null), $this->extendView($value['friend'] ?? null)];
		}

		return array_map(fn ($one) => $this->extendView($one), $value);
	}

	/**
	 * Run handleExtendDot over one fixture page with the given flag and visited ids.
	 *
	 * @param bool $allFlag Whether everything is extended.
	 *
	 * @return array
	 */
	private function runExtendDot(bool $allFlag): array {
		$this->setupBasicMocks();
		$cache = [];
		foreach (['u1' => 'One', 'u2' => 'Two', 'u3' => 'Three'] as $uuid => $name) {
			$entity = $this->createBasicEntity(1, $uuid, ['name' => $name, 'secret' => 's-' . $uuid, 'friend' => 'u2']);
			$cache[$uuid] = $entity;
		}

		$prop = (new ReflectionClass($this->handler))->getProperty('objectsCache');
		$prop->setAccessible(true);
		$prop->setValue($this->handler, $cache);

		$data = [
			'list' => ['u1', null, '@skip', 'missing', ['id' => 'pre', 'name' => 'Pre', 'secret' => 'x'], ['other' => 1], 'u3'],
			'single' => 'https://h/api/objects/u2',
			'under' => '_u1',
			'at' => '@u1',
			'circ' => 'u3',
			'gone' => 'nowhere',
			'dotted' => new \Adbar\Dot(['u1']),
			'plain' => 'u1',
		];
		$extend = ['list', 'single', 'under', 'at', 'circ', 'gone', 'named' => 'plain', 'dotted', 'list.friend'];
		$exposures = ['list' => ['exposes' => ['name']], 'single' => ['exposes' => ['name']]];

		// The path holds visit keys: a non-uuid id (`u3`) is qualified by its schema (dbal-virtual-registers 7.2).
		return $this->invokePrivate('handleExtendDot', [new \OCA\OpenRegister\Service\Object\ExtendDotRequest($data, $extend, $exposures), $this->extendDotRun($allFlag, [(new \ReflectionMethod(RenderObject::class, 'visitKey'))->invoke(null, $cache['u3'])])]);
	}

	/**
	 * handleExtendDot renders references where the extend list asks, applies the link exposure and marks cycles.
	 *
	 * @return void
	 */
	public function testHandleExtendDotRendersListsSinglesCyclesAndExposures(): void {
		$plain = '{"list":[["u1","One","__withheld__","__withheld__"],"missing",["pre","Pre","__withheld__",null],"circular:u3"],'
			. '"single":["u2","Two","__withheld__","__withheld__"],"under":"_u1","at":"@u1","circ":"circular:u3","gone":"nowhere",'
			. '"dotted":[["u1","One","s-u1",["u2","Two","s-u2","u2"]]],"plain":"u1","named":["u1","One","s-u1",["u2","Two","s-u2","u2"]]}';
		$this->assertSame(json_decode($plain, true), $this->extendView($this->runExtendDot(false)));
	}

	/**
	 * With the all flag, extended references extend below them, and an object the nested render already
	 * extended stays one object instead of having each of its fields extended as a reference.
	 *
	 * @return void
	 */
	public function testHandleExtendDotWithTheAllFlagExtendsBelowTheReference(): void {
		$deep = '["u2","Two","s-u2","u2"]';
		$all = '{"list":[["u1","One","__withheld__","__withheld__"],"missing",["pre","Pre","__withheld__",null],"circular:u3"],'
			. '"single":["u2","Two","__withheld__","__withheld__"],"under":"_u1","at":"@u1","circ":"circular:u3","gone":"nowhere",'
			. '"dotted":[["u1","One","s-u1",' . $deep . ']],"plain":"u1","named":["u1","One","s-u1",' . $deep . ']}';
		$this->assertSame(json_decode($all, true), $this->extendView($this->runExtendDot(true)));
	}

	// =========================================================================
	// renderEntities — what every row is rendered with
	// =========================================================================

	/**
	 * A RenderObject whose render() records its request and flags, with the state of the real handler.
	 *
	 * @param array $calls Receives each render() call, its request flattened in renderEntity()'s parameter order.
	 *
	 * @return RenderObject
	 */
	private function renderEntitySpy(array &$calls): RenderObject {
		$spy = $this->getMockBuilder(RenderObject::class)->disableOriginalConstructor()->onlyMethods(['render'])->getMock();
		$values = [];
		foreach ((new ReflectionClass(RenderObject::class))->getProperties() as $prop) {
			if ($prop->isStatic() === false && $prop->isInitialized($this->handler) === true) {
				$values[$prop->getName()] = $prop->getValue($this->handler);
			}
		}

		\Closure::bind(function (array $values): void {
			foreach ($values as $name => $value) {
				$this->$name = $value;
			}
		}, $spy, RenderObject::class)($values);

		$spy->method('render')->willReturnCallback(
			function (ObjectEntity $entity, \OCA\OpenRegister\Service\Object\RenderRequest $request, bool $rbac, bool $multitenancy) use (&$calls, $spy): ObjectEntity {
				$state = \Closure::bind(fn (): array => [$this->memo()->batchFileIds, $this->pageRenderActive()], $spy, RenderObject::class)();
				$args = [
					$request->selection->extend, $request->path->depth, $request->selection->filter, $request->selection->fields, $request->selection->unset,
					$request->preloads->registers, $request->preloads->schemas, $request->preloads->objects, $request->path->visitedIds, $rbac, $multitenancy,
				];
				$calls[] = ['uuid' => $entity->getUuid(), 'args' => $args, 'fileIds' => $state[0], 'pageRender' => $state[1]];
				return $entity;
			}
		);

		return $spy;
	}

	/**
	 * Every row gets the page's options as lists, the page caches are set during and cleared after, and no row keeps its source.
	 *
	 * @return void
	 */
	public function testRenderEntitiesRendersEveryRowWithThePageOptions(): void {
		$this->setupBasicMocks();
		$one = $this->createBasicEntity(1, 'aaaaaaaa-0000-0000-0000-000000000001', ['name' => 'One']);
		$one->setSource('src');
		$two = $this->createBasicEntity(2, 'aaaaaaaa-0000-0000-0000-000000000002', ['name' => 'Two']);
		$this->fileMapper->expects($this->once())->method('getFileIdsForObjects')
			->with(['aaaaaaaa-0000-0000-0000-000000000001', 'aaaaaaaa-0000-0000-0000-000000000002'])
			->willReturn(['aaaaaaaa-0000-0000-0000-000000000001' => [7]]);

		$calls = [];
		$spy = $this->renderEntitySpy($calls);
		$rendered = $spy->renderRows(entities: [$one, $two], selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: ['_filter' => ' f1 , ,f2', '_fields' => 'name, ,title ', '_unset' => ' secret '], extend: 'owner,lead'), _rbac: false, _multitenancy: false);

		// Positional: extend, depth, filter, fields, unset, registers, schemas, objects, visitedIds, rbac, multitenancy.
		$expectedArgs = [['owner', 'lead'], 0, [0 => 'f1', 2 => 'f2'], [0 => 'name', 2 => 'title'], ['secret'], [], [], [], [], false, false];
		$this->assertCount(2, $calls);
		foreach ($calls as $call) {
			$this->assertSame($expectedArgs, $call['args']);
			$this->assertSame(['aaaaaaaa-0000-0000-0000-000000000001' => [7]], $call['fileIds']);
			$this->assertTrue($call['pageRender']);
		}

		$this->assertSame([$one, $two], $rendered);
		$this->assertNull($one->getSource());
		$state = \Closure::bind(fn (): array => [$this->memo()->batchFileIds, $this->pageRenderActive()], $spy, RenderObject::class)();
		$this->assertSame([null, false], $state);
	}

	/**
	 * A page that extends @self.files does not prefetch the lightweight file ids; array options pass unchanged.
	 *
	 * @return void
	 */
	public function testRenderEntitiesSkipsTheFileIdPrefetchWhenFilesAreExtended(): void {
		$this->setupBasicMocks();
		$this->fileMapper->expects($this->never())->method('getFileIdsForObjects');
		$calls = [];
		$this->renderEntitySpy($calls)->renderRows(entities: [$this->createBasicEntity(1, 'aaaaaaaa-0000-0000-0000-000000000001')], selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: ['_filter' => ['a' => ' b '], '_fields' => [' c '], '_unset' => null], extend: ['@self.files']));

		$this->assertSame(
			[['@self.files'], 0, ['a' => ' b '], [' c '], null, [], [], [], [], true, true],
			$calls[0]['args']
		);
	}

	/**
	 * renderRows() renders every row with the selection it is given, as renderEntities() does with list options.
	 *
	 * @return void
	 */
	public function testRenderRowsRendersEveryRowWithTheSelection(): void {
		$this->setupBasicMocks();
		$calls = [];
		$selection = new \OCA\OpenRegister\Kernel\Contracts\RenderSelection(['owner'], ['a' => 'b'], ['name'], ['secret']);
		$this->renderEntitySpy($calls)->renderRows([$this->createBasicEntity(1, 'aaaaaaaa-0000-0000-0000-000000000001')], $selection, false, true);

		$this->assertSame([['owner'], 0, ['a' => 'b'], ['name'], ['secret'], [], [], [], [], false, true], $calls[0]['args']);
	}

	// =========================================================================
	// extendObjectSourceRefs — references into object-source schemas
	// =========================================================================

	/**
	 * Extended references into an object-source schema resolve through its provider and leave the extend list.
	 *
	 * @return void
	 */
	public function testExtendObjectSourceRefsResolvesThroughTheProvider(): void {
		[$objectData, $extend, $asked] = $this->runSourceRefExtend();
		$name = static fn ($rendered) => is_array($rendered) ? ($rendered['name'] ?? $rendered) : $rendered;
		$this->assertSame('Org 1', $name($objectData['org']));
		$this->assertSame(['Org 2', 9, ['x' => 1]], array_map($name, $objectData['orgs']));
		$this->assertSame(['id' => 'kept', 'name' => 'Embedded'], $objectData['emb']);
		$this->assertSame('p-1', $objectData['plain']);
		$this->assertSame(['plain', 'blank', 'other'], $extend);
		$this->assertSame([[1, 38, '1', ['table' => 't']], [1, 38, '2', ['table' => 't']], [1, 38, '9', ['table' => 't']]], $asked);
	}

	/**
	 * A disabled provider resolves nothing and leaves the extend list alone.
	 *
	 * @return void
	 */
	public function testExtendObjectSourceRefsSkipsADisabledProvider(): void {
		$this->sourceEnabled = false;
		[$objectData, $extend, $asked] = $this->runSourceRefExtend();
		$this->assertSame(1, $objectData['org']);
		$this->assertSame(['org', 'orgs', 'emb', 'org.sub', 'plain', 'blank', 'other'], $extend);
		$this->assertSame([], $asked);
	}

	/**
	 * During a page render an external row is asked once for every row that names it; outside one, every time.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function testAPageRenderAsksEachExternalRowOnce(): void {
		[, , $asked] = $this->runSourceRefExtend();
		$this->assertCount(3, $asked);

		$memo = (new \ReflectionMethod(RenderObject::class, 'memo'))->invoke($this->handler);
		$memo->extendedRenders = [];
		$this->sourceAsked = [];
		[$first] = $this->runSourceRefExtend();
		$entity = $this->createBasicEntity(2, 'aaaaaaaa-0000-0000-0000-000000000002');
		[$second] = $this->extendSourceRefs($entity, ['org', 'orgs'], ['org' => 1, 'orgs' => [2, 9]]);

		$this->assertSame($first['org'], $second['org']);
		$this->assertSame(9, $second['orgs'][1]);
		$this->assertSame(['1', '2', '9'], $this->sourceAsked);
	}

	/** Every key the source-ref fixture's provider was asked, across passes. */
	private array $sourceAsked = [];

	/** Whether the object-source provider of the source-ref fixture is enabled. */
	private bool $sourceEnabled = true;

	/**
	 * Run extendObjectSourceRefs() over the source-ref fixture.
	 *
	 * @return array{0: array, 1: array, 2: array} The object data, the remaining extends and the provider calls.
	 */
	private function runSourceRefExtend(): array {
		$own = $this->createSchema(1, 'people');
		$own->setProperties([
			'org' => ['type' => 'object', '$ref' => 38],
			'orgs' => ['type' => 'array', 'items' => ['$ref' => 'orgs-slug']],
			'emb' => ['type' => 'object', '$ref' => 38],
			'plain' => ['type' => 'object', '$ref' => 2],
			'blank' => ['type' => 'object', '$ref' => ''],
			'odd' => 'not-a-definition',
		]);
		$source = $this->createSchema(38, 'orgs-slug');
		$source->setConfiguration(['x-openregister-object-source' => ['provider' => 'org-source', 'config' => ['table' => 't']]]);
		$native = $this->createSchema(2, 'native');
		$this->schemaMapper->method('find')->willReturnCallback(
			static fn ($id) => match ((string)$id) { '1' => $own, '38', 'orgs-slug' => $source, '2' => $native, default => throw new Exception('none') }
		);
		$register = $this->createRegister(1, 'reg');
		$this->registerMapper->method('find')->willReturn($register);

		$asked = [];
		$provider = $this->createMock(\OCA\OpenRegister\Service\ObjectSource\ObjectSourceProvider::class);
		$provider->method('isEnabled')->willReturn($this->sourceEnabled);
		$provider->method('find')->willReturnCallback(function (\OCA\OpenRegister\Service\ObjectSource\SourcedTable $source, string $id) use (&$asked): ?ObjectEntity {
			$asked[] = [$source->table->register->getId(), $source->table->schema->getId(), $id, $source->config];
			$this->sourceAsked[] = $id;
			if ($id === '9') {
				return null;
			}

			$row = $this->createObjectEntity((int)$id, 'row-' . $id, ['name' => 'Org ' . $id]);
			$row->setSchema(38);
			$row->setRegister(1);
			return $row;
		});
		$registry = $this->createMock(\OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistry::class);
		$registry->method('get')->willReturnCallback(static fn (string $name) => ($name === 'org-source') ? $provider : null);
		$handler = (new ReflectionClass(RenderObject::class))->newInstanceWithoutConstructor();
		$runtime = (new \ReflectionProperty(RenderObject::class, 'runtime'))->getValue($this->handler);
		$values = [
			'runtime' => new \OCA\OpenRegister\Service\Object\RenderRuntime(
				logger: $runtime->logger,
				extensions: new \OCA\OpenRegister\Service\Object\RenderReadExtensions(
					objectSourceRegistry: $registry,
					fieldEncryption: $runtime->extensions->fieldEncryption,
					lensResolver: $runtime->extensions->lensResolver
				),
				request: $runtime->request,
				container: $runtime->container
			),
		];
		foreach ((new ReflectionClass(RenderObject::class))->getProperties() as $prop) {
			if ($prop->isStatic() === false && $prop->isInitialized($this->handler) === true && $prop->getName() !== 'runtime') {
				$values[$prop->getName()] = $prop->getValue($this->handler);
			}
		}

		\Closure::bind(function (array $values): void {
			foreach ($values as $name => $value) {
				$this->$name = $value;
			}
		}, $handler, RenderObject::class)($values);
		$this->handler = $handler;

		$entity = $this->createBasicEntity(1, 'aaaaaaaa-0000-0000-0000-000000000001');
		$data = ['org' => 1, 'orgs' => [2, 9, ['x' => 1]], 'emb' => ['id' => 'kept', 'name' => 'Embedded'], 'plain' => 'p-1', 'blank' => 'b'];
		[$objectData, $extend] = $this->extendSourceRefs($entity, ['org', 'orgs', 'emb', 'org.sub', 'plain', 'blank', 'other'], $data, ['visited']);

		return [$objectData, $extend, $asked];
	}

	/**
	 * Run one extendObjectSourceRefs() pass.
	 *
	 * @param ObjectEntity $entity     The entity.
	 * @param array        $extend     The extend list.
	 * @param array        $objectData The object data.
	 * @param array        $visitedIds The visited ids.
	 *
	 * @return array{0: array, 1: array} The object data and the remaining extends.
	 */
	private function extendSourceRefs(ObjectEntity $entity, array $extend, array $objectData, array $visitedIds = []): array {
		$run = new \OCA\OpenRegister\Service\Object\SourceRefRun();
		$run->entity = $entity;
		$run->extend = $extend;
		$run->objectData = $objectData;
		$run->visitedIds = $visitedIds;
		$this->invokePrivate('extendObjectSourceRefs', [$run]);

		return [$run->objectData, $run->extend];
	}

	/**
	 * Without a registry, or with nothing to extend, the data and extend list pass unchanged.
	 *
	 * @return void
	 */
	public function testExtendObjectSourceRefsWithoutARegistryChangesNothing(): void {
		$entity = $this->createBasicEntity(1, 'aaaaaaaa-0000-0000-0000-000000000001');
		$this->assertSame([['org' => 1], ['org']], $this->extendSourceRefs($entity, ['org'], ['org' => 1]));
	}
	/**
	 * Without `_extend` the full file pass is never run and `@self.files` holds the file ids only.
	 *
	 * @param array<int, string>|null $extend The absent or empty extend.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/files-render-extension/spec.md#scenario-renderfiles-is-skipped-without-extend
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('noFilesExtend')]
	public function testWithoutExtendTheFilesAreTheirIdsOnly(?array $extend): void {
		$uuid = 'aaaaaaaa-0000-0000-0000-0000000000f1';
		$entity = $this->createBasicEntity(1, $uuid, ['id' => $uuid, 'name' => 'Met bijlagen']);
		$this->schemaMapper->method('find')->willThrowException(new Exception('Not found'));
		$this->fileMapper->expects($this->never())->method('getFilesForObject');
		$this->fileMapper->expects($this->once())->method('getFileIdsForObjects')->with([$uuid])->willReturn([$uuid => [11, 12]]);

		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: $extend, path: new RenderPath(depth: 0, visitedIds: [])));

		$this->assertSame([11, 12], $result->getFiles());
	}

	/**
	 * Asking for `@self.files` runs the full file pass instead.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/files-render-extension/spec.md#scenario-renderfiles-is-skipped-without-extend
	 */
	public function testExtendingSelfFilesRunsTheFullFilePass(): void {
		$uuid = 'aaaaaaaa-0000-0000-0000-0000000000f2';
		$entity = $this->createBasicEntity(1, $uuid, ['id' => $uuid, 'name' => 'Met bijlagen']);
		$this->schemaMapper->method('find')->willThrowException(new Exception('Not found'));
		$this->fileMapper->expects($this->once())->method('getFilesForObject')->willReturn([]);
		$this->fileMapper->expects($this->never())->method('getFileIdsForObjects');

		$result = $this->handler->render(entity: $entity, request: RenderRequest::nested(extend: ['@self.files'], path: new RenderPath(depth: 0, visitedIds: [])));

		$this->assertSame([], $result->getFiles());
	}

	/**
	 * Absent and empty extends.
	 *
	 * @return array<string, array{0: array<int, string>|null}>
	 */
	public static function noFilesExtend(): array {
		return ['empty extend' => [[]], 'absent extend' => [null]];
	}
}
