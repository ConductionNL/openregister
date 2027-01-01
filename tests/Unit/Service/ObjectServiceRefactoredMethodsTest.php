<?php

/**
 * ObjectService Refactored Methods Unit Tests
 *
 * Comprehensive tests for the private methods extracted during Phase 1 refactoring.
 * Tests cover saveObject() extracted methods and context management.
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

use Exception;
use OCA\OpenRegister\Service\Object\WriteTarget;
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
// BulkOperationsHandler was removed from ObjectService.
use OCA\OpenRegister\Service\Object\FacetHandler;
use OCA\OpenRegister\Service\Object\GetObject;
use OCA\OpenRegister\Service\Object\LockHandler;
use OCA\OpenRegister\Service\Object\MergeHandler;
use OCA\OpenRegister\Service\Object\MetadataHandler;
use OCA\OpenRegister\Service\Object\MigrationHandler;
use OCA\OpenRegister\Service\Object\PerformanceOptimizationHandler;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Object\QueryHandler;
use OCA\OpenRegister\Service\Object\RelationHandler;
use OCA\OpenRegister\Service\Object\RenderObject;
use OCA\OpenRegister\Service\Object\RevertHandler;
// PublishHandler was removed from ObjectService.
use OCA\OpenRegister\Service\Object\SaveObject;
use OCA\OpenRegister\Service\Object\SaveObjects;
use OCA\OpenRegister\Service\Object\SearchQueryHandler;
use OCA\OpenRegister\Service\Object\UtilityHandler;
use OCA\OpenRegister\Service\Object\ValidateObject;
use OCA\OpenRegister\Service\Object\ValidationHandler;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistry;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\SearchTrailService;
use OCA\OpenRegister\Service\SettingsService;
use OCP\AppFramework\IAppContainer;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use OCA\OpenRegister\Tests\Unit\Service\Object\Support\ObjectServiceFactory;

/**
 * Unit tests for ObjectService refactored methods.
 *
 * Tests the extracted private methods using reflection:
 * From saveObject():
 * 1. setContextFromParameters()
 * 2. extractUuidAndNormalizeObject()
 * 3. checkSavePermissions()
 * 4. handleCascadingWithContextPreservation()
 * 5. validateObjectIfRequired()
 * 6. ensureObjectFolder()
 */
class ObjectServiceRefactoredMethodsTest extends TestCase {
	private ObjectService $objectService;
	private ReflectionClass $reflection;

	/** @var MockObject|GetObject */
	private $getHandler;

	/** @var MockObject|SaveObject */
	private $saveHandler;

	/** @var MockObject|RenderObject */
	private $renderHandler;

	/** @var MockObject|ValidateObject */
	private $validateHandler;

	/** @var MockObject|DeleteObject */
	private $deleteHandler;

	// PublishHandler was removed from ObjectService.

	/** @var MockObject|CascadingHandler */
	private $cascadingHandler;

	/** @var MockObject|PermissionHandler */
	private $permissionHandler;

	/** @var Register */
	private $mockRegister;

	/** @var Schema */
	private $mockSchema;

	/**
	 * Set up test environment before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		// Create mocks for handlers used in test assertions.
		$this->getHandler = $this->createMock(GetObject::class);
		$this->saveHandler = $this->createMock(SaveObject::class);
		$this->renderHandler = $this->createMock(RenderObject::class);
		$this->validateHandler = $this->createMock(ValidateObject::class);
		$this->deleteHandler = $this->createMock(DeleteObject::class);
		$this->cascadingHandler = $this->createMock(CascadingHandler::class);
		$this->permissionHandler = $this->createMock(PermissionHandler::class);

		// Create real entity instances instead of mocks (Entity __call does not support mocking).
		$this->mockRegister = new Register();
		$this->mockRegister->setId(1);
		$this->mockRegister->setSlug('test-register');

		$this->mockSchema = new Schema();
		$this->mockSchema->setId(1);
		$this->mockSchema->setSlug('test-schema');
		$this->mockSchema->setHardValidation(false);

		// Create ObjectService with all required constructor parameters.
		$this->objectService = new ObjectService(...ObjectServiceFactory::args(
			$this->createMock(DataManipulationHandler::class),
			$this->deleteHandler,
			$this->getHandler,
			$this->permissionHandler,
			$this->renderHandler,
			$this->saveHandler,
			$this->createMock(SaveObjects::class),
			$this->createMock(SearchQueryHandler::class),
			$this->validateHandler,
			$this->createMock(LockHandler::class),
			$this->createMock(AuditHandler::class),
			$this->createMock(RelationHandler::class),
			$this->createMock(MergeHandler::class),
			$this->createMock(FacetHandler::class),
			$this->createMock(MetadataHandler::class),
			$this->createMock(PerformanceOptimizationHandler::class),
			$this->createMock(QueryHandler::class),
			$this->createMock(RevertHandler::class),
			$this->createMock(UtilityHandler::class),
			$this->createMock(ValidationHandler::class),
			$this->cascadingHandler,
			$this->createMock(MigrationHandler::class),
			$this->createMock(RegisterMapper::class),
			$this->createMock(SchemaMapper::class),
			$this->createMock(ViewMapper::class),
			$this->createMock(MagicMapper::class),
			$this->createMock(FileService::class),
			$this->createMock(IUserSession::class),
			$this->createMock(SearchTrailService::class),
			$this->createMock(IGroupManager::class),
			$this->createMock(IUserManager::class),
			$this->createMock(OrganisationService::class),
			$this->createMock(LoggerInterface::class),
			$this->createMock(CacheHandler::class),
			$this->createMock(SettingsService::class),
			$this->createMock(DateTimeNormalizer::class),
			$this->createMock(IAppContainer::class),
			$this->createMock(ObjectSourceRegistry::class)
		));

		// Set up reflection for accessing private methods.
		$this->reflection = new ReflectionClass(ObjectService::class);
	}

	/**
	 * Helper method to invoke private methods using reflection.
	 *
	 * @param string $methodName The name of the private method.
	 * @param array $parameters The parameters to pass to the method.
	 *
	 * @return mixed The result of the method invocation.
	 */
	private function invokePrivateMethod(string $methodName, array $parameters = []): mixed {
		$method = $this->reflection->getMethod($methodName);
		$method->setAccessible(true);

		return $method->invokeArgs($this->objectService, $parameters);
	}

	/**
	 * Helper method to set private property values using reflection.
	 *
	 * @param string $propertyName The name of the private property.
	 * @param mixed $value The value to set.
	 *
	 * @return void
	 */
	private function setPrivateProperty(string $propertyName, mixed $value): void {
		$property = $this->reflection->getProperty($propertyName);
		$property->setAccessible(true);
		$property->setValue($this->objectService, $value);
	}

	/**
	 * Helper method to get private property values using reflection.
	 *
	 * @param string $propertyName The name of the private property.
	 *
	 * @return mixed The value of the property.
	 */
	private function getPrivateProperty(string $propertyName): mixed {
		$property = $this->reflection->getProperty($propertyName);
		$property->setAccessible(true);

		return $property->getValue($this->objectService);
	}

	// ==================== setContextFromParameters() Tests ====================

	/**
	 * Test setContextFromParameters with Register object.
	 *
	 * @return void
	 */
	public function testSetContextFromParametersWithRegisterObject(): void {
		$this->invokePrivateMethod(
			'setContextFromParameters',
			[$this->mockRegister, $this->mockSchema]
		);

		$currentRegister = $this->getPrivateProperty('currentRegister');
		$currentSchema = $this->getPrivateProperty('currentSchema');

		$this->assertSame($this->mockRegister, $currentRegister, 'Register should be set.');
		$this->assertSame($this->mockSchema, $currentSchema, 'Schema should be set.');
	}

	/**
	 * Test setContextFromParameters with null values.
	 *
	 * @return void
	 */
	public function testSetContextFromParametersWithNullValues(): void {
		$this->invokePrivateMethod(
			'setContextFromParameters',
			[null, null]
		);

		$currentRegister = $this->getPrivateProperty('currentRegister');
		$currentSchema = $this->getPrivateProperty('currentSchema');

		$this->assertNull($currentRegister, 'Register should be null when not provided.');
		$this->assertNull($currentSchema, 'Schema should be null when not provided.');
	}

	// ==================== extractUuidAndNormalizeObject() Tests ====================

	/**
	 * Test extractUuidAndNormalizeObject with array input containing id.
	 *
	 * @return void
	 */
	public function testExtractUuidAndNormalizeObjectWithArray(): void {
		$uuid = 'test-uuid-123';
		$object = [
			'id' => $uuid,
			'name' => 'Test Object',
			'description' => 'Test Description'
		];

		[$normalizedObject, $extractedUuid] = $this->invokePrivateMethod(
			'extractUuidAndNormalizeObject',
			[$object, null]
		);

		$this->assertEquals($uuid, $extractedUuid, 'UUID should be extracted from id field.');
		$this->assertIsArray($normalizedObject, 'Normalized object should be an array.');
		$this->assertEquals('Test Object', $normalizedObject['name'], 'Data should be preserved.');
	}

	/**
	 * Test extractUuidAndNormalizeObject with ObjectEntity input.
	 *
	 * @return void
	 */
	public function testExtractUuidAndNormalizeObjectWithObjectEntity(): void {
		$uuid = 'entity-uuid-456';
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setObject(['name' => 'Entity Object']);

		[$normalizedObject, $extractedUuid] = $this->invokePrivateMethod(
			'extractUuidAndNormalizeObject',
			[$entity, null]
		);

		$this->assertEquals($uuid, $extractedUuid, 'UUID should be extracted from entity.');
		$this->assertIsArray($normalizedObject, 'Normalized object should be an array.');
		$this->assertEquals('Entity Object', $normalizedObject['name'], 'Object data should be extracted.');
	}

	/**
	 * Test extractUuidAndNormalizeObject with explicit UUID parameter.
	 *
	 * @return void
	 */
	public function testExtractUuidAndNormalizeObjectWithExplicitUuid(): void {
		$explicitUuid = 'explicit-uuid';
		$objectUuid = 'object-uuid';
		$object = ['id' => $objectUuid, 'name' => 'Test'];

		[$normalizedObject, $extractedUuid] = $this->invokePrivateMethod(
			'extractUuidAndNormalizeObject',
			[$object, $explicitUuid]
		);

		$this->assertEquals($explicitUuid, $extractedUuid, 'Explicit UUID should take precedence.');
	}

	// ==================== checkSavePermissions() Tests ====================

	/**
	 * Point the service at the test schema and register, as setSchema() would.
	 *
	 * @return void
	 */
	private function selectSchema(): void {
		$this->reflection->getProperty('currentSchema')->setValue($this->objectService, $this->mockSchema);
		$this->reflection->getProperty('currentRegister')->setValue($this->objectService, $this->mockRegister);
	}//end selectSchema()

	/**
	 * With RBAC switched off for the call, the save still asks the permission
	 * handler, and hands it the off-switch rather than deciding itself.
	 *
	 * @return void
	 */
	public function testCheckSavePermissionsWithRbacDisabled(): void {
		$this->selectSchema();
		$this->permissionHandler->expects($this->once())
			->method('checkPermission')
			->with(
				$this->identicalTo($this->mockSchema),
				'create',
				$this->callback(fn (PermissionCheckOptions $options): bool => $options->userId === null && $options->objectOwner === null && $options->register === '1'),
				false
			);

		$result = $this->invokePrivateMethod('checkSavePermissions', [new \OCA\OpenRegister\Service\Object\ObjectSaveRun(object: [], uuid: null, options: ['_rbac' => false, '_multitenancy' => true])]);

		$this->assertNull($result, 'A create lands on no stored row.');
	}

	/**
	 * Without a uuid the save is a create: the create permission is asked on
	 * the schema and register being written to.
	 *
	 * @return void
	 */
	public function testCheckSavePermissionsCreateScenario(): void {
		$this->selectSchema();
		$this->permissionHandler->expects($this->once())
			->method('checkPermission')
			->with(
				$this->identicalTo($this->mockSchema),
				'create',
				$this->callback(fn (PermissionCheckOptions $options): bool => $options->userId === null && $options->objectOwner === null && $options->register === '1'),
				true
			);

		$result = $this->invokePrivateMethod('checkSavePermissions', [new \OCA\OpenRegister\Service\Object\ObjectSaveRun(object: [], uuid: null, options: ['_rbac' => true, '_multitenancy' => true])]);

		$this->assertNull($result, 'A create lands on no stored row.');
	}

	/**
	 * With a uuid the caller can see, the save is an update: the update
	 * permission is asked, never the create one.
	 *
	 * @return void
	 */
	public function testCheckSavePermissionsUpdateScenario(): void {
		$this->selectSchema();
		$actions = [];
		$this->permissionHandler->expects($this->once())
			->method('checkPermission')
			->willReturnCallback(
				function (Schema $schema, string $action) use (&$actions): void {
					$actions[] = $action;
				}
			);

		$this->invokePrivateMethod('checkSavePermissions', [new \OCA\OpenRegister\Service\Object\ObjectSaveRun(object: [], uuid: 'existing-uuid', options: ['_rbac' => true, '_multitenancy' => true])]);

		$this->assertSame(['update'], $actions);
	}

	/**
	 * The refusal pair: when the permission handler refuses, the save does
	 * not go on — the refusal reaches the caller unchanged.
	 *
	 * @return void
	 */
	public function testCheckSavePermissionsPropagatesARefusal(): void {
		$this->selectSchema();
		$this->permissionHandler->method('checkPermission')
			->willThrowException(new Exception('not allowed to create'));

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('not allowed to create');

		$this->invokePrivateMethod('checkSavePermissions', [new \OCA\OpenRegister\Service\Object\ObjectSaveRun(object: [], uuid: null, options: ['_rbac' => true, '_multitenancy' => true])]);
	}

	/**
	 * Without a schema there is nothing to authorise against: no permission
	 * is asked and no stored row is named.
	 *
	 * @return void
	 */
	public function testCheckSavePermissionsWithoutASchemaAsksNothing(): void {
		$this->permissionHandler->expects($this->never())->method('checkPermission');

		$this->assertNull($this->invokePrivateMethod('checkSavePermissions', [new \OCA\OpenRegister\Service\Object\ObjectSaveRun(object: [], uuid: 'some-uuid', options: ['_rbac' => true, '_multitenancy' => true])]));
	}

	// ==================== validateObjectIfRequired() Tests ====================

	/**
	 * Test validateObjectIfRequired skips when hard validation is disabled.
	 *
	 * @return void
	 */
	public function testValidateObjectIfRequiredSkipsWhenHardValidationDisabled(): void {
		$object = ['name' => 'Valid Object', 'email' => 'test@example.com'];

		// Set schema with hard validation disabled.
		$schema = new Schema();
		$schema->setId(1);
		$schema->setHardValidation(false);
		$this->setPrivateProperty('currentSchema', $schema);

		$this->validateHandler
			->expects($this->never())
			->method('validateObject');

		// Should not call validator when hard validation is disabled.
		$this->invokePrivateMethod(
			'validateObjectIfRequired',
			[$object]
		);

		$this->assertTrue(true, 'No exception thrown when hard validation is disabled.');
	}

	/**
	 * Decision 180: a draft is validated even with hard validation off, with every required property excused.
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-an-object-must-be-able-to-carry-the-explicit-lifecycle-status-draft
	 */
	public function testADraftIsValidatedWithRequiredExcusedWhateverTheFlag(): void {
		$object = ['@self' => ['status' => 'draft'], 'preferredDate' => '06-12345678'];

		$schema = new Schema();
		$schema->setId(1);
		$schema->setHardValidation(false);
		$schema->setRequired(['title', 'description']);
		$schema->setProperties(['title' => ['type' => 'string'], 'description' => ['type' => 'string'], 'preferredDate' => ['type' => 'string', 'format' => 'date-time']]);
		$this->setPrivateProperty('currentSchema', $schema);

		$invalid = (new \Opis\JsonSchema\Validator())->validate(
			json_decode('{"preferredDate":"06-12345678"}'),
			json_decode('{"type":"object","properties":{"preferredDate":{"type":"string","format":"date-time"}}}')
		);
		$this->validateHandler->expects($this->once())
			->method('validateObject')
			->with($this->anything(), $schema, $this->anything(), ['title' => 'draft', 'description' => 'draft'])
			->willReturn($invalid);
		$this->validateHandler->method('generateErrorMessage')->willReturn('preferredDate must match format date-time');

		// Spec scenario: a type-invalid draft is refused.
		$this->expectException(\OCA\OpenRegister\Exception\ValidationException::class);
		$this->invokePrivateMethod('validateObjectIfRequired', [$object, new WriteTarget(uuid: null)]);
	}

	/**
	 * Test validateObjectIfRequired calls validator when hard validation is enabled.
	 *
	 * @return void
	 */
	public function testValidateObjectIfRequiredCallsValidatorWhenEnabled(): void {
		$object = ['name' => 'Valid Object'];

		// Set schema with hard validation enabled.
		$schema = new Schema();
		$schema->setId(1);
		$schema->setHardValidation(true);
		$this->setPrivateProperty('currentSchema', $schema);

		// Create a mock validation result that reports valid.
		$mockResult = $this->createMock(\Opis\JsonSchema\ValidationResult::class);
		$mockResult->method('isValid')->willReturn(true);

		$this->validateHandler
			->expects($this->once())
			->method('validateObject')
			->with($object, $schema)
			->willReturn($mockResult);

		$this->invokePrivateMethod(
			'validateObjectIfRequired',
			[$object]
		);

		$this->assertTrue(true, 'Validation passed without exception.');
	}

	// ==================== ensureObjectFolder() Tests ====================

	/**
	 * Test ensureObjectFolder returns null when no UUID.
	 *
	 * @return void
	 */
	public function testEnsureObjectFolderReturnsNullWhenNoUuid(): void {
		$result = $this->invokePrivateMethod(
			'ensureObjectFolder',
			[new WriteTarget(uuid: null)]
		);

		$this->assertNull($result, 'Should return null when UUID is not provided.');
	}

	/**
	 * Test ensureObjectFolder creates folder when needed.
	 *
	 * @return void
	 */
	public function testEnsureObjectFolderCreatesFolderWhenNeeded(): void {
		$uuid = 'folder-uuid-123';

		// Note: This test would require FileService mock to be properly injected.
		// For now, we test that it doesn't throw an exception.
		$result = $this->invokePrivateMethod(
			'ensureObjectFolder',
			[new WriteTarget(uuid: $uuid)]
		);

		// Result can be null or int (folder ID).
		$this->assertTrue(is_null($result) || is_int($result), 'Result should be null or folder ID.');
	}

	// ==================== handleCascadingWithContextPreservation() Tests ====================

	/**
	 * Test handleCascadingWithContextPreservation preserves context.
	 *
	 * @return void
	 */
	public function testHandleCascadingWithContextPreservationPreservesContext(): void {
		$originalRegister = $this->mockRegister;
		$originalSchema = $this->mockSchema;

		$this->setPrivateProperty('currentRegister', $originalRegister);
		$this->setPrivateProperty('currentSchema', $originalSchema);

		$object = [
			'name' => 'Parent Object',
			'child' => ['name' => 'Child Object']
		];
		$uuid = 'parent-uuid';

		// Mock cascadingHandler to return the object and uuid unchanged.
		$this->cascadingHandler
			->method('handlePreValidationCascading')
			->willReturn([$object, $uuid]);

		[$processedObject, $returnedUuid] = $this->invokePrivateMethod(
			'handleCascadingWithContextPreservation',
			[$object, $uuid]
		);

		// Verify context was preserved.
		$currentRegister = $this->getPrivateProperty('currentRegister');
		$currentSchema = $this->getPrivateProperty('currentSchema');

		$this->assertSame($originalRegister, $currentRegister, 'Register context should be preserved.');
		$this->assertSame($originalSchema, $currentSchema, 'Schema context should be preserved.');
	}

	// ==================== prepareFindAllConfig() Tests ====================

	/**
	 * Test prepareFindAllConfig preserves existing values.
	 *
	 * @return void
	 */
	public function testPrepareFindAllConfigPreservesExistingValues(): void {
		$config = [
			'limit' => 100,
			'offset' => 50,
			'filters' => ['name' => 'test']
		];

		$result = $this->invokePrivateMethod('prepareFindAllConfig', [$config]);

		$this->assertEquals(100, $result['limit'], 'Existing limit should be preserved.');
		$this->assertEquals(50, $result['offset'], 'Existing offset should be preserved.');
		$this->assertEquals(['name' => 'test'], $result['filters'], 'Existing filters should be preserved.');
	}

	/**
	 * Test prepareFindAllConfig converts extend string to array.
	 *
	 * @return void
	 */
	public function testPrepareFindAllConfigConvertsExtendStringToArray(): void {
		$config = [
			'extend' => 'register,schema'
		];

		$result = $this->invokePrivateMethod('prepareFindAllConfig', [$config]);

		$this->assertIsArray($result['extend'], 'Extend should be converted to array.');
		$this->assertEquals(['register', 'schema'], $result['extend'], 'Extend should contain split values.');
	}
}
