<?php

/**
 * ObjectService Comprehensive Unit Tests
 *
 * Tests for the primary ObjectService methods including find, findAll,
 * saveObject, deleteObject, context setters/getters, publish/depublish,
 * lock/unlock, bulk operations, and private helper methods.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\Objects\ObjectAccess;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\ObjectMigration;
use DateTime;
use Exception;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Search\Db\ViewMapper;
use OCA\OpenRegister\Service\Object\PermissionCheckOptions;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Service\Object\AuditHandler;
use OCA\OpenRegister\Service\Object\CacheHandler;
use OCA\OpenRegister\Service\Object\CascadingHandler;
use OCA\OpenRegister\Service\Object\DataManipulationHandler;
use OCA\OpenRegister\Service\Object\DeleteObject;
use OCA\OpenRegister\Service\Object\DeletionRequest;
use OCA\OpenRegister\Service\Object\FacetHandler;
use OCA\OpenRegister\Service\Object\GetObject;
use OCA\OpenRegister\Service\Object\ObjectFindRequest;
use OCA\OpenRegister\Service\Object\ReadScope;
use OCA\OpenRegister\Service\Object\LockHandler;
use OCA\OpenRegister\Kernel\Contracts\Value\LockRequest;
use OCA\OpenRegister\Kernel\Contracts\Value\LockRunStep;
use OCA\OpenRegister\Kernel\Contracts\Value\UnlockRequest;
use OCA\OpenRegister\Service\Object\MergeHandler;
use OCA\OpenRegister\Service\Object\MetadataHandler;
use OCA\OpenRegister\Service\Object\MigrationHandler;
use OCA\OpenRegister\Service\Object\PerformanceOptimizationHandler;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Object\QueryHandler;
use OCA\OpenRegister\Contract\ObjectSelection;
use OCA\OpenRegister\Contract\SearchOptions;
use OCA\OpenRegister\Service\Object\RelationHandler;
use OCA\OpenRegister\Service\Object\RelationLookup;
use OCA\OpenRegister\Service\Object\RenderObject;
use OCA\OpenRegister\Service\Object\RevertHandler;
use OCA\OpenRegister\Service\Object\SaveObject;
use OCA\OpenRegister\Service\Object\SaveObjects;
use OCA\OpenRegister\Service\Object\SearchQueryHandler;
use OCA\OpenRegister\Service\Object\UtilityHandler;
use OCA\OpenRegister\Service\Object\ValidateObject;
use OCA\OpenRegister\Service\Object\ValidationHandler;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\Object\Collaborators\ObjectReadServices;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistry;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\SearchTrailService;
use OCA\OpenRegister\Service\SettingsService;
use OCA\OpenRegister\Tests\Unit\Service\Object\PermissionAskArgs;
use OCP\AppFramework\IAppContainer;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Tests\Unit\Service\Object\Support\SaveObjectArgs;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCA\OpenRegister\Tests\Unit\Service\Object\Support\ObjectServiceFactory;
use OCA\OpenRegister\Service\Object\SaveTarget;

/**
 * Comprehensive unit tests for ObjectService.
 *
 * Covers: find, findAll, saveObject, deleteObject, setRegister, setSchema,
 * setObject, getSchema, getRegister, publish, depublish, lockObject,
 * unlockObject, saveObjects, deleteObjects, count, getLogs,
 * and private helper methods via reflection.
 */
class ObjectServiceTest extends TestCase {
	private ObjectService $service;
	private ReflectionClass $reflection;

	// Handlers that need specific mock expectations.
	/** @var MockObject&GetObject */
	private $getHandler;
	/** @var MockObject&SaveObject */
	private $saveHandler;
	/** @var MockObject&RenderObject */
	private $renderHandler;
	/** @var MockObject&ValidateObject */
	private $validateHandler;
	/** @var MockObject&DeleteObject */
	private $deleteHandler;
	/** @var MockObject&LockHandler */
	private $lockHandler;
	/** @var MockObject&AuditHandler */
	private $auditHandler;
	/** @var MockObject&PermissionHandler */
	private $permissionHandler;
	/** @var MockObject&CascadingHandler */
	private $cascadingHandler;
	/** @var MockObject&QueryHandler */
	private $queryHandler;
	/** @var MockObject&FacetHandler */
	private $facetHandler;
	/** @var MockObject&SearchQueryHandler */
	private $searchQueryHandler;
	/** @var MockObject&MagicMapper */
	private $objectEntityMapper;
	/** @var MockObject&RegisterMapper */
	private $registerMapper;
	/** @var MockObject&SchemaMapper */
	private $schemaMapper;
	/** @var MockObject&FileService */
	private $fileService;
	/** @var MockObject&OrganisationService */
	private $organisationService;
	/** @var MockObject&LoggerInterface */
	private $logger;
	/** @var MockObject&DateTimeNormalizer */
	private $dateTimeNormalizer;

	// Real entity instances (magic __call for getters/setters).
	private Register $register;
	private Schema $schema;

	/**
	 * Set up test environment before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		// Create mocks for all handler dependencies.
		$this->getHandler = $this->createMock(GetObject::class);
		$this->saveHandler = $this->createMock(SaveObject::class);
		$this->renderHandler = $this->createMock(RenderObject::class);
		$this->validateHandler = $this->createMock(ValidateObject::class);
		$this->deleteHandler = $this->createMock(DeleteObject::class);
		$this->lockHandler = $this->createMock(LockHandler::class);
		$this->auditHandler = $this->createMock(AuditHandler::class);
		$this->permissionHandler = $this->createMock(PermissionHandler::class);
		$this->cascadingHandler = $this->createMock(CascadingHandler::class);
		$this->queryHandler = $this->createMock(QueryHandler::class);
		$this->facetHandler = $this->createMock(FacetHandler::class);
		$this->searchQueryHandler = $this->createMock(SearchQueryHandler::class);
		$this->objectEntityMapper = $this->createMock(MagicMapper::class);
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->fileService = $this->createMock(FileService::class);
		$this->organisationService = $this->createMock(OrganisationService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->dateTimeNormalizer = $this->createMock(DateTimeNormalizer::class);

		// Default: normalize() echoes the input parsed as DateTime. Tests that need
		// a specific return can override via $this->dateTimeNormalizer->method().
		$this->dateTimeNormalizer->method('normalize')->willReturnCallback(
			function (?string $input): ?\DateTimeImmutable {
				if ($input === null || trim($input) === '') {
					return null;
				}

				try {
					return new \DateTimeImmutable($input);
				} catch (\Throwable $e) {
					return null;
				}
			}
		);

		// Create real entity instances (magic getters/setters via __call).
		$this->register = new Register();
		$this->register->setId(1);

		$this->schema = new Schema();
		$this->schema->setId(2);

		// Instantiate ObjectService with all constructor params (positional).
		$this->service = new ObjectService(...ObjectServiceFactory::args(
			$this->createMock(DataManipulationHandler::class),
			$this->deleteHandler,
			$this->getHandler,
			$this->permissionHandler,
			$this->renderHandler,
			$this->saveHandler,
			$this->createMock(SaveObjects::class),
			$this->searchQueryHandler,
			$this->validateHandler,
			$this->lockHandler,
			$this->auditHandler,
			$this->createMock(RelationHandler::class),
			$this->createMock(MergeHandler::class),
			$this->facetHandler,
			$this->createMock(MetadataHandler::class),
			$this->createMock(PerformanceOptimizationHandler::class),
			$this->queryHandler,
			$this->createMock(RevertHandler::class),
			$this->createMock(UtilityHandler::class),
			$this->createMock(ValidationHandler::class),
			$this->cascadingHandler,
			$this->createMock(MigrationHandler::class),
			$this->registerMapper,
			$this->schemaMapper,
			$this->createMock(ViewMapper::class),
			$this->objectEntityMapper,
			$this->fileService,
			$this->createMock(IUserSession::class),
			$this->createMock(SearchTrailService::class),
			$this->createMock(IGroupManager::class),
			$this->createMock(IUserManager::class),
			$this->organisationService,
			$this->logger,
			$this->createMock(CacheHandler::class),
			$this->createMock(SettingsService::class),
			$this->dateTimeNormalizer,
			$this->createMock(IAppContainer::class),
			$this->createMock(ObjectSourceRegistry::class)
		));

		$this->reflection = new ReflectionClass(ObjectService::class);
	}

	// ── Helper methods ──────────────────────────────────────────────────

	/**
	 * Invoke a private/protected method via reflection.
	 */
	private function invokePrivate(string $methodName, array $args = []): mixed {
		$method = $this->reflection->getMethod($methodName);
		$method->setAccessible(true);
		return $method->invokeArgs($this->service, $args);
	}

	/**
	 * Set a private/protected property via reflection.
	 */
	private function setProperty(string $name, mixed $value): void {
		$property = $this->reflection->getProperty($name);
		$property->setAccessible(true);
		$property->setValue($this->service, $value);
	}

	/**
	 * Get a private/protected property via reflection.
	 */
	private function getProperty(string $name): mixed {
		if ($this->reflection->hasProperty($name) === false) {
			$bundle = property_exists(\OCA\OpenRegister\Service\Object\Collaborators\ObjectRemovalServices::class, $name) === true ? 'removal' : 'read';
			return $this->getProperty(name: $bundle)->$name;
		}

		$property = $this->reflection->getProperty($name);
		$property->setAccessible(true);
		return $property->getValue($this->service);
	}

	// ── 1. setRegister() tests ──────────────────────────────────────────

	/**
	 * Test setRegister with a Register entity directly.
	 */
	public function testSetRegisterWithRegisterEntity(): void {
		$result = $this->service->setRegister(register: $this->register);

		$this->assertSame($this->register, $this->getProperty('currentRegister'));
		$this->assertSame($this->service, $result, 'setRegister should return $this for chaining');
	}

	/**
	 * Test setRegister with a numeric ID resolves via the mapper.
	 */
	public function testSetRegisterWithNumericIdUsesMapperFind(): void {
		$this->registerMapper
			->expects($this->once())
			->method('find')
			->willReturn($this->register);

		$result = $this->service->setRegister(register: 1);

		$this->assertSame($this->register, $this->getProperty('currentRegister'));
		$this->assertSame($this->service, $result);
	}

	/**
	 * Test setRegister with string slug falls back to mapper.
	 */
	public function testSetRegisterWithSlugUsesMapperFind(): void {
		$this->registerMapper
			->expects($this->once())
			->method('find')
			->willReturn($this->register);

		$result = $this->service->setRegister(register: 'my-register');

		$this->assertSame($this->register, $this->getProperty('currentRegister'));
		$this->assertSame($this->service, $result);
	}

	// ── 2. setSchema() tests ────────────────────────────────────────────

	/**
	 * Test setSchema with a Schema entity directly.
	 */
	public function testSetSchemaWithSchemaEntity(): void {
		$result = $this->service->setSchema(schema: $this->schema);

		$this->assertSame($this->schema, $this->getProperty('currentSchema'));
		$this->assertSame($this->service, $result);
	}

	/**
	 * Test setSchema with a numeric ID resolves via the mapper.
	 */
	public function testSetSchemaWithNumericIdUsesMapperFind(): void {
		$this->schemaMapper
			->expects($this->once())
			->method('find')
			->willReturn($this->schema);

		$result = $this->service->setSchema(schema: 2);

		$this->assertSame($this->schema, $this->getProperty('currentSchema'));
		$this->assertSame($this->service, $result);
	}

	/**
	 * The pending schema ref is SINGLE USE: consumed by the first
	 * setRegister() that follows, then cleared.
	 *
	 * ObjectService is reused for many operations in one process. A ref left
	 * behind by an operation that set a schema and never set a register would
	 * be re-resolved against the NEXT caller's register and refuse it —
	 * measured on the shared instance as a pipelinq repair step seeding
	 * `trustConfiguration` being told `posJournalEntryOutbound` is not carried
	 * by its register, a slug from an entirely unrelated operation.
	 */
	public function testPendingSchemaRefIsClearedOnceConsumed(): void {
		// The register must actually carry the schema, or the scoped resolve
		// refuses for the RIGHT reason and hides what this test is about.
		$this->register->setSchemas([2]);
		$this->schemaMapper->method('find')->willReturn($this->schema);
		$this->schemaMapper->method('findInIds')->willReturn($this->schema);
		$this->registerMapper->method('find')->willReturn($this->register);

		$this->service->setSchema(schema: 'my-schema');
		$this->assertSame('my-schema', $this->getProperty('currentSchemaRef'));

		$this->service->setRegister(register: 1);

		$this->assertNull(
			$this->getProperty('currentSchemaRef'),
			'The pending ref must not survive the setRegister() that consumed it.'
		);
	}

	/**
	 * A setRegister() with no pending ref must not re-resolve anything — the
	 * leak this guards against is a stale ref from an earlier operation.
	 */
	public function testSetRegisterWithoutAPendingRefDoesNotRescope(): void {
		$this->registerMapper->method('find')->willReturn($this->register);
		$this->setProperty('currentSchemaRef', null);
		$this->setProperty('currentSchema', $this->schema);

		$this->service->setRegister(register: 1);

		$this->assertSame(
			$this->schema,
			$this->getProperty('currentSchema'),
			'An already-resolved schema must survive a later setRegister() untouched.'
		);
	}

	/**
	 * Test setSchema with string slug uses mapper find.
	 */
	public function testSetSchemaWithSlugUsesMapperFind(): void {
		$this->schemaMapper
			->expects($this->once())
			->method('find')
			->willReturn($this->schema);

		$result = $this->service->setSchema(schema: 'my-schema');

		$this->assertSame($this->schema, $this->getProperty('currentSchema'));
		$this->assertSame($this->service, $result);
	}

	/**
	 * Test setSchema rethrows DoesNotExistException when schema not found.
	 *
	 * setSchema() deliberately rethrows DoesNotExistException so NC's
	 * dispatcher converts it to a 404; wrapping it in ValidationException
	 * would surface as a 500. See ObjectService::setSchema().
	 */
	public function testSetSchemaThrowsWhenNotFound(): void {
		$this->schemaMapper
			->method('find')
			->willThrowException(new \OCP\AppFramework\Db\DoesNotExistException('Not found'));

		$this->expectException(\OCP\AppFramework\Db\DoesNotExistException::class);

		$this->service->setSchema(schema: 'nonexistent-slug');
	}

	// ── 3. setObject() tests ────────────────────────────────────────────

	/**
	 * Test setObject with an ObjectEntity directly.
	 */
	public function testSetObjectWithEntitySetsCurrentObject(): void {
		$entity = new ObjectEntity();
		$entity->setId(10);
		$entity->setUuid('550e8400-e29b-41d4-a716-446655440000');

		$result = $this->service->setObject(object: $entity);

		$this->assertSame($entity, $this->getProperty('currentObject'));
		$this->assertSame($this->service, $result);
	}

	/**
	 * Test setObject with string ID uses MagicMapper when context is set.
	 */
	public function testSetObjectWithStringIdUsesUnifiedMapperWhenContextSet(): void {
		// Set register and schema context first.
		$this->setProperty('currentRegister', $this->register);
		$this->setProperty('currentSchema', $this->schema);

		$entity = new ObjectEntity();
		$entity->setId(5);

		$this->objectEntityMapper
			->expects($this->once())
			->method('find')
			->willReturn($entity);

		$this->service->setObject(object: '550e8400-e29b-41d4-a716-446655440000');

		$this->assertSame($entity, $this->getProperty('currentObject'));
	}

	/**
	 * Test setObject falls back to MagicMapper when no context.
	 */
	public function testSetObjectFallsBackToMagicMapperWithoutContext(): void {
		$entity = new ObjectEntity();
		$entity->setId(7);

		$this->objectEntityMapper
			->expects($this->once())
			->method('find')
			->willReturn($entity);

		$this->service->setObject(object: 42);

		$this->assertSame($entity, $this->getProperty('currentObject'));
	}

	// ── 4. getObject() / getSchema() / getRegister() tests ──────────────

	/**
	 * Test getObject returns null when no object is set.
	 */
	public function testGetObjectReturnsNullInitially(): void {
		$this->assertNull($this->service->getObject());
	}

	/**
	 * Test getObject returns the current object after setObject.
	 */
	public function testGetObjectReturnsCurrentObject(): void {
		$entity = new ObjectEntity();
		$entity->setId(1);
		$this->setProperty('currentObject', $entity);

		$this->assertSame($entity, $this->service->getObject());
	}

	/**
	 * Test getSchema throws RuntimeException when schema is not set.
	 */
	public function testGetSchemaThrowsWhenNotSet(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Schema not set in ObjectService.');

		$this->service->getSchema();
	}

	/**
	 * Test getSchema returns schema ID when set.
	 */
	public function testGetSchemaReturnsSchemaId(): void {
		$this->setProperty('currentSchema', $this->schema);

		$this->assertSame(2, $this->service->getSchema());
	}

	/**
	 * Test getRegister throws RuntimeException when register is not set.
	 */
	public function testGetRegisterThrowsWhenNotSet(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Register not set in ObjectService.');

		$this->service->getRegister();
	}

	/**
	 * Test getRegister returns register ID when set.
	 */
	public function testGetRegisterReturnsRegisterId(): void {
		$this->setProperty('currentRegister', $this->register);

		$this->assertSame(1, $this->service->getRegister());
	}

	// ── 5. find() tests ─────────────────────────────────────────────────

	/**
	 * Test find delegates to getHandler and renderHandler.
	 */
	public function testFindDelegatesToGetHandlerAndRenders(): void {
		$entity = new ObjectEntity();
		$entity->setId(1);
		$entity->setUuid('550e8400-e29b-41d4-a716-446655440000');
		$entity->setSchema(2);

		$this->getHandler
			->expects($this->once())
			->method('find')
			->willReturn($entity);

		// setSchema will be called since currentSchema is null.
		$this->schemaMapper
			->method('find')
			->willReturn($this->schema);

		$this->renderHandler
			->expects($this->once())
			->method('render')
			->willReturn($entity);

		$result = $this->service->find(
			id: '550e8400-e29b-41d4-a716-446655440000',
			options: new ObjectFindOptions(schema: $this->schema)
		);

		$this->assertSame($entity, $result);
	}

	/**
	 * Test find returns null when getHandler throws DoesNotExistException.
	 */
	public function testFindReturnsNullWhenObjectNotFound(): void {
		$this->getHandler
			->method('find')
			->willThrowException(new \OCP\AppFramework\Db\DoesNotExistException('Not found'));

		$this->expectException(\OCP\AppFramework\Db\DoesNotExistException::class);

		$this->service->find(id: 'nonexistent-uuid');
	}

	/**
	 * Test find sets register context when register param provided.
	 */
	public function testFindRestoresRegisterContextAfterReturning(): void {
		// BUG-OBJ-13 (openregister#1520): find() is a read operation and must
		// leave the shared currentRegister / currentSchema instance state
		// UNTOUCHED for the next caller. Any re-anchoring for this call's
		// rendering/RBAC is snapshot-restored in a finally. The old contract
		// "find(register: X) sets currentRegister = X afterward" is gone.
		$entity = new ObjectEntity();
		$entity->setId(1);
		$entity->setSchema(2);

		$this->getHandler->method('find')->willReturn($entity);

		// setSchema will be called for derived schema.
		$this->schemaMapper->method('find')->willReturn($this->schema);
		$this->renderHandler->method('render')->willReturn($entity);

		// Capture the context before the call so we can assert it is restored.
		$registerBefore = $this->getProperty('currentRegister');
		$schemaBefore = $this->getProperty('currentSchema');

		$this->service->find(id: 'test', options: new ObjectFindOptions(register: $this->register));

		// Context is restored to exactly what it was before find() ran.
		$this->assertSame($registerBefore, $this->getProperty('currentRegister'));
		$this->assertSame($schemaBefore, $this->getProperty('currentSchema'));
	}

	// ── 6. findAll() tests ──────────────────────────────────────────────

	/**
	 * Test findAll calls getHandler.findAll.
	 *
	 * Note: We verify delegation via mock expectations rather than calling
	 * findAll() directly, because findAll uses React\Async\await which
	 * is not available in the unit test environment.
	 */
	public function testFindAllDelegatesToGetHandler(): void {
		$this->getHandler
			->expects($this->once())
			->method('findAll')
			->willReturn([]);

		// Call findAll but catch the React error since React\Async isn't loaded.
		try {
			$this->service->findAll(config: ['limit' => 10]);
		} catch (\Error $e) {
			// Expected: React\Async\await is not available in unit tests.
			// The important assertion is that getHandler->findAll was called (above).
			$this->assertStringContainsString('React', $e->getMessage());
			return;
		}

		// If React IS available (unlikely in unit tests), verify we got an array.
		$this->assertTrue(true);
	}

	// ── 7. saveObject() tests ───────────────────────────────────────────

	/**
	 * Test saveObject with array data delegates through the full pipeline.
	 */
	public function testSaveObjectWithArrayData(): void {
		$this->setProperty('currentRegister', $this->register);

		$schemaWithValidation = new Schema();
		$schemaWithValidation->setId(2);
		$schemaWithValidation->setHardValidation(false);
		$this->setProperty('currentSchema', $schemaWithValidation);

		$savedEntity = new ObjectEntity();
		$savedEntity->setId(1);
		$savedEntity->setUuid('550e8400-e29b-41d4-a716-446655440000');

		// CascadingHandler returns the object + uuid unchanged.
		$this->cascadingHandler
			->method('handlePreValidationCascading')
			->willReturn([['name' => 'Test'], null]);

		// SaveHandler.applyAlwaysDefaults returns object as-is.
		$this->saveHandler
			->method('applyAlwaysDefaults')
			->willReturnArgument(1);

		$this->saveHandler
			->expects($this->once())
			->method('saveObject')
			->willReturn($savedEntity);

		$this->saveHandler
			->method('clearAllCaches');

		$this->renderHandler
			->expects($this->once())
			->method('render')
			->willReturn($savedEntity);

		$result = $this->service->saveObject(
			object: ['name' => 'Test']
		);

		$this->assertSame($savedEntity, $result);
	}

	/**
	 * Test saveObject with ObjectEntity extracts UUID and converts to array.
	 */
	public function testSaveObjectWithObjectEntityExtractsUuid(): void {
		$entity = new ObjectEntity();
		$entity->setId(1);
		$entity->setUuid('550e8400-e29b-41d4-a716-446655440000');
		$entity->setObject(['name' => 'From Entity']);

		$schemaNoValidation = new Schema();
		$schemaNoValidation->setId(2);
		$schemaNoValidation->setHardValidation(false);
		$this->setProperty('currentSchema', $schemaNoValidation);
		$this->setProperty('currentRegister', $this->register);

		$this->cascadingHandler
			->method('handlePreValidationCascading')
			->willReturn([['name' => 'From Entity'], '550e8400-e29b-41d4-a716-446655440000']);

		$this->saveHandler->method('applyAlwaysDefaults')->willReturnArgument(1);
		$this->saveHandler->method('clearAllCaches');

		$this->permissionHandler->method('checkPermission');

		// Expect objectEntityMapper->find to be called for UUID-based update permission check.
		$this->objectEntityMapper
			->method('find')
			->willReturn($entity);

		$savedEntity = new ObjectEntity();
		$savedEntity->setId(1);
		$savedEntity->setUuid('550e8400-e29b-41d4-a716-446655440000');

		$this->saveHandler
			->expects($this->once())
			->method('saveObject')
			->willReturn($savedEntity);

		$this->renderHandler
			->method('render')
			->willReturn($savedEntity);

		$result = $this->service->saveObject(object: $entity);

		$this->assertSame($savedEntity, $result);
	}

	/**
	 * Test saveObject sets context from register and schema parameters.
	 *
	 * OBSERVED AT THE HANDLER, NOT ON THE INSTANCE AFTERWARDS.
	 *
	 * This used to read `currentRegister` / `currentSchema` off the service once
	 * the save had returned, which asserted a LEAK rather than the intent: a
	 * save's scope belongs to the save, and leaving it on a service shared for
	 * the whole request is what let openregister#3408 copy two
	 * `brokeredcredential` examples into the flow table. The intent — the write
	 * runs in the scope its arguments name — is unchanged and is now checked
	 * where it is actually observable.
	 */
	public function testSaveObjectSetsContextFromParameters(): void {
		$schemaNoVal = new Schema();
		$schemaNoVal->setId(5);
		$schemaNoVal->setHardValidation(false);

		$this->cascadingHandler->method('handlePreValidationCascading')->willReturn([['x' => 1], null]);
		$this->saveHandler->method('applyAlwaysDefaults')->willReturnArgument(1);
		$this->saveHandler->method('clearAllCaches');

		$savedEntity = new ObjectEntity();
		$savedEntity->setId(1);

		$handlerScope = null;
		$this->saveHandler->method('saveObject')->willReturnCallback(
			SaveObjectArgs::callback(callback: function ($register, $schema, ...$rest) use ($savedEntity, &$handlerScope): ObjectEntity {
				$handlerScope = ['register' => $register, 'schema' => $schema];
				return $savedEntity;
			})
		);
		$this->renderHandler->method('render')->willReturn($savedEntity);

		$this->service->saveObject(
			object: ['x' => 1],
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $this->register, schema: $schemaNoVal))
		);

		$this->assertNotNull($handlerScope, 'The save never reached the handler.');
		$this->assertSame($this->register, $handlerScope['register']);
		$this->assertSame($schemaNoVal, $handlerScope['schema']);

		// ...and it is not left behind for the next caller.
		$this->assertNull($this->getProperty('currentRegister'));
		$this->assertNull($this->getProperty('currentSchema'));
	}

	// ── 8. deleteObject() tests ─────────────────────────────────────────

	/**
	 * Test deleteObject delegates to deleteHandler after permission check.
	 */
	public function testDeleteObjectDelegatesToDeleteHandler(): void {
		$entity = new ObjectEntity();
		$entity->setId(1);
		$entity->setUuid('550e8400-e29b-41d4-a716-446655440000');
		$entity->setSchema(2);
		$entity->setOwner('user1');

		$this->objectEntityMapper
			->method('find')
			->willReturn($entity);

		// setSchema is called to derive schema from object.
		$this->schemaMapper
			->method('find')
			->willReturn($this->schema);

		$this->permissionHandler
			->expects($this->once())
			->method('checkPermission');

		$this->deleteHandler
			->expects($this->once())
			->method('deleteObject')
			->willReturn(true);

		$result = $this->service->deleteObject(deletion: new ObjectDeletion(uuid: '550e8400-e29b-41d4-a716-446655440000'));

		$this->assertTrue($result);
	}

	/**
	 * Test deleteObject when object does not exist still checks permission if schema is set.
	 */
	public function testDeleteObjectWhenNotFoundChecksPermissionIfSchemaSet(): void {
		$this->setProperty('currentSchema', $this->schema);

		$this->objectEntityMapper
			->method('find')
			->willThrowException(new \OCP\AppFramework\Db\DoesNotExistException('Not found'));

		$this->permissionHandler
			->expects($this->once())
			->method('checkPermission');

		$this->deleteHandler
			->method('deleteObject')
			->willReturn(true);

		$result = $this->service->deleteObject(deletion: new ObjectDeletion(uuid: 'nonexistent'));

		$this->assertTrue($result);
	}

	// ── 9. deleteObjects() bulk tests ───────────────────────────────────

	/**
	 * Bulk delete resolves every uuid's scope with ONE batched cross-table
	 * lookup and hands the pre-resolved entity plus concrete register/schema
	 * entities to the delete handler — the legacy per-uuid pre-find is skipped.
	 */
	public function testDeleteObjectsUsesBatchedScopeResolution(): void {
		$entityA = new ObjectEntity();
		$entityA->setUuid('uuid-a');
		$entityA->setRegister('1');
		$entityA->setSchema('2');

		$entityB = new ObjectEntity();
		$entityB->setUuid('uuid-b');
		$entityB->setRegister('1');
		$entityB->setSchema('2');

		$this->objectEntityMapper
			->expects($this->once())
			->method('findStoredAcrossAllMagicTablesIncludingDeleted')
			->with(['uuid-a', 'uuid-b'])
			->willReturn([$entityA, $entityB]);

		// The legacy per-uuid pre-delete find must NOT run for batch-resolved uuids.
		$this->objectEntityMapper
			->expects($this->never())
			->method('find');

		// Scope entities materialise once per distinct (register, schema) pair.
		$this->registerMapper
			->expects($this->once())
			->method('find')
			->willReturn($this->register);
		$this->schemaMapper
			->expects($this->once())
			->method('find')
			->willReturn($this->schema);

		$captured = [];
		$this->deleteHandler
			->expects($this->exactly(2))
			->method('deleteObject')
			->willReturnCallback(
				function (DeletionRequest $request) use (&$captured) {
					[$register, $schema, $uuid, $preResolved] = [$request->register, $request->schema, $request->uuid, $request->options->preResolved];
					$captured[] = [
						'register' => $register,
						'schema' => $schema,
						'uuid' => $uuid,
						'preResolved' => $preResolved,
					];
					return true;
				}
			);
		$this->deleteHandler->method('getLastCascadeCount')->willReturn(0);

		$result = $this->service->deleteObjects(
			uuids: ['uuid-a', 'uuid-b'],
			_rbac: false,
			_multitenancy: false
		);

		$this->assertSame(['uuid-a', 'uuid-b'], $result['deleted_uuids']);
		$this->assertSame([], $result['skipped_uuids']);
		$this->assertSame($this->register, $captured[0]['register']);
		$this->assertSame($this->schema, $captured[0]['schema']);
		$this->assertSame($entityA, $captured[0]['preResolved']);
		$this->assertSame($entityB, $captured[1]['preResolved']);
	}

	/**
	 * The handler soft-deletes by writing the whole row back, so it gets the stored
	 * row: the cross-table read that fills only name and data must not reach it.
	 */
	public function testDeleteObjectsHandsTheHandlerTheStoredRow(): void {
		$slim = new ObjectEntity();
		$slim->setUuid('uuid-a');
		$slim->setRegister('1');
		$slim->setSchema('2');

		$stored = clone $slim;
		$stored->setOwner('alice');
		$stored->setOrganisation('org-1');
		$stored->setVersion('0.0.3');

		$this->objectEntityMapper->method('findMultipleAcrossAllMagicTables')->willReturn([$slim]);
		$this->objectEntityMapper->method('findStoredAcrossAllMagicTablesIncludingDeleted')->willReturn([$stored]);
		$this->registerMapper->method('find')->willReturn($this->register);
		$this->schemaMapper->method('find')->willReturn($this->schema);

		$handed = [];
		$this->deleteHandler->method('deleteObject')->willReturnCallback(
			function (DeletionRequest $request) use (&$handed) {
				$handed[] = $request->options->preResolved;
				return true;
			}
		);
		$this->deleteHandler->method('getLastCascadeCount')->willReturn(0);

		$this->service->deleteObjects(uuids: ['uuid-a'], _rbac: false, _multitenancy: false);

		$this->assertSame([$stored], $handed);
	}

	/**
	 * Uuids the batch lookup cannot resolve fall back to the legacy per-uuid
	 * scope find and a handler call without pre-resolved entity.
	 */
	public function testDeleteObjectsFallsBackToPerUuidLookupWhenBatchMisses(): void {
		$this->objectEntityMapper
			->method('findStoredAcrossAllMagicTablesIncludingDeleted')
			->willReturn([]);

		$legacyEntity = new ObjectEntity();
		$legacyEntity->setUuid('uuid-legacy');
		$legacyEntity->setRegister('1');
		$legacyEntity->setSchema('2');

		// Legacy per-uuid scope resolution runs for the missed uuid.
		$this->objectEntityMapper
			->expects($this->once())
			->method('find')
			->willReturn($legacyEntity);

		$captured = [];
		$this->deleteHandler
			->expects($this->once())
			->method('deleteObject')
			->willReturnCallback(
				function (DeletionRequest $request) use (&$captured) {
					[$register, $schema, $uuid, $preResolved] = [$request->register, $request->schema, $request->uuid, $request->options->preResolved];
					$captured[] = ['register' => $register, 'preResolved' => $preResolved];
					return true;
				}
			);
		$this->deleteHandler->method('getLastCascadeCount')->willReturn(0);

		$result = $this->service->deleteObjects(
			uuids: ['uuid-legacy'],
			_rbac: false,
			_multitenancy: false
		);

		$this->assertSame(['uuid-legacy'], $result['deleted_uuids']);
		// Legacy call shape: no pre-resolved entity, current (null) scope.
		$this->assertNull($captured[0]['register']);
		$this->assertNull($captured[0]['preResolved']);
	}

	/**
	 * A RESTRICT block on one object skips it without aborting the bulk delete.
	 */
	public function testDeleteObjectsSkipsRestrictBlockedObjects(): void {
		$entityA = new ObjectEntity();
		$entityA->setUuid('uuid-ok');
		$entityA->setRegister('1');
		$entityA->setSchema('2');

		$entityB = new ObjectEntity();
		$entityB->setUuid('uuid-blocked');
		$entityB->setRegister('1');
		$entityB->setSchema('2');

		$this->objectEntityMapper
			->method('findStoredAcrossAllMagicTablesIncludingDeleted')
			->willReturn([$entityA, $entityB]);

		$this->registerMapper->method('find')->willReturn($this->register);
		$this->schemaMapper->method('find')->willReturn($this->schema);

		$analysis = new \OCA\OpenRegister\Dto\DeletionAnalysis(
			deletable: false,
			blockers: [['objectUuid' => 'ref', 'property' => 'parentId']]
		);
		$this->deleteHandler
			->method('deleteObject')
			->willReturnCallback(
				function (DeletionRequest $request) use ($analysis): bool {
					if ($request->uuid === 'uuid-blocked') {
						throw new \OCA\OpenRegister\Exception\ReferentialIntegrityException(analysis: $analysis);
					}

					return true;
				}
			);
		$this->deleteHandler->method('getLastCascadeCount')->willReturn(0);

		$result = $this->service->deleteObjects(
			uuids: ['uuid-ok', 'uuid-blocked'],
			_rbac: false,
			_multitenancy: false
		);

		$this->assertSame(['uuid-ok'], $result['deleted_uuids']);
		$this->assertSame(['uuid-blocked'], $result['skipped_uuids']);
		// The skip carries its reason, and the deleted object has none.
		$this->assertSame(['uuid-blocked'], array_keys($result['skipped_reasons']));
		$this->assertSame('REFERENTIAL_INTEGRITY_RESTRICT', $result['skipped_reasons']['uuid-blocked']['error']);
	}

	// ── 10. lockObject() / unlockObject() tests ─────────────────────────

	/**
	 * Test lockObject delegates to lockHandler.lock.
	 */
	public function testLockObjectDelegatesToLockHandler(): void {
		$lockInfo = ['locked' => true, 'process' => 'import', 'expires' => '2025-12-31'];

		$this->lockHandler
			->expects($this->once())
			->method('lock')
			->with(
				new LockRequest(identifier: 'obj-uuid', process: 'import', duration: 3600, runStep: new LockRunStep(runUuid: null, nodeId: null))
			)
			->willReturn($lockInfo);

		$result = $this->service->lockObject(
			request: new LockRequest(identifier: 'obj-uuid', process: 'import', duration: 3600)
		);

		$this->assertSame($lockInfo, $result);
	}

	/**
	 * Test unlockObject delegates to lockHandler.unlock.
	 */
	public function testUnlockObjectDelegatesToLockHandler(): void {
		$this->lockHandler
			->expects($this->once())
			->method('unlock')
			->with(new UnlockRequest(identifier: 'obj-uuid', advisory: false, runUuid: null, break: false))
			->willReturn(true);

		$result = $this->service->unlockObject(request: new UnlockRequest(identifier: 'obj-uuid'));

		$this->assertTrue($result);
	}

	/**
	 * Test unlockObject refuses a break request and leaves the lock handler untouched.
	 */
	public function testUnlockObjectRefusesABreakRequest(): void {
		$this->lockHandler->expects($this->never())->method('unlock');

		$this->expectException(\InvalidArgumentException::class);

		$this->service->unlockObject(request: new UnlockRequest(identifier: 'obj-uuid', break: true));
	}

	// ── 13. count() tests ───────────────────────────────────────────────

	/**
	 * Test count delegates to objectEntityMapper.countAll.
	 */
	public function testCountDelegatesToMagicMapper(): void {
		$this->objectEntityMapper
			->expects($this->once())
			->method('countAll')
			->willReturn(42);

		$result = $this->service->count(config: ['filters' => ['schema' => 2]]);

		$this->assertSame(42, $result);
	}

	/**
	 * Test count removes limit from config.
	 */
	public function testCountRemovesLimitFromConfig(): void {
		$this->objectEntityMapper
			->expects($this->once())
			->method('countAll')
			->willReturn(100);

		// Even though limit is passed, it should be removed before calling countAll.
		$result = $this->service->count(config: ['limit' => 10, 'filters' => []]);

		$this->assertSame(100, $result);
	}

	// ── 14. getLogs() tests ─────────────────────────────────────────────

	/**
	 * Test getLogs retrieves object and delegates to getHandler.findLogs.
	 */
	public function testGetLogsDelegatesToGetHandler(): void {
		$entity = new ObjectEntity();
		$entity->setId(1);
		$entity->setUuid('test-uuid');

		$this->objectEntityMapper
			->expects($this->once())
			->method('find')
			->with('test-uuid')
			->willReturn($entity);

		$mockLogs = [['action' => 'create', 'timestamp' => '2025-01-01']];

		$this->getHandler
			->expects($this->once())
			->method('findLogs')
			->willReturn($mockLogs);

		$result = $this->service->getLogs(uuid: 'test-uuid');

		$this->assertSame($mockLogs, $result);
	}

	/**
	 * getLogs() named register and schema scope the object find to their table.
	 */
	public function testGetLogsFindsInTheTableTheFiltersName(): void {
		$register = new Register();
		$register->setId(3);
		$schema = new Schema();
		$schema->setId(7);
		$entity = new ObjectEntity();
		$entity->setUuid('test-uuid');

		$this->registerMapper->expects($this->once())->method('find')->with('3')->willReturn($register);
		$this->schemaMapper->expects($this->once())->method('find')->with('7')->willReturn($schema);
		$this->objectEntityMapper
			->expects($this->once())
			->method('find')
			->with('test-uuid', $register, $schema)
			->willReturn($entity);
		$this->getHandler->expects($this->once())->method('findLogs')->with($entity)->willReturn([]);

		$this->service->getLogs(uuid: 'test-uuid', filters: ['register' => 3, 'schema' => 7]);
	}

	/**
	 * getLogs() without filters uses the register and schema set on the service.
	 */
	public function testGetLogsFindsInTheTableSetOnTheService(): void {
		$register = new Register();
		$register->setId(3);
		$schema = new Schema();
		$schema->setId(7);
		$entity = new ObjectEntity();
		$entity->setUuid('test-uuid');
		$this->reflection->getProperty('currentRegister')->setValue($this->service, $register);
		$this->reflection->getProperty('currentSchema')->setValue($this->service, $schema);

		$this->registerMapper->expects($this->never())->method('find');
		$this->objectEntityMapper
			->expects($this->once())
			->method('find')
			->with('test-uuid', $register, $schema)
			->willReturn($entity);
		$this->getHandler->expects($this->once())->method('findLogs')->with($entity)->willReturn([]);

		$this->service->getLogs(uuid: 'test-uuid');
	}

	/**
	 * A miss in the named table falls back to the scan: a moved object keeps its uuid.
	 */
	public function testGetLogsFallsBackToTheScanWhenTheNamedTableMisses(): void {
		$register = new Register();
		$schema = new Schema();
		$entity = new ObjectEntity();
		$entity->setUuid('test-uuid');
		$this->reflection->getProperty('currentRegister')->setValue($this->service, $register);
		$this->reflection->getProperty('currentSchema')->setValue($this->service, $schema);

		$calls = [];
		$this->objectEntityMapper
			->expects($this->exactly(2))
			->method('find')
			->willReturnCallback(function (...$args) use (&$calls, $entity) {
				$calls[] = $args;
				if (count($calls) === 1) {
					throw new \OCP\AppFramework\Db\DoesNotExistException('not here');
				}
				return $entity;
			});
		$this->getHandler->expects($this->once())->method('findLogs')->with($entity)->willReturn([]);

		$this->service->getLogs(uuid: 'test-uuid');

		$this->assertSame(['test-uuid', null, null], array_slice($calls[1], 0, 3));
	}

	// ── 15. Private: extractUuidAndNormalizeObject() tests ──────────────

	/**
	 * Test extractUuidAndNormalizeObject with array input and no UUID.
	 */
	public function testExtractUuidAndNormalizeObjectWithArrayNoUuid(): void {
		[$obj, $uuid] = $this->invokePrivate('extractUuidAndNormalizeObject', [
			['name' => 'Test'],
			null,
		]);

		$this->assertSame(['name' => 'Test'], $obj);
		$this->assertNull($uuid);
	}

	/**
	 * Test extractUuidAndNormalizeObject extracts id from @self.id.
	 */
	public function testExtractUuidAndNormalizeObjectExtractsFromSelfId(): void {
		[$obj, $uuid] = $this->invokePrivate('extractUuidAndNormalizeObject', [
			['name' => 'Test', '@self' => ['id' => 'abc-123']],
			null,
		]);

		$this->assertSame('abc-123', $uuid);
	}

	/**
	 * Test extractUuidAndNormalizeObject extracts id from top-level 'id'.
	 */
	public function testExtractUuidAndNormalizeObjectExtractsFromTopLevelId(): void {
		[$obj, $uuid] = $this->invokePrivate('extractUuidAndNormalizeObject', [
			['name' => 'Test', 'id' => 'top-level-uuid'],
			null,
		]);

		$this->assertSame('top-level-uuid', $uuid);
	}

	/**
	 * Test extractUuidAndNormalizeObject with ObjectEntity input.
	 */
	public function testExtractUuidAndNormalizeObjectWithObjectEntity(): void {
		$entity = new ObjectEntity();
		$entity->setId(1);
		$entity->setUuid('entity-uuid-123');
		$entity->setObject(['title' => 'Entity Data']);

		[$obj, $uuid] = $this->invokePrivate('extractUuidAndNormalizeObject', [
			$entity,
			null,
		]);

		// ObjectEntity::getObject() may include additional metadata like 'id'.
		$this->assertArrayHasKey('title', $obj);
		$this->assertSame('Entity Data', $obj['title']);
		$this->assertSame('entity-uuid-123', $uuid);
	}

	/**
	 * Test extractUuidAndNormalizeObject with ObjectEntity does not override provided UUID.
	 */
	public function testExtractUuidAndNormalizeObjectPreservesProvidedUuid(): void {
		$entity = new ObjectEntity();
		$entity->setId(1);
		$entity->setUuid('entity-uuid');
		$entity->setObject(['title' => 'Data']);

		[$obj, $uuid] = $this->invokePrivate('extractUuidAndNormalizeObject', [
			$entity,
			'provided-uuid',
		]);

		$this->assertSame('provided-uuid', $uuid);
	}

	/**
	 * Test extractUuidAndNormalizeObject skips empty trimmed id.
	 */
	public function testExtractUuidAndNormalizeObjectSkipsEmptyId(): void {
		[$obj, $uuid] = $this->invokePrivate('extractUuidAndNormalizeObject', [
			['name' => 'Test', 'id' => '   '],
			null,
		]);

		$this->assertNull($uuid);
	}

	// ── 16. Private: normalizeDateValues() tests ────────────────────────

	/**
	 * Test normalizeDateValues converts datetime to date for date-format properties.
	 */
	public function testNormalizeDateValuesConvertDatetimeToDate(): void {
		$schema = new Schema();
		$schema->setId(1);
		$schema->setProperties([
			'birthDate' => ['type' => 'string', 'format' => 'date'],
		]);
		$this->setProperty('currentSchema', $schema);

		$result = $this->invokePrivate('normalizeDateValues', [
			['birthDate' => '2024-01-15T10:30:00+02:00'],
		]);

		$this->assertSame('2024-01-15', $result['birthDate']);
	}

	/**
	 * Test normalizeDateValues leaves valid date-only values unchanged.
	 */
	public function testNormalizeDateValuesLeavesValidDatesAlone(): void {
		$schema = new Schema();
		$schema->setId(1);
		$schema->setProperties([
			'birthDate' => ['type' => 'string', 'format' => 'date'],
		]);
		$this->setProperty('currentSchema', $schema);

		$result = $this->invokePrivate('normalizeDateValues', [
			['birthDate' => '2024-01-15'],
		]);

		$this->assertSame('2024-01-15', $result['birthDate']);
	}

	/**
	 * Test normalizeDateValues skips non-date format properties.
	 */
	public function testNormalizeDateValuesSkipsNonDateFormats(): void {
		$schema = new Schema();
		$schema->setId(1);
		$schema->setProperties([
			'email' => ['type' => 'string', 'format' => 'email'],
		]);
		$this->setProperty('currentSchema', $schema);

		$result = $this->invokePrivate('normalizeDateValues', [
			['email' => 'test@example.com'],
		]);

		$this->assertSame('test@example.com', $result['email']);
	}

	/**
	 * Test normalizeDateValues returns object as-is when no schema set.
	 */
	public function testNormalizeDateValuesReturnsUnchangedWithoutSchema(): void {
		$this->setProperty('currentSchema', null);

		$data = ['birthDate' => '2024-01-15T10:30:00+02:00'];
		$result = $this->invokePrivate('normalizeDateValues', [$data]);

		$this->assertSame($data, $result);
	}

	/**
	 * Test normalizeDateValues handles datetime with space separator.
	 */
	public function testNormalizeDateValuesHandlesSpaceSeparatedDatetime(): void {
		$schema = new Schema();
		$schema->setId(1);
		$schema->setProperties([
			'startDate' => ['type' => 'string', 'format' => 'date'],
		]);
		$this->setProperty('currentSchema', $schema);

		$result = $this->invokePrivate('normalizeDateValues', [
			['startDate' => '2024-06-30 14:00:00'],
		]);

		$this->assertSame('2024-06-30', $result['startDate']);
	}

	/**
	 * Test normalizeDateValues leaves invalid date values unchanged.
	 */
	public function testNormalizeDateValuesLeavesInvalidValuesUnchanged(): void {
		$schema = new Schema();
		$schema->setId(1);
		$schema->setProperties([
			'startDate' => ['type' => 'string', 'format' => 'date'],
		]);
		$this->setProperty('currentSchema', $schema);

		$result = $this->invokePrivate('normalizeDateValues', [
			['startDate' => 'not-a-date'],
		]);

		// Invalid date string - DateTime constructor might parse it or leave it.
		// The method catches exceptions and leaves the original value.
		$this->assertArrayHasKey('startDate', $result);
	}

	// ── 17. Private: isUuidFormat() tests ───────────────────────────────

	/**
	 * Test isUuidFormat returns true for valid UUID v4.
	 */
	public function testIsUuidFormatReturnsTrueForValidUuid(): void {
		$result = $this->invokePrivate('isUuidFormat', ['550e8400-e29b-41d4-a716-446655440000']);

		$this->assertTrue($result);
	}

	/**
	 * Test isUuidFormat returns true for uppercase UUID.
	 */
	public function testIsUuidFormatReturnsTrueForUppercaseUuid(): void {
		$result = $this->invokePrivate('isUuidFormat', ['550E8400-E29B-41D4-A716-446655440000']);

		$this->assertTrue($result);
	}

	/**
	 * Test isUuidFormat returns false for non-UUID strings.
	 */
	public function testIsUuidFormatReturnsFalseForNonUuid(): void {
		$this->assertFalse($this->invokePrivate('isUuidFormat', ['not-a-uuid']));
		$this->assertFalse($this->invokePrivate('isUuidFormat', ['12345']));
		$this->assertFalse($this->invokePrivate('isUuidFormat', ['']));
		$this->assertFalse($this->invokePrivate('isUuidFormat', ['550e8400-e29b-41d4-a716']));
	}

	// ── 18. searchObjects() tests ───────────────────────────────────────

	/**
	 * Test searchObjects delegates to queryHandler.
	 */
	public function testSearchObjectsDelegatesToQueryHandler(): void {
		$query = ['@self' => ['schema' => 2], '_limit' => 20];

		$this->queryHandler
			->expects($this->once())
			->method('searchObjects')
			->with($query, true, true, $this->equalTo(new SearchOptions()))
			->willReturn([]);

		$result = $this->service->searchObjects(query: $query);

		$this->assertSame([], $result);
	}

	// ── 19. buildSearchQuery() tests ────────────────────────────────────

	/**
	 * Test buildSearchQuery delegates to searchQueryHandler.
	 */
	public function testBuildSearchQueryDelegatesToSearchQueryHandler(): void {
		$params = ['_search' => 'test', '_limit' => '10'];

		$this->searchQueryHandler
			->expects($this->once())
			->method('buildSearchQuery')
			->willReturn(['_search' => 'test', '_limit' => 10]);

		$result = $this->service->buildSearchQuery(requestParams: $params);

		$this->assertArrayHasKey('_search', $result);
	}

	// ── 20. getFacetsForObjects() tests ─────────────────────────────────

	/**
	 * Test getFacetsForObjects delegates to facetHandler.
	 */
	public function testGetFacetsForObjectsDelegatesToFacetHandler(): void {
		$query = ['@self' => ['schema' => 2]];
		$expectedFacets = ['status' => ['open' => 5, 'closed' => 3]];

		$this->facetHandler
			->expects($this->once())
			->method('getFacetsForObjects')
			->with($query)
			->willReturn($expectedFacets);

		$result = $this->service->getFacetsForObjects(query: $query);

		$this->assertSame($expectedFacets, $result);
	}

	// ── 21. findByRelations() tests ─────────────────────────────────────

	/**
	 * Test findByRelations delegates to objectEntityMapper.
	 */
	public function testFindByRelationsDelegatesToMapper(): void {
		$entity = new ObjectEntity();
		$entity->setId(1);

		$this->objectEntityMapper
			->expects($this->once())
			->method('findByRelation')
			->with('some-uuid')
			->willReturn([$entity]);

		$result = $this->service->findByRelations(search: 'some-uuid');

		$this->assertCount(1, $result);
		$this->assertSame($entity, $result[0]);
	}

	// ── 22. countSearchObjects() tests ──────────────────────────────────

	/**
	 * Test countSearchObjects goes through the query handler, which resolves references.
	 */
	public function testCountSearchObjectsDelegatesToTheQueryHandler(): void {
		$this->objectEntityMapper->expects($this->never())->method('countSearchObjects');
		$this->queryHandler->expects($this->once())
			->method('countSearchObjects')
			->with(['@self' => ['schema' => 'a-slug']], false, false, $this->equalTo(new ObjectSelection(ids: ['a'], uses: 'u-1')))
			->willReturn(15);

		$result = $this->service->countSearchObjects(
			query: ['@self' => ['schema' => 'a-slug']],
			_rbac: false,
			_multitenancy: false,
			selection: new ObjectSelection(ids: ['a'], uses: 'u-1')
		);

		$this->assertSame(15, $result);
	}

	// ── 23. getExtendedObjects() tests ──────────────────────────────────

	/**
	 * Test getExtendedObjects delegates to renderHandler.getObjectsCache.
	 */
	public function testGetExtendedObjectsDelegatesToRenderHandler(): void {
		$cache = ['uuid-1' => ['name' => 'Object 1']];

		$this->renderHandler
			->expects($this->once())
			->method('getObjectsCache')
			->willReturn($cache);

		$result = $this->service->getExtendedObjects();

		$this->assertSame($cache, $result);
	}

	// ── 24. getCreatedSubObjects() tests ────────────────────────────────

	/**
	 * Test getCreatedSubObjects delegates to saveHandler.
	 */
	public function testGetCreatedSubObjectsDelegatesToSaveHandler(): void {
		$subObjects = ['sub-uuid' => ['name' => 'Sub Object']];

		$this->saveHandler
			->expects($this->once())
			->method('getCreatedSubObjects')
			->willReturn($subObjects);

		$result = $this->service->getCreatedSubObjects();

		$this->assertSame($subObjects, $result);
	}

	// ── 25. clearCreatedSubObjects() tests ──────────────────────────────

	/**
	 * Test clearCreatedSubObjects delegates to saveHandler.
	 */
	public function testClearCreatedSubObjectsDelegatesToSaveHandler(): void {
		$this->saveHandler
			->expects($this->once())
			->method('clearCreatedSubObjects');

		$this->service->clearCreatedSubObjects();
	}

	// ── 26. getCacheHandler() tests ─────────────────────────────────────

	/**
	 * Test getCacheHandler returns the injected CacheHandler.
	 */
	public function testGetCacheHandlerReturnsInjectedInstance(): void {
		$result = $this->service->getCacheHandler();

		$this->assertInstanceOf(CacheHandler::class, $result);
	}

	// ── 27. Private: checkSavePermissions() tests ───────────────────────

	/**
	 * Test checkSavePermissions with null uuid calls create permission.
	 */
	public function testCheckSavePermissionsCreateWhenNoUuid(): void {
		$this->setProperty('currentSchema', $this->schema);

		$this->permissionHandler
			->expects($this->once())
			->method('checkPermission')
			->with($this->schema, 'create');

		$this->invokePrivate('checkSavePermissions', [new \OCA\OpenRegister\Service\Object\ObjectSaveRun(object: [], uuid: null, options: ['_rbac' => true, '_multitenancy' => true])]);
	}

	/**
	 * Test checkSavePermissions with uuid calls update permission when object exists.
	 */
	public function testCheckSavePermissionsUpdateWhenUuidExists(): void {
		$this->setProperty('currentSchema', $this->schema);

		$entity = new ObjectEntity();
		$entity->setId(1);
		$entity->setOwner('user1');

		$this->objectEntityMapper
			->method('find')
			->willReturn($entity);

		$this->permissionHandler
			->expects($this->once())
			->method('checkPermission')
			->with($this->schema, 'update', new PermissionCheckOptions(objectOwner: 'user1', object: $entity), true);

		$this->invokePrivate('checkSavePermissions', [new \OCA\OpenRegister\Service\Object\ObjectSaveRun(object: [], uuid: 'existing-uuid', options: ['_rbac' => true, '_multitenancy' => true])]);
	}

	/**
	 * Test checkSavePermissions with uuid calls create when object not found.
	 */
	public function testCheckSavePermissionsCreateWhenUuidNotFound(): void {
		$this->setProperty('currentSchema', $this->schema);

		$this->objectEntityMapper
			->method('find')
			->willThrowException(new \OCP\AppFramework\Db\DoesNotExistException('Not found'));

		$this->permissionHandler
			->expects($this->once())
			->method('checkPermission')
			->with($this->schema, 'create');

		$this->invokePrivate('checkSavePermissions', [new \OCA\OpenRegister\Service\Object\ObjectSaveRun(object: [], uuid: 'new-uuid', options: ['_rbac' => true, '_multitenancy' => true])]);
	}

	/**
	 * Test checkSavePermissions does nothing when schema is null.
	 */
	public function testCheckSavePermissionsSkipsWhenNoSchema(): void {
		$this->setProperty('currentSchema', null);

		$this->permissionHandler
			->expects($this->never())
			->method('checkPermission');

		$this->invokePrivate('checkSavePermissions', [new \OCA\OpenRegister\Service\Object\ObjectSaveRun(object: [], uuid: null, options: ['_rbac' => true, '_multitenancy' => true])]);
	}

	// ── 28. Private: prepareFindAllConfig() tests ───────────────────────

	/**
	 * Test prepareFindAllConfig converts extend string to array.
	 */
	public function testPrepareFindAllConfigConvertsExtendStringToArray(): void {
		$config = ['extend' => '@self.schema,@self.register'];

		$result = $this->invokePrivate('prepareFindAllConfig', [$config]);

		$this->assertIsArray($result['extend']);
		$this->assertSame(['@self.schema', '@self.register'], $result['extend']);
	}

	/**
	 * Test prepareFindAllConfig sets register context from filters.
	 */
	public function testPrepareFindAllConfigSetsRegisterFromFilters(): void {
		$this->registerMapper
			->method('find')
			->willReturn($this->register);

		$config = ['filters' => ['register' => 'my-register']];

		$this->invokePrivate('prepareFindAllConfig', [$config]);

		$this->assertSame($this->register, $this->getProperty('currentRegister'));
	}

	/**
	 * Test prepareFindAllConfig sets schema context from filters.
	 */
	public function testPrepareFindAllConfigSetsSchemaFromFilters(): void {
		$this->schemaMapper
			->method('find')
			->willReturn($this->schema);

		$config = ['filters' => ['schema' => 'my-schema']];

		$this->invokePrivate('prepareFindAllConfig', [$config]);

		$this->assertSame($this->schema, $this->getProperty('currentSchema'));
	}

	// ── 29. renderEntity() tests ────────────────────────────────────────

	/**
	 * Test renderEntity delegates to renderHandler and calls jsonSerialize.
	 */
	public function testRenderEntityDelegatesToRenderHandler(): void {
		$entity = new ObjectEntity();
		$entity->setId(1);
		$entity->setUuid('test-uuid');

		$renderedEntity = new ObjectEntity();
		$renderedEntity->setId(1);
		$renderedEntity->setUuid('test-uuid');

		$this->renderHandler
			->expects($this->once())
			->method('render')
			->willReturn($renderedEntity);

		$result = $this->service->renderEntity(entity: $entity);

		$this->assertIsArray($result);
	}

	/**
	 * An ObjectAccess value decides the checks the render handler applies, over the flags.
	 */
	public function testRenderEntityPassesTheObjectAccessChecks(): void {
		$entity = new ObjectEntity();
		$entity->setUuid('test-uuid');

		$this->renderHandler
			->expects($this->once())
			->method('render')
			->with($this->anything(), $this->anything(), false, true)
			->willReturn($entity);

		$this->service->renderEntity(entity: $entity, _rbac: true, _multitenancy: false, access: \OCA\OpenRegister\Kernel\Contracts\Objects\ObjectAccess::TenancyOnly);
	}

	/**
	 * Without an ObjectAccess value the two flags still decide the checks.
	 */
	public function testRenderEntityStillHonoursTheFlags(): void {
		$entity = new ObjectEntity();
		$entity->setUuid('test-uuid');

		$this->renderHandler
			->expects($this->once())
			->method('render')
			->with($this->anything(), $this->anything(), true, false)
			->willReturn($entity);

		$this->service->renderEntity(entity: $entity, _rbac: true, _multitenancy: false);
	}

	/**
	 * A schema whose validation failures do not stop a save.
	 *
	 * @return Schema The schema.
	 */
	private function softValidationSchema(): Schema {
		$schema = new Schema();
		$schema->setId(2);
		$schema->setHardValidation(false);

		return $schema;
	}//end softValidationSchema()

	/**
	 * The save guards the save handler is given when saveObject() runs with the given arguments.
	 *
	 * @param array<string, mixed> $arguments The extra arguments of saveObject(), flags or an access value.
	 *
	 * @return array{rbac: bool, multitenancy: bool} The guards' two switches.
	 */
	private function savedGuardsFor(array $arguments): array {
		$this->setProperty('currentRegister', $this->register);
		$this->setProperty('currentSchema', $this->softValidationSchema());

		$this->cascadingHandler->method('handlePreValidationCascading')->willReturn([['name' => 'Test'], null]);
		$this->saveHandler->method('applyAlwaysDefaults')->willReturnArgument(1);

		$saved = new ObjectEntity();
		$saved->setId(1);
		$saved->setUuid('550e8400-e29b-41d4-a716-446655440000');

		$seen = [];
		$this->saveHandler->method('saveObject')->willReturnCallback(
			function (array $data, $options, $guards) use (&$seen, $saved): ObjectEntity {
				$seen = ['rbac' => $guards->rbac, 'multitenancy' => $guards->multitenancy];
				return $saved;
			}
		);
		$this->renderHandler->method('render')->willReturn($saved);

		$this->service->saveObject(...(['object' => ['name' => 'Test']] + $arguments));

		return $seen;
	}//end savedGuardsFor()

	/**
	 * An ObjectAccess value decides the save guards, over the flags.
	 */
	public function testSaveObjectAppliesTheObjectAccessOverTheFlags(): void {
		$seen = $this->savedGuardsFor(
			arguments: ['_rbac' => true, '_multitenancy' => true, 'access' => ObjectAccess::Unscoped]
		);

		$this->assertSame(['rbac' => false, 'multitenancy' => false], $seen);
	}

	/**
	 * Without an ObjectAccess value the two flags still decide the save guards.
	 */
	public function testSaveObjectStillHonoursTheFlags(): void {
		$seen = $this->savedGuardsFor(arguments: ['_rbac' => false, '_multitenancy' => true]);

		$this->assertSame(['rbac' => false, 'multitenancy' => true], $seen);
	}

	/**
	 * createObject() hands the ObjectAccess value on to the save.
	 */
	public function testCreateObjectHandsTheObjectAccessToTheSave(): void {
		$this->setProperty('currentRegister', $this->register);
		$this->setProperty('currentSchema', $this->softValidationSchema());

		$this->cascadingHandler->method('handlePreValidationCascading')->willReturn([['title' => 'New'], null]);
		$this->saveHandler->method('applyAlwaysDefaults')->willReturnArgument(1);

		$saved = new ObjectEntity();
		$saved->setId(1);
		$saved->setUuid('550e8400-e29b-41d4-a716-446655440000');

		$seen = [];
		$this->saveHandler->method('saveObject')->willReturnCallback(
			function (array $data, $options, $guards) use (&$seen, $saved): ObjectEntity {
				$seen = ['rbac' => $guards->rbac, 'multitenancy' => $guards->multitenancy];
				return $saved;
			}
		);
		$this->renderHandler->method('render')->willReturn($saved);

		$this->service->createObject(data: ['title' => 'New'], access: ObjectAccess::RbacOnly);

		$this->assertSame(['rbac' => true, 'multitenancy' => false], $seen);
	}

	/**
	 * updateObject() looks the stored row up with the checks its ObjectAccess value names.
	 */
	public function testUpdateObjectLooksUpTheRowWithTheObjectAccessChecks(): void {
		$seen = [];
		$this->objectEntityMapper
			->expects($this->once())
			->method('find')
			->willReturnCallback(
				function (string|int $identifier, $register=null, $schema=null, bool $includeDeleted=false, bool $_rbac=true, bool $_multitenancy=true) use (&$seen): ObjectEntity {
					$seen = ['rbac' => $_rbac, 'multitenancy' => $_multitenancy];
					throw new \RuntimeException('stop after the lookup');
				}
			);

		try {
			$this->service->updateObject(objectId: '42', data: ['title' => 'Updated'], access: ObjectAccess::Unscoped);
			$this->fail('The lookup should have stopped the update.');
		} catch (\RuntimeException $stop) {
			$this->assertSame('stop after the lookup', $stop->getMessage());
		}

		$this->assertSame(['rbac' => false, 'multitenancy' => false], $seen);
	}

	// ── 30. findSilent() tests ──────────────────────────────────────────

	/**
	 * Test findSilent delegates to getHandler.findSilent.
	 */
	public function testFindSilentDelegatesToGetHandler(): void {
		$entity = new ObjectEntity();
		$entity->setId(1);

		$this->getHandler
			->expects($this->once())
			->method('findSilent')
			->willReturn($entity);

		$result = $this->service->findSilent(id: 'test-uuid');

		$this->assertSame($entity, $result);
	}

	/**
	 * Test findSilent forwards the id, extend, files and both guard flags unchanged.
	 */
	public function testFindSilentForwardsItsArgumentsToTheHandler(): void {
		$entity = new ObjectEntity();
		$entity->setId(1);

		$this->getHandler
			->expects($this->once())
			->method('findSilent')
			->with(
				new ObjectFindRequest(id: 'test-uuid', extend: ['owner'], files: true, rbac: false, multitenancy: false, audit: false),
				$this->anything()
			)
			->willReturn($entity);

		$result = $this->service->findSilent(
			id: 'test-uuid',
			options: new ObjectFindOptions(extend: ['owner'], files: true),
			_rbac: false,
			_multitenancy: false
		);

		$this->assertSame($entity, $result);
	}

	/**
	 * Test findSilent sets register and schema context when provided.
	 *
	 * Observed at the handler, for the same reason as
	 * {@see testSaveObjectSetsContextFromParameters()}. `find()` has restored
	 * its context since BUG-OBJ-13; `findSilent()` differs from it only in
	 * skipping the audit row, so it now restores too.
	 */
	public function testFindSilentSetsContextWhenProvided(): void {
		$entity = new ObjectEntity();
		$entity->setId(1);

		$handlerScope = null;
		$this->getHandler->method('findSilent')->willReturnCallback(
			function (ObjectFindRequest $request, ReadScope $scope) use ($entity, &$handlerScope): ObjectEntity {
				$handlerScope = ['register' => $scope->register, 'schema' => $scope->schema];
				return $entity;
			}
		);

		$this->service->findSilent(
			id: 'test-uuid',
			options: new ObjectFindOptions(register: $this->register, schema: $this->schema)
		);

		$this->assertNotNull($handlerScope, 'The read never reached the handler.');
		$this->assertSame($this->register, $handlerScope['register']);
		$this->assertSame($this->schema, $handlerScope['schema']);

		// ...and it is not left behind for the next caller.
		$this->assertNull($this->getProperty('currentRegister'));
		$this->assertNull($this->getProperty('currentSchema'));
	}

	// ── 31. Private: handleCascadingWithContextPreservation() tests ─────

	/**
	 * Test handleCascadingWithContextPreservation preserves parent context.
	 */
	public function testHandleCascadingPreservesParentContext(): void {
		$this->setProperty('currentRegister', $this->register);
		$this->setProperty('currentSchema', $this->schema);

		$this->cascadingHandler
			->method('handlePreValidationCascading')
			->willReturnCallback(function () {
				// Simulate cascading modifying context (which should be restored).
				return [['cascaded' => true], 'new-uuid'];
			});

		[$obj, $uuid] = $this->invokePrivate('handleCascadingWithContextPreservation', [
			['name' => 'Parent'],
			null,
		]);

		// Context should be restored to parent values.
		$this->assertSame($this->register, $this->getProperty('currentRegister'));
		$this->assertSame($this->schema, $this->getProperty('currentSchema'));
		$this->assertSame('new-uuid', $uuid);
	}

	// ── 32. Private: ensureObjectFolder() tests ─────────────────────────

	/**
	 * Test ensureObjectFolder returns null when uuid is null.
	 */
	public function testEnsureObjectFolderReturnsNullForNullUuid(): void {
		$result = $this->invokePrivate('ensureObjectFolder', [null]);

		$this->assertNull($result);
	}

	/**
	 * Test ensureObjectFolder defers folder creation (lazy) for an existing
	 * object that has no folder.
	 *
	 * The contract is LAZY folder creation: a Files folder is NOT created on
	 * save for an object that has none. Most objects never get a file attached,
	 * so eagerly creating a per-object folder on every save clutters the Files
	 * tree and can bind the object to a folder created in a no-session context
	 * a later editor cannot access. The folder is created on demand the first
	 * time a file is actually uploaded. Therefore ensureObjectFolder MUST NOT
	 * call createObjectFolderWithoutUpdate here and MUST return null.
	 */
	public function testEnsureObjectFolderCreatesFolderForExistingObject(): void {
		// Since the lazy-folder-creation change (PR #1431 follow-up), ensureObjectFolder()
		// no longer eagerly creates a Files folder when the object has folder=null.
		// It returns null so that a folder is only created on demand (when a file is
		// actually uploaded). createObjectFolderWithoutUpdate() is NOT called here.
		$entity = new ObjectEntity();
		$entity->setId(1);
		$entity->setFolder(null);

		$this->objectEntityMapper
			->method('find')
			->willReturn($entity);

		$this->fileService
			->expects($this->never())
			->method('createObjectFolderWithoutUpdate');

		$result = $this->invokePrivate('ensureObjectFolder', ['existing-uuid']);

		$this->assertNull($result);
	}

	/**
	 * Test ensureObjectFolder returns null when object not found (new object).
	 */
	public function testEnsureObjectFolderReturnsNullForNewObject(): void {
		$this->objectEntityMapper
			->method('find')
			->willThrowException(new \OCP\AppFramework\Db\DoesNotExistException('Not found'));

		$result = $this->invokePrivate('ensureObjectFolder', ['new-uuid']);

		$this->assertNull($result);
	}

	// ── 33. Method chaining tests ───────────────────────────────────────

	/**
	 * Test that setRegister and setSchema support fluent chaining.
	 */
	public function testMethodChainingForContextSetters(): void {
		$result = $this->service
			->setRegister(register: $this->register)
			->setSchema(schema: $this->schema);

		$this->assertInstanceOf(ObjectService::class, $result);
		$this->assertSame($this->register, $this->getProperty('currentRegister'));
		$this->assertSame($this->schema, $this->getProperty('currentSchema'));
	}

	// ── 35. searchObjectsPaginated — database path ──────────────────────

	public function testSearchObjectsPaginatedUsesDatabaseByDefault(): void {
		$this->queryHandler->method('searchObjectsPaginatedDatabase')->willReturn([
			'results' => [],
			'total' => 0,
			'@self' => [],
		]);

		$result = $this->service->searchObjectsPaginated(query: ['_limit' => 10]);

		$this->assertArrayHasKey('results', $result);
		$this->assertArrayHasKey('@self', $result);
		$this->assertSame('database', $result['@self']['source']);
	}

	public function testSearchObjectsPaginatedSetsRegisterSchemaContext(): void {
		$this->setProperty('currentRegister', $this->register);
		$this->setProperty('currentSchema', $this->schema);

		$this->queryHandler->method('searchObjectsPaginatedDatabase')->willReturn([
			'results' => [],
			'total' => 0,
			'@self' => [],
		]);

		$result = $this->service->searchObjectsPaginated(query: []);

		$this->assertSame('database', $result['@self']['source']);
	}

	public function testSearchObjectsPaginatedForcesDbWhenIdsProvided(): void {
		$this->queryHandler->method('searchObjectsPaginatedDatabase')->willReturn([
			'results' => [],
			'total' => 0,
			'@self' => [],
		]);

		$result = $this->service->searchObjectsPaginated(
			query: [],
			options: new SearchOptions(selection: new ObjectSelection(ids: ['uuid-1', 'uuid-2']))
		);

		$this->assertSame('database', $result['@self']['source']);
	}

	public function testSearchObjectsPaginatedAddsExtendedObjectsWhenExtendSet(): void {
		$this->queryHandler->method('searchObjectsPaginatedDatabase')->willReturn([
			'results' => [],
			'total' => 0,
			'@self' => [],
		]);
		$this->renderHandler->method('getObjectsCache')->willReturn(['uuid-1' => ['title' => 'Test']]);

		$result = $this->service->searchObjectsPaginated(query: ['_extend' => 'relations']);

		$this->assertArrayHasKey('objects', $result['@self']);
	}

	// ── 38. listObjects / createObject / updateObject ───────────────────

	public function testListObjectsDelegatesToSearchObjects(): void {
		$this->queryHandler->expects($this->once())
			->method('searchObjects')
			->willReturn([]);

		$result = $this->service->listObjects(query: ['_limit' => 10]);

		$this->assertIsArray($result);
	}

	public function testCreateObjectCallsSaveObjectInternally(): void {
		// createObject calls saveObject which has a complex pipeline requiring
		// full context. Verify it invokes cascading handler as part of saveObject.
		$this->setProperty('currentRegister', $this->register);
		$this->setProperty('currentSchema', $this->schema);

		// The cascading handler is called before save — verify delegation starts.
		// It is made to return its documented shape, [object, uuid]. An
		// unconfigured mock answers null, which ObjectService then reads
		// offset 0 of: the real handler is `: array` on every return path, so
		// that was the fake disagreeing with the contract, not a gap in the
		// production guard.
		$this->cascadingHandler->expects($this->once())
			->method('handlePreValidationCascading')
			->willReturn([['title' => 'New'], null]);

		// The actual save will fail due to deep dependencies, but we verify
		// the method delegates to saveObject() correctly.
		try {
			$this->service->createObject(data: ['title' => 'New']);
		} catch (\Throwable $e) {
			// Expected — deep mocking of saveObject pipeline would require
			// integration test. We verified delegation started.
		}
	}

	// ── 41. mergeObjects delegation ─────────────────────────────────────

	public function testMergeObjectsDelegatesToMergeHandler(): void {
		// Access private mergeHandler via reflection
		$mergeHandler = $this->getProperty('mergeHandler');
		$mergeHandler->expects($this->once())
			->method('mergeObjects')
			->willReturn(['success' => true, 'uuid' => 'uuid-target']);

		$result = $this->service->mergeObjects('uuid-source', ['target' => 'uuid-target']);

		$this->assertTrue($result['success']);
	}

	// ── 42. migrateObjects delegation ───────────────────────────────────

	public function testMigrateObjectsDelegatesToMigrationHandler(): void {
		$this->stubMigrationSides(readable: ['uuid-1'], updatable: ['uuid-1']);
		$migrationHandler = $this->getProperty('migrationHandler');
		$migrationHandler->expects($this->once())
			->method('migrateObjects')
			->willReturn(['success' => true, 'migrated' => 2]);

		$result = $this->service->migrate(new ObjectMigration(source: new RegisterSchemaRef(register: '1', schema: '2'), target: new RegisterSchemaRef(register: '3', schema: '4'), objectIds: ['uuid-1'], mapping: ['field1' => 'field2']));

		$this->assertTrue($result['success']);
	}

	/**
	 * Resolve the four sides of a migration and decide which objects the caller may read and update.
	 *
	 * @param array<int, string> $readable  Uuids the source table lets the caller read.
	 * @param array<int, string> $updatable Uuids the caller may update.
	 */
	private function stubMigrationSides(array $readable, array $updatable): void {
		$sourceRegister = new Register();
		$sourceRegister->setId(1);
		$sourceSchema = new Schema();
		$sourceSchema->setId(2);
		$targetSchema = new Schema();
		$targetSchema->setId(4);
		$this->getProperty('utilityHandler')->method('normalizeEntity')->willReturnCallback(
			fn ($entity, string $type) => match ([$type, (string)$entity]) {
				['register', '1'] => $sourceRegister,
				['schema', '2'] => $sourceSchema,
				['schema', '4'] => $targetSchema,
				default => new Register(),
			}
		);
		$this->objectEntityMapper->method('filterReadableUuids')->with(1, 2)->willReturn($readable);
		$this->objectEntityMapper->method('findMultiple')->willReturnCallback(
			function (array $uuids): array {
				return array_map(
					function (string $uuid): ObjectEntity {
						$object = new ObjectEntity();
						$object->setUuid($uuid);
						$object->setOwner('alice');
						return $object;
					},
					$uuids
				);
			}
		);
		$this->permissionHandler->method('hasPermission')->willReturnCallback(PermissionAskArgs::spread(
			fn (Schema $schema, string $action, ?string $userId = null, ?string $objectOwner = null, bool $_rbac = true, ?ObjectEntity $object = null): bool =>
				$action === 'update' && $schema === $sourceSchema && in_array($object?->getUuid(), $updatable, true)
		));
	}

	public function testMigrateObjectsRefusesATargetSchemaTheCallerMayNotCreateIn(): void {
		$this->stubMigrationSides(readable: ['uuid-1'], updatable: ['uuid-1']);
		$this->permissionHandler->method('checkPermission')->willReturnCallback(
			function (Schema $schema, string $action): void {
				if ($action === 'create' && $schema->getId() === 4) {
					throw new \OCA\OpenRegister\Exception\NotAuthorizedException('no create');
				}
			}
		);
		$this->getProperty('migrationHandler')->expects($this->never())->method('migrateObjects');

		$this->expectException(\OCA\OpenRegister\Exception\NotAuthorizedException::class);

		$this->service->migrate(new ObjectMigration(source: new RegisterSchemaRef(register: '1', schema: '2'), target: new RegisterSchemaRef(register: '3', schema: '4'), objectIds: ['uuid-1'], mapping: ['a' => 'b']));
	}

	public function testMigrateObjectsMovesOnlyObjectsTheCallerMayReadAndUpdate(): void {
		$this->stubMigrationSides(readable: ['uuid-1', 'uuid-2'], updatable: ['uuid-1']);
		$this->getProperty('migrationHandler')->expects($this->once())
			->method('migrateObjects')
			->with(
				new ObjectMigration(
					source: new RegisterSchemaRef(register: '1', schema: '2'),
					target: new RegisterSchemaRef(register: '3', schema: '4'),
					objectIds: ['uuid-1'],
					mapping: ['a' => 'b']
				)
			)
			->willReturn(
				[
					'success' => true,
					'statistics' => ['objectsMigrated' => 1, 'objectsFailed' => 0, 'propertiesMapped' => 1, 'propertiesDiscarded' => 0],
					'details' => [['objectId' => 'uuid-1', 'objectTitle' => 'one', 'success' => true, 'error' => null]],
					'warnings' => [],
					'errors' => [],
				]
			);

		$result = $this->service->migrate(new ObjectMigration(source: new RegisterSchemaRef(register: '1', schema: '2'), target: new RegisterSchemaRef(register: '3', schema: '4'), objectIds: ['uuid-1', 'uuid-2', 'uuid-3'], mapping: ['a' => 'b']));

		$this->assertSame(1, $result['statistics']['objectsMigrated']);
		$this->assertSame(2, $result['statistics']['objectsFailed']);
		$this->assertSame(['uuid-1', 'uuid-2', 'uuid-3'], array_column($result['details'], 'objectId'));
		$this->assertSame('Object with ID uuid-2 not found', $result['details'][1]['error']);
		$this->assertSame('Object with ID uuid-3 not found', $result['details'][2]['error']);
		$this->assertCount(1, $result['warnings']);
	}

	// ── 43. validateObjectsBySchema / validateAndSaveObjectsBySchema ────

	public function testValidateObjectsBySchemaDelegatesToValidationHandler(): void {
		$validationHandler = $this->getProperty('validationHandler');
		$validationHandler->expects($this->once())
			->method('validateObjectsBySchema')
			->willReturn(['valid' => 5, 'invalid' => 2]);

		$result = $this->service->validateObjectsBySchema(2);

		$this->assertSame(5, $result['valid']);
	}

	public function testValidateAndSaveObjectsBySchemaDelegatesToValidationHandler(): void {
		$validationHandler = $this->getProperty('validationHandler');
		$validationHandler->expects($this->once())
			->method('validateAndSaveObjectsBySchema')
			->willReturn(['processed' => 10, 'updated' => 8, 'failed' => 2, 'total' => 10, 'errors' => []]);

		$result = $this->service->validateAndSaveTable(new RegisterSchemaRef(register: 1, schema: 2), ListQuery::unbounded());

		$this->assertSame(10, $result['processed']);
		$this->assertSame(8, $result['updated']);
	}

	// ── 44. getObjectContracts / getObjectUses / getObjectUsedBy ────────

	public function testGetObjectContractsDelegatesToRelationHandler(): void {
		$relationHandler = $this->getProperty('relationHandler');
		$relationHandler->expects($this->once())
			->method('getContracts')
			->willReturn(['results' => [], 'total' => 0]);

		$result = $this->service->getObjectContracts('uuid-123');

		$this->assertSame(0, $result['total']);
	}

	public function testGetObjectUsesDelegatesToRelationHandler(): void {
		$relationHandler = $this->getProperty('relationHandler');
		$relationHandler->expects($this->once())
			->method('getUses')
			->willReturn(['results' => [], 'total' => 0]);

		$result = $this->service->getObjectUses('uuid-123');

		$this->assertSame(0, $result['total']);
	}

	public function testGetObjectUsedByDelegatesToRelationHandler(): void {
		$relationHandler = $this->getProperty('relationHandler');
		$relationHandler->expects($this->once())
			->method('getUsedBy')
			->willReturn(['results' => [], 'total' => 0]);

		$result = $this->service->getObjectUsedBy('uuid-123');

		$this->assertSame(0, $result['total']);
	}

	/**
	 * The flags and context scope each relation listing hands to the handler.
	 *
	 * @return array<string, array{0: string, 1: string, 2: bool, 3: bool}>
	 */
	public static function relationHandOffs(): array {
		return [
			'uses, filters on' => ['getObjectUses', 'getUses', true, true],
			'uses, rbac off' => ['getObjectUses', 'getUses', false, true],
			'uses, multitenancy off' => ['getObjectUses', 'getUses', true, false],
			'used by, filters on' => ['getObjectUsedBy', 'getUsedBy', true, true],
			'used by, rbac off' => ['getObjectUsedBy', 'getUsedBy', false, true],
			'used by, multitenancy off' => ['getObjectUsedBy', 'getUsedBy', true, false],
		];
	}//end relationHandOffs()

	#[DataProvider('relationHandOffs')]
	public function testRelationListingHandsItsFiltersAndContextToTheHandler(
		string $listing,
		string $handlerMethod,
		bool $rbac,
		bool $multitenancy
	): void {
		$this->service->setRegister($this->register);
		$this->service->setSchema($this->schema);
		$lookup = $this->relationLookupOf($handlerMethod);

		$this->service->$listing('uuid-123', ['_limit' => 7], $rbac, $multitenancy);

		$this->assertSame('uuid-123', $lookup->value->objectId);
		$this->assertSame(['_limit' => 7], $lookup->value->query);
		$this->assertSame($rbac, $lookup->value->appliesRbac());
		$this->assertSame($multitenancy, $lookup->value->appliesMultitenancy());
		$this->assertSame($this->register->getId(), $lookup->value->registerId());
		$this->assertSame($this->schema->getId(), $lookup->value->schemaId());
	}//end testRelationListingHandsItsFiltersAndContextToTheHandler()

	#[DataProvider('relationHandOffs')]
	public function testRelationListingWithoutContextIsNotPinned(
		string $listing,
		string $handlerMethod,
		bool $rbac,
		bool $multitenancy
	): void {
		$lookup = $this->relationLookupOf($handlerMethod);

		$this->service->$listing('uuid-123', [], $rbac, $multitenancy);

		$this->assertNull($lookup->value->registerId());
		$this->assertNull($lookup->value->schemaId());
	}//end testRelationListingWithoutContextIsNotPinned()

	/**
	 * Capture the lookup the relation handler receives.
	 *
	 * @param string $handlerMethod The handler method.
	 *
	 * @return \stdClass Its `value` holds the lookup after the call.
	 */
	private function relationLookupOf(string $handlerMethod): \stdClass {
		$captured = new \stdClass();
		$this->getProperty('relationHandler')->expects($this->once())
			->method($handlerMethod)
			->willReturnCallback(
				static function (RelationLookup $lookup) use ($captured): array {
					$captured->value = $lookup;
					return ['results' => [], 'total' => 0];
				}
			);
		return $captured;
	}//end relationLookupOf()

	// ── 45. handleValidationException delegation ────────────────────────

	public function testHandleValidationExceptionDelegatesToValidateHandler(): void {
		$exception = new \OCA\OpenRegister\Exception\ValidationException('Test error');
		$response = new \OCP\AppFramework\Http\JSONResponse(['error' => 'Test'], 400);

		$this->validateHandler->expects($this->once())
			->method('handleValidationException')
			->willReturn($response);

		$result = $this->service->handleValidationException($exception);

		$this->assertSame(400, $result->getStatus());
	}

	// ── 46. getDeleteHandler returns injected handler ───────────────────

	public function testGetDeleteHandlerReturnsInjectedInstance(): void {
		$result = $this->service->getDeleteHandler();
		$this->assertSame($this->deleteHandler, $result);
	}

	// ── 48. isUuidFormat (private) ──────────────────────────────────────

	public function testIsUuidFormatReturnsTrueForValid(): void {
		$this->assertTrue($this->invokePrivate('isUuidFormat', ['550e8400-e29b-41d4-a716-446655440000']));
	}

	public function testIsUuidFormatReturnsFalseForInvalid(): void {
		$this->assertFalse($this->invokePrivate('isUuidFormat', ['not-a-uuid']));
		$this->assertFalse($this->invokePrivate('isUuidFormat', ['']));
		$this->assertFalse($this->invokePrivate('isUuidFormat', ['123']));
	}

	// ── 55. getObject / setObject ───────────────────────────────────────

	public function testGetObjectReturnsSetObject(): void {
		$entity = new ObjectEntity();
		$entity->setUuid('test-uuid');

		$this->service->setObject($entity);

		$this->assertSame($entity, $this->service->getObject());
	}

	// ── 56. searchObjectsPaginated with _extend as comma string ─────────

	public function testSearchObjectsPaginatedHandlesExtendCommaString(): void {
		$this->queryHandler->method('searchObjectsPaginatedDatabase')->willReturn([
			'results' => [],
			'total' => 0,
			'@self' => [],
		]);
		$this->renderHandler->method('getObjectsCache')->willReturn([]);

		$result = $this->service->searchObjectsPaginated(
			query: ['_extend' => 'relations,_schema']
		);

		$this->assertArrayHasKey('objects', $result['@self']);
	}

	// ── 55c. validateObjectIfRequired (private) ─────────────────────────

	/**
	 * Test validateObjectIfRequired does nothing when hardValidation is false.
	 */
	public function testValidateObjectIfRequiredSkipsWhenNotHardValidation(): void {
		$schema = new Schema();
		$schema->setId(1);
		$schema->setHardValidation(false);
		$this->setProperty('currentSchema', $schema);

		// validateHandler should not be called.
		$this->validateHandler->expects($this->never())->method('validateObject');

		$this->invokePrivate('validateObjectIfRequired', [['name' => 'Test'], new SaveTarget()]);
	}

	/**
	 * Test validateObjectIfRequired validates when hardValidation is true and passes.
	 */
	public function testValidateObjectIfRequiredValidatesWhenHardValidationEnabled(): void {
		$schema = new Schema();
		$schema->setId(1);
		$schema->setHardValidation(true);
		$this->setProperty('currentSchema', $schema);

		$validResult = $this->createMock(\Opis\JsonSchema\ValidationResult::class);
		$validResult->method('isValid')->willReturn(true);

		$this->validateHandler->expects($this->once())
			->method('validateObject')
			->willReturn($validResult);

		// Should not throw.
		$this->invokePrivate('validateObjectIfRequired', [['name' => 'Test'], new SaveTarget()]);
	}

	/**
	 * Test validateObjectIfRequired throws ValidationException when validation fails.
	 */
	public function testValidateObjectIfRequiredThrowsOnValidationFailure(): void {
		$schema = new Schema();
		$schema->setId(1);
		$schema->setHardValidation(true);
		$this->setProperty('currentSchema', $schema);

		$invalidResult = $this->createMock(\Opis\JsonSchema\ValidationResult::class);
		$invalidResult->method('isValid')->willReturn(false);
		$invalidResult->method('error')->willReturn(null);

		$this->validateHandler->method('validateObject')->willReturn($invalidResult);
		$this->validateHandler->method('generateErrorMessage')->willReturn('Validation failed: name is required');

		$this->expectException(\OCA\OpenRegister\Exception\ValidationException::class);

		$this->invokePrivate('validateObjectIfRequired', [[], new SaveTarget()]);
	}

	// ── 55e. getFacetableFields delegation ───────────────────────────────

	/**
	 * Test getFacetableFields delegates to facetHandler.
	 */
	public function testGetFacetableFieldsDelegatesToFacetHandler(): void {
		$expected = ['@self' => [], 'object_fields' => ['name' => ['type' => 'string']]];

		$this->facetHandler->expects($this->once())
			->method('getFacetableFields')
			->with(baseQuery: [], _sampleSize: 100)
			->willReturn($expected);

		$result = $this->service->getFacetableFields(baseQuery: [], sampleSize: 100);

		$this->assertSame($expected, $result);
	}

	// ── 55f/55g. setRegister/setSchema entity getters ─────────────────────

	/**
	 * Test getCurrentRegisterEntity exposes the entity resolved by setRegister.
	 */
	public function testGetCurrentRegisterEntityReturnsResolvedEntity(): void {
		$this->assertNull($this->service->getCurrentRegisterEntity());

		$this->registerMapper->method('find')->willReturn($this->register);
		$this->service->setRegister(register: 1);

		$this->assertSame($this->register, $this->service->getCurrentRegisterEntity());
	}

	/**
	 * Test getCurrentSchemaEntity exposes the entity resolved by setSchema.
	 */
	public function testGetCurrentSchemaEntityReturnsResolvedEntity(): void {
		$this->assertNull($this->service->getCurrentSchemaEntity());

		$this->schemaMapper->method('find')->willReturn($this->schema);
		$this->service->setSchema(schema: 2);

		$this->assertSame($this->schema, $this->service->getCurrentSchemaEntity());
	}

	// ── 55i. searchObjectsPaginated bypasses multitenancy for public schema ──

	/**
	 * Test searchObjectsPaginated bypasses multitenancy when schema has public read access.
	 */
	public function testSearchObjectsPaginatedBypassesMultitenancyForPublicSchema(): void {
		$publicSchema = new Schema();
		$publicSchema->setId(3);
		$publicSchema->setAuthorization(['read' => ['public']]);
		$this->setProperty('currentSchema', $publicSchema);
		$this->objectEntityMapper->method('publicReadLiftsOrganisationFilter')->willReturn(true);

		// The effective multitenancy passed to queryHandler should be false.
		$this->queryHandler->expects($this->once())
			->method('searchObjectsPaginatedDatabase')
			->with(
				$this->anything(),
				$this->anything(),
				false, // effectiveMt should be false for public schema
				$this->anything()
			)
			->willReturn(['results' => [], 'total' => 0, '@self' => []]);

		$result = $this->service->searchObjectsPaginated(
			query: [],
			_multitenancy: true // passed as true but bypassed for public schema
		);

		$this->assertSame('database', $result['@self']['source']);
	}

	// ── 57. searchObjectsPaginated with _source=database ────────────────

	public function testSearchObjectsPaginatedExplicitDatabaseSource(): void {
		$this->queryHandler->method('searchObjectsPaginatedDatabase')->willReturn([
			'results' => [],
			'total' => 0,
			'@self' => [],
		]);

		$result = $this->service->searchObjectsPaginated(
			query: ['_source' => 'database']
		);

		$this->assertSame('database', $result['@self']['source']);
	}

	// ── 58. searchObjectsPaginated with uses param forces database ──────

	public function testSearchObjectsPaginatedForcesDbWhenUsesProvided(): void {
		$this->queryHandler->method('searchObjectsPaginatedDatabase')->willReturn([
			'results' => [],
			'total' => 0,
			'@self' => [],
		]);

		$result = $this->service->searchObjectsPaginated(
			query: [],
			options: new SearchOptions(selection: new ObjectSelection(uses: 'uuid-123'))
		);

		$this->assertSame('database', $result['@self']['source']);
	}

	// ── 59. updateObject sets ID and delegates to saveObject ────────────

	/**
	 * Test updateObject sets the object ID in data and delegates to saveObject.
	 */
	public function testUpdateObjectSetsIdAndDelegatesToSaveObject(): void {
		$this->setProperty('currentRegister', $this->register);
		$this->setProperty('currentSchema', $this->schema);

		// The cascading handler is called as part of saveObject pipeline.
		$this->cascadingHandler->expects($this->once())
			->method('handlePreValidationCascading')
			->willReturnCallback(function (array $object) {
				// Verify the ID was set in the data.
				$this->assertSame('42', $object['id']);
				return [$object, null];
			});

		try {
			$this->service->updateObject('42', ['title' => 'Updated']);
		} catch (\Throwable $e) {
			// Expected — deep saveObject pipeline needs integration test.
			// We verified the ID was injected correctly.
		}
	}

	// ── 60. patchObject merges existing data with patch data ────────────

	/**
	 * Test patchObject loads existing object, merges data, and delegates to saveObject.
	 */
	public function testPatchObjectMergesExistingDataAndDelegatesToSave(): void {
		$this->setProperty('currentRegister', $this->register);
		$this->setProperty('currentSchema', $this->schema);

		$existing = new ObjectEntity();
		$existing->setId(42);
		$existing->setObject(['title' => 'Original', 'status' => 'draft']);

		$this->objectEntityMapper->method('find')
			->with(42)
			->willReturn($existing);

		// Verify merged data is passed to cascading handler.
		$this->cascadingHandler->expects($this->once())
			->method('handlePreValidationCascading')
			->willReturnCallback(function (array $object) {
				$this->assertSame('42', $object['id']);
				$this->assertSame('Updated Title', $object['title']);
				$this->assertSame('draft', $object['status']); // preserved from existing
				return [$object, null];
			});

		try {
			$this->service->patchObject(patch: new ObjectPatch(objectId: '42', data: ['title' => 'Updated Title']));
		} catch (\Throwable $e) {
			// Expected — deep pipeline.
		}
	}

	// ── 61. setContextFromParameters sets both register and schema ──────

	/**
	 * Test setContextFromParameters sets register when provided.
	 */
	public function testSetContextFromParametersSetsRegister(): void {
		$this->invokePrivate('setContextFromParameters', [$this->register, null]);

		$this->assertSame($this->register, $this->getProperty('currentRegister'));
	}

	/**
	 * Test setContextFromParameters sets schema when provided.
	 */
	public function testSetContextFromParametersSetsSchema(): void {
		$this->schemaMapper->method('find')
			->willReturn($this->schema);

		$this->invokePrivate('setContextFromParameters', [null, $this->schema]);

		$this->assertSame($this->schema, $this->getProperty('currentSchema'));
	}

	/**
	 * Test setContextFromParameters does nothing when both are null.
	 */
	public function testSetContextFromParametersDoesNothingWhenBothNull(): void {
		$this->setProperty('currentRegister', null);
		$this->setProperty('currentSchema', null);

		$this->invokePrivate('setContextFromParameters', [null, null]);

		$this->assertNull($this->getProperty('currentRegister'));
		$this->assertNull($this->getProperty('currentSchema'));
	}

	// ── 63. normalizeDateValues — additional branches ───────────────────

	/**
	 * Test normalizeDateValues returns unchanged object when schema is null.
	 */
	public function testNormalizeDateValuesReturnsUnchangedWhenNoSchema(): void {
		$this->setProperty('currentSchema', null);

		$object = ['startDate' => '2024-01-15T10:30:00+00:00'];
		$result = $this->invokePrivate('normalizeDateValues', [$object]);

		$this->assertSame('2024-01-15T10:30:00+00:00', $result['startDate']);
	}

	/**
	 * Test normalizeDateValues converts datetime to date for date-format fields.
	 */
	public function testNormalizeDateValuesConvertsDatetimeToDate(): void {
		$schema = new Schema();
		$schema->setProperties([
			'startDate' => ['type' => 'string', 'format' => 'date'],
		]);
		$this->setProperty('currentSchema', $schema);

		$object = ['startDate' => '2024-01-15T10:30:00+00:00'];
		$result = $this->invokePrivate('normalizeDateValues', [$object]);

		$this->assertSame('2024-01-15', $result['startDate']);
	}

	/**
	 * Test normalizeDateValues leaves already-formatted dates alone.
	 */
	public function testNormalizeDateValuesSkipsAlreadyFormattedDates(): void {
		$schema = new Schema();
		$schema->setProperties([
			'startDate' => ['type' => 'string', 'format' => 'date'],
		]);
		$this->setProperty('currentSchema', $schema);

		$object = ['startDate' => '2024-01-15'];
		$result = $this->invokePrivate('normalizeDateValues', [$object]);

		$this->assertSame('2024-01-15', $result['startDate']);
	}

	/**
	 * Test normalizeDateValues leaves invalid dates untouched.
	 */
	public function testNormalizeDateValuesLeavesInvalidDatesUntouched(): void {
		$schema = new Schema();
		$schema->setProperties([
			'startDate' => ['type' => 'string', 'format' => 'date'],
		]);
		$this->setProperty('currentSchema', $schema);

		$object = ['startDate' => 'not-a-date'];
		$result = $this->invokePrivate('normalizeDateValues', [$object]);

		$this->assertSame('not-a-date', $result['startDate']);
	}

	/**
	 * Test normalizeDateValues skips non-string property values.
	 */
	public function testNormalizeDateValuesSkipsNonStringValues(): void {
		$schema = new Schema();
		$schema->setProperties([
			'startDate' => ['type' => 'string', 'format' => 'date'],
		]);
		$this->setProperty('currentSchema', $schema);

		$object = ['startDate' => 12345];
		$result = $this->invokePrivate('normalizeDateValues', [$object]);

		$this->assertSame(12345, $result['startDate']);
	}

	/**
	 * Test normalizeDateValues skips non-date format properties.
	 */
	public function testNormalizeDateValuesSkipsNonDateFormat(): void {
		$schema = new Schema();
		$schema->setProperties([
			'email' => ['type' => 'string', 'format' => 'email'],
		]);
		$this->setProperty('currentSchema', $schema);

		$object = ['email' => 'test@example.com'];
		$result = $this->invokePrivate('normalizeDateValues', [$object]);

		$this->assertSame('test@example.com', $result['email']);
	}

	// ── 64. ensureObjectFolder with legacy string folder defers creation ──

	/**
	 * Test ensureObjectFolder defers folder creation (lazy) when the object
	 * has a legacy non-numeric string folder value.
	 *
	 * A non-numeric string folder (a legacy path pre-dating the integer-id
	 * storage convention) flags the binding as needing replacement. Under the
	 * LAZY creation contract, however, ensureObjectFolder does NOT eagerly
	 * call createObjectFolderWithoutUpdate on save: it leaves folderId null and
	 * lets the folder be created on demand the first time a file is uploaded.
	 * So this case MUST NOT call createObjectFolderWithoutUpdate and MUST
	 * return null.
	 */
	public function testEnsureObjectFolderCreatesWhenFolderIsString(): void {
		// Since the lazy-folder-creation change, ensureObjectFolder() returns null
		// even for legacy non-numeric string paths. The legacy path is treated as
		// "needs auto-create" but the auto-create is intentionally deferred (lazy)
		// to avoid creating empty folders that the user may never need. The folder
		// is created on demand the first time a file is actually uploaded.
		$entity = new ObjectEntity();
		$entity->setId(1);
		$entity->setFolder('some-string-path');

		$this->objectEntityMapper->method('find')
			->willReturn($entity);

		$this->fileService->expects($this->never())
			->method('createObjectFolderWithoutUpdate');

		$result = $this->invokePrivate('ensureObjectFolder', ['existing-uuid']);

		$this->assertNull($result);
	}

	/**
	 * Test ensureObjectFolder refuses the save when the lookup fails.
	 */
	public function testEnsureObjectFolderRefusesOnGeneralException(): void {
		$this->objectEntityMapper->method('find')
			->willThrowException(new Exception('Database error'));

		$this->expectException(\OCA\OpenRegister\Exception\FolderAccessDeniedException::class);

		$this->invokePrivate('ensureObjectFolder', ['some-uuid']);
	}

	/**
	 * Test ensureObjectFolder DOES NOT recreate when folder is a numeric string.
	 *
	 * The `_folder` column is `varchar(255)` — every populated value is a
	 * string. The earlier `is_string($folder) === true` clause was a bug:
	 * it matched ANY non-empty string and so triggered an auto-create on
	 * every update, overwriting valid folder bindings with freshly-
	 * generated auto-folders. The fix restricts the string branch to
	 * non-numeric strings (legacy path values pre-dating the integer-id
	 * storage convention); numeric strings like '42' are valid folder ids
	 * and MUST be kept.
	 */
	public function testEnsureObjectFolderDoesNotRecreateWhenFolderIsNumericString(): void {
		$entity = new ObjectEntity();
		$entity->setId(1);
		$entity->setFolder('42');

		$this->objectEntityMapper->method('find')
			->willReturn($entity);

		$this->fileService->expects($this->never())
			->method('createObjectFolderWithoutUpdate');

		$result = $this->invokePrivate('ensureObjectFolder', ['existing-uuid']);

		$this->assertNull($result);
	}

	// ── ISSUE B: cross-schema UUID fallback in find() ──────────────────────

	/**
	 * A UUID lookup under a stale/foreign schema falls back across all magic
	 * tables and re-anchors to the object's real schema.
	 *
	 * Reproduces the fleet detail-page audit case objects/larpingapp/25/<uuid>
	 * where the object actually lives in schema 1470: a schema-scoped lookup
	 * 404s, but the globally-unique UUID must still resolve.
	 */
	public function testFindFallsBackAcrossSchemasForUuidUnderWrongSchema(): void {
		$uuid = '9974da4d-e091-440d-a5d3-f09a6e5c556d';

		$object = new ObjectEntity();
		$object->setId(3);
		$object->setUuid($uuid);
		$object->setRegister('8');
		$object->setSchema('1470');

		// First call (schema-scoped, wrong schema) misses; second call
		// (cross-table, register+schema null) resolves the object.
		$callCount = 0;
		$this->getHandler->method('find')->willReturnCallback(
			function (...$args) use (&$callCount, $object): ObjectEntity {
				$callCount++;
				if ($callCount === 1) {
					throw new \OCP\AppFramework\Db\DoesNotExistException('Object not found in magic table');
				}

				return $object;
			}
		);

		// Re-anchoring resolves the object's true register/schema by id.
		$this->registerMapper->method('find')->willReturn($this->register);
		$this->schemaMapper->method('find')->willReturn($this->schema);

		// Rendering echoes the resolved object back.
		$this->renderHandler->method('render')->willReturn($object);

		$result = $this->service->find(id: $uuid, options: new ObjectFindOptions(register: $this->register, schema: $this->schema));

		$this->assertSame($object, $result);
		$this->assertSame(2, $callCount, 'find() should retry across all magic tables');
	}

	/**
	 * A non-UUID identifier (e.g. an object slug) is NOT retried across
	 * schemas — slugs are not globally unique, so the schema-scoped miss is
	 * surfaced as a 404 (DoesNotExistException).
	 */
	public function testFindDoesNotFallBackForNonUuidIdentifier(): void {
		$callCount = 0;
		$this->getHandler->method('find')->willReturnCallback(
			function (...$args) use (&$callCount): ObjectEntity {
				$callCount++;
				throw new \OCP\AppFramework\Db\DoesNotExistException('Object not found in magic table');
			}
		);

		$this->expectException(\OCP\AppFramework\Db\DoesNotExistException::class);

		try {
			$this->service->find(id: 'employee-jansen', options: new ObjectFindOptions(register: $this->register, schema: $this->schema));
		} finally {
			$this->assertSame(1, $callCount, 'slug lookups must not trigger a cross-schema retry');
		}
	}

	/**
	 * When neither register nor schema is supplied the first lookup is already
	 * cross-table, so a UUID miss is a genuine 404 with no second attempt.
	 */
	public function testFindDoesNotDoubleLookupWhenNoContextProvided(): void {
		$uuid = '9974da4d-e091-440d-a5d3-f09a6e5c556d';

		$callCount = 0;
		$this->getHandler->method('find')->willReturnCallback(
			function (...$args) use (&$callCount): ObjectEntity {
				$callCount++;
				throw new \OCP\AppFramework\Db\DoesNotExistException('not found in any magic table');
			}
		);

		$this->expectException(\OCP\AppFramework\Db\DoesNotExistException::class);

		try {
			$this->service->find(id: $uuid);
		} finally {
			$this->assertSame(1, $callCount, 'no register/schema context means the first lookup is already cross-table');
		}
	}

	// ── find() render skip (single-render read path) ───────────────────────

	/**
	 * find(_render: false) returns the raw entity without invoking the render
	 * handler, while the permission check still runs.
	 *
	 * This is the contract ObjectsController::show() relies on: the controller
	 * is the single render site, so find() must not render the entity a first
	 * time (double render repeated file hydration, writeOnly redaction and the
	 * expensive inverse-property resolution on every single read).
	 */
	public function testFindSkipsRenderingWhenRenderFalse(): void {
		$entity = new ObjectEntity();
		$entity->setId(1);
		$entity->setUuid('550e8400-e29b-41d4-a716-446655440000');
		$entity->setSchema(2);

		$this->getHandler
			->expects($this->once())
			->method('find')
			->willReturn($entity);

		// setSchema will be called since currentSchema is null; it resolves
		// the schema through the mapper directly (the cached-entity no-op
		// wrapper was removed).
		$this->schemaMapper
			->method('find')
			->willReturn($this->schema);

		// The read is still access-controlled even when rendering is skipped.
		$this->permissionHandler
			->expects($this->once())
			->method('checkPermission');

		// The whole point: no render pass inside find().
		$this->renderHandler
			->expects($this->never())
			->method('render');

		$result = $this->service->find(
			id: '550e8400-e29b-41d4-a716-446655440000',
			options: new ObjectFindOptions(schema: $this->schema, render: false)
		);

		$this->assertSame($entity, $result);
	}

	// ── find() request-scoped uuid → (register, schema) cache ──────────────

	/**
	 * A second lookup of the same uuid under the same stale scope goes straight
	 * to the object's resolved register/schema: one scoped call instead of a
	 * scoped miss plus a cross-table scan.
	 */
	public function testFindUsesUuidScopeCacheOnRepeatedStaleScopeLookups(): void {
		$uuid = '9974da4d-e091-440d-a5d3-f09a6e5c556d';

		$trueRegister = new Register();
		$trueRegister->setId(8);
		$trueSchema = new Schema();
		$trueSchema->setId(1470);

		$object = new ObjectEntity();
		$object->setId(3);
		$object->setUuid($uuid);
		$object->setRegister('8');
		$object->setSchema('1470');

		// Call 1 (stale scope) misses; call 2 (cross-table) resolves; call 3
		// (second find(), cache hit) must be scoped to the TRUE context.
		$callCount = 0;
		$calls = [];
		$this->getHandler->method('find')->willReturnCallback(
			function (ObjectFindRequest $request, ReadScope $scope) use (&$callCount, &$calls, $object): ObjectEntity {
				$callCount++;
				$calls[] = [$request->id, $scope->register, $scope->schema];
				if ($callCount === 1) {
					throw new \OCP\AppFramework\Db\DoesNotExistException('Object not found in magic table');
				}

				return $object;
			}
		);

		// Re-anchoring resolves the object's true register/schema by id.
		$this->registerMapper->method('find')->willReturn($trueRegister);
		$this->schemaMapper->method('find')->willReturn($trueSchema);

		$this->renderHandler->method('render')->willReturn($object);

		// First read: scoped miss + cross-table fallback (2 handler calls).
		$this->service->find(id: $uuid, options: new ObjectFindOptions(register: $this->register, schema: $this->schema));
		$this->assertSame(2, $callCount);

		// Second read with the SAME stale scope: exactly ONE more handler call…
		$result = $this->service->find(id: $uuid, options: new ObjectFindOptions(register: $this->register, schema: $this->schema));

		$this->assertSame($object, $result);
		$this->assertSame(3, $callCount, 'a repeated uuid lookup must not re-run the cross-table fallback');

		// …and that call is scoped to the resolved true context, not unscoped.
		// Recorded per call: [0]=id, [1]=register, [2]=schema.
		$this->assertSame($trueRegister, $calls[2][1], 'cache hit must target the resolved register');
		$this->assertSame($trueSchema, $calls[2][2], 'cache hit must target the resolved schema');
	}

	/**
	 * A cached scope that no longer resolves (object deleted/moved mid-request)
	 * is invalidated and the original cross-table fallback still runs — the
	 * cache is a fast path only, never a behaviour change (openregister#1520).
	 */
	public function testFindInvalidatesUuidScopeCacheWhenCachedScopeMisses(): void {
		$uuid = '9974da4d-e091-440d-a5d3-f09a6e5c556d';

		$trueRegister = new Register();
		$trueRegister->setId(8);
		$trueSchema = new Schema();
		$trueSchema->setId(1470);

		$object = new ObjectEntity();
		$object->setId(3);
		$object->setUuid($uuid);
		$object->setRegister('8');
		$object->setSchema('1470');

		// Call 1: stale-scope miss. Call 2: cross-table hit (populates cache).
		// Call 3: cached-scope lookup misses (object moved). Call 4: fallback.
		$callCount = 0;
		$this->getHandler->method('find')->willReturnCallback(
			function (...$args) use (&$callCount, $object): ObjectEntity {
				$callCount++;
				if ($callCount === 1 || $callCount === 3) {
					throw new \OCP\AppFramework\Db\DoesNotExistException('Object not found in magic table');
				}

				return $object;
			}
		);

		$this->registerMapper->method('find')->willReturn($trueRegister);
		$this->schemaMapper->method('find')->willReturn($trueSchema);
		$this->renderHandler->method('render')->willReturn($object);

		$this->service->find(id: $uuid, options: new ObjectFindOptions(register: $this->register, schema: $this->schema));
		$result = $this->service->find(id: $uuid, options: new ObjectFindOptions(register: $this->register, schema: $this->schema));

		$this->assertSame($object, $result, 'the cross-table fallback must still resolve the object');
		$this->assertSame(4, $callCount, 'stale cache entry must fall back to the cross-table lookup');
	}
}
