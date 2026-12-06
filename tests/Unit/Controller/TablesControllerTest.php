<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Tests\Unit\Controller\Support\TablesControllerFactory;
use Exception;
use OCA\OpenRegister\Controller\TablesController;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Unit tests for TablesController
 *
 * @package OCA\OpenRegister\Tests\Unit\Controller
 */
class TablesControllerTest extends TestCase {
	private TablesController $controller;
	private IRequest&MockObject $request;
	private MagicMapper&MockObject $magicMapper;
	private RegisterMapper&MockObject $registerMapper;
	private SchemaMapper&MockObject $schemaMapper;
	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(IRequest::class);
		$this->magicMapper = $this->createMock(MagicMapper::class);
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->controller = TablesControllerFactory::create(
			'openregister',
			$this->request,
			$this->magicMapper,
			$this->registerMapper,
			$this->schemaMapper,
			$this->logger,
			$this->userSessionFor('admin'),
			$this->groupManagerSaying(true)
		);
	}

	private function userSessionFor(string $uid): IUserSession {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		return $session;
	}

	private function groupManagerSaying(bool $isAdmin): IGroupManager {
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('isAdmin')->willReturn($isAdmin);
		return $groupManager;
	}

	public function testSyncAndSyncAllRefuseANonAdmin(): void {
		$controller = TablesControllerFactory::create(
			'openregister',
			$this->request,
			$this->magicMapper,
			$this->registerMapper,
			$this->schemaMapper,
			$this->logger,
			$this->userSessionFor('bob'),
			$this->groupManagerSaying(false)
		);
		$this->registerMapper->expects($this->never())->method('find');
		$this->registerMapper->expects($this->never())->method('findAll');
		$this->magicMapper->expects($this->never())->method('syncTableForRegisterSchema');

		$single = $controller->sync(1, 1);
		$all = $controller->syncAll();

		$this->assertSame(403, $single->getStatus());
		$this->assertSame(403, $all->getStatus());
		$this->assertFalse($single->getData()['success']);
		$this->assertFalse($all->getData()['success']);
	}

	public function testSyncAndSyncAllRefuseWithoutASignedInUser(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->expects($this->never())->method('isAdmin');
		$controller = TablesControllerFactory::create(
			'openregister',
			$this->request,
			$this->magicMapper,
			$this->registerMapper,
			$this->schemaMapper,
			$this->logger,
			$session,
			$groupManager
		);
		$this->registerMapper->expects($this->never())->method('find');
		$this->registerMapper->expects($this->never())->method('findAll');
		$this->magicMapper->expects($this->never())->method('syncTableForRegisterSchema');

		$single = $controller->sync(1, 1);
		$all = $controller->syncAll();

		$this->assertSame(403, $single->getStatus());
		$this->assertSame(403, $all->getStatus());
		$this->assertFalse($single->getData()['success']);
		$this->assertFalse($all->getData()['success']);
	}

	/**
	 * Stub the register-scoped schema lookup the controller now performs.
	 *
	 * `sync()`/`syncAll()` no longer resolve a schema ref with a global
	 * `find()`/`findBySlug()`: the register is the boundary, so the ref is matched
	 * only among the ids that register carries (SchemaMapper::findInIds()).
	 *
	 * @param Schema|null $schema The schema the scoped lookup should resolve to, or null for a miss.
	 *
	 * @return void
	 */
	private function stubScopedSchema(?Schema $schema): void {
		$this->schemaMapper->method('findInIds')->willReturn($schema);
	}//end stubScopedSchema()

	private function createRegister(int $id = 1, ?array $schemas = null): Register {
		$register = new Register();
		$ref = new \ReflectionClass($register);
		$prop = $ref->getProperty('id');
		$prop->setAccessible(true);
		$prop->setValue($register, $id);
		$register->setTitle('Test Register');
		if ($schemas !== null) {
			// Set schemas directly via Reflection to avoid the named-arg bug
			// in Register::setSchemas() -> parent::setSchemas(schemas: ...).
			$schemasProp = $ref->getProperty('schemas');
			$schemasProp->setAccessible(true);
			$schemasProp->setValue($register, $schemas);
		}
		return $register;
	}

	private function createSchema(int $id = 1): Schema {
		$schema = new Schema();
		$ref = new \ReflectionClass($schema);
		$prop = $ref->getProperty('id');
		$prop->setAccessible(true);
		$prop->setValue($schema, $id);
		$schema->setTitle('Test Schema');
		return $schema;
	}

	public function testSyncReturnsSuccessForNumericIds(): void {
		// The register must CARRY schema 1: the lookup is register-scoped now, so
		// a register with an empty schemas list can no longer resolve anything.
		$register = $this->createRegister(1, [1]);
		$schema = $this->createSchema();

		$this->registerMapper->method('find')->willReturn($register);
		$this->stubScopedSchema($schema);
		$this->magicMapper->method('syncTableForRegisterSchema')
			->willReturn([
				'metadataProperties' => 5,
				'regularProperties' => 10,
				'columnsAdded' => 2,
				'columnsAddedList' => ['col1', 'col2'],
				'columnsDropped' => 0,
				'columnsDroppedList' => [],
				'columnsDeRequired' => 0,
				'columnsDeRequiredList' => [],
				'columnsReRequired' => 0,
				'columnsReRequiredList' => [],
				'columnsUnchanged' => 13,
				'totalProperties' => 15,
			]);

		$result = $this->controller->sync(1, 1);

		$this->assertSame(200, $result->getStatus());
		$data = $result->getData();
		$this->assertTrue($data['success']);
		$this->assertSame('Magic table synchronized successfully', $data['message']);
	}

	public function testSyncReturns404WhenRegisterNotFound(): void {
		$this->registerMapper->method('find')
			->willThrowException(new \OCP\AppFramework\Db\DoesNotExistException('Register not found'));

		$result = $this->controller->sync(999, 1);

		// A typed failure answers through handleApiException() with its own status.
		$this->assertSame(404, $result->getStatus());
		$this->assertSame(['message' => 'Register not found', 'error' => 'does-not-exist'], $result->getData());
	}

	public function testSyncRefusesASlugTheRegisterDoesNotCarry(): void {
		// Previously a global `find()` miss surfaced as a generic 500 'Failed to
		// sync magic table'. A SLUG is now register-scoped, so one the register
		// does not carry is a 404 naming the register, the count of same-slug
		// schemas elsewhere, and the relink-schemas repair command — and a slug
		// that resolves ELSEWHERE on the instance no longer reshapes this
		// register's table. The boundary is deliberately slug-only: a numeric id
		// or uuid is unique by construction, so scoping it would protect nothing
		// and would refuse callers whose register carries a stale schemas list.
		$register = $this->createRegister(1, [1]);
		$this->registerMapper->method('find')->willReturn($register);
		$this->stubScopedSchema(null);
		$this->schemaMapper->method('countBySlug')->willReturn(3);
		$this->schemaMapper->expects($this->never())->method('find');
		$this->magicMapper->expects($this->never())->method('syncTableForRegisterSchema');

		$result = $this->controller->sync(1, 'timeEntry');

		$this->assertSame(404, $result->getStatus());
		$error = $result->getData()['error'];
		$this->assertStringContainsString('is not carried by', $error);
		$this->assertStringContainsString('occ openregister:registers:relink-schemas', $error);
	}

	public function testSyncReturns500OnException(): void {
		$this->registerMapper->method('find')
			->willThrowException(new Exception('DB error'));

		$result = $this->controller->sync(1, 1);

		// An untyped failure is a 500 naming the action; its message stays in the log.
		$this->assertSame(500, $result->getStatus());
		$this->assertSame(['error' => 'Failed to sync magic table'], $result->getData());
	}

	public function testSyncWithStringNumericIds(): void {
		// The register must CARRY schema 1: the lookup is register-scoped now, so
		// a register with an empty schemas list can no longer resolve anything.
		$register = $this->createRegister(1, [1]);
		$schema = $this->createSchema();

		$this->registerMapper->method('find')->willReturn($register);
		$this->stubScopedSchema($schema);
		$this->magicMapper->method('syncTableForRegisterSchema')
			->willReturn([]);

		// A numeric-string ref resolves through the same scoped lookup.
		$result = $this->controller->sync('1', '1');

		$this->assertSame(200, $result->getStatus());
	}

	public function testSyncAllReturnsResults(): void {
		$register = $this->createRegister(1, [1, 2]);

		$schema = $this->createSchema();

		$this->registerMapper->method('findAll')->willReturn([$register]);
		$this->schemaMapper->method('find')->willReturn($schema);
		$this->magicMapper->method('syncTableForRegisterSchema')
			->willReturn([]);

		$result = $this->controller->syncAll();

		$this->assertSame(200, $result->getStatus());
		$data = $result->getData();
		$this->assertArrayHasKey('synced', $data);
		$this->assertArrayHasKey('errors', $data);
		$this->assertArrayHasKey('totalSynced', $data);
	}

	public function testSyncAllHandsIndividualErrors(): void {
		$register = $this->createRegister(1, [1]);

		$this->registerMapper->method('findAll')->willReturn([$register]);
		$this->schemaMapper->method('find')
			->willThrowException(new Exception('Schema sync failed'));

		$result = $this->controller->syncAll();

		$this->assertSame(200, $result->getStatus());
		$data = $result->getData();
		$this->assertGreaterThan(0, $data['totalErrors']);
	}

	public function testSyncAllReturns500OnGlobalException(): void {
		$this->registerMapper->method('findAll')
			->willThrowException(new Exception('Global error'));

		$result = $this->controller->syncAll();

		$this->assertSame(500, $result->getStatus());
		$this->assertSame(['error' => 'Failed to sync magic tables'], $result->getData());
	}

	public function testSyncAllSkipsNonArraySchemas(): void {
		$register = $this->createRegister(1);

		$this->registerMapper->method('findAll')->willReturn([$register]);

		$result = $this->controller->syncAll();

		$this->assertSame(200, $result->getStatus());
		$data = $result->getData();
		$this->assertSame(0, $data['totalSynced']);
	}
}
