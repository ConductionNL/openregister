<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Tests\Unit\Controller\Support\DeletedControllerFactory;
use OCA\OpenRegister\Controller\DeletedController;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Deletion\DeletedObjectAuthorizer;
use OCA\OpenRegister\Service\Rbac\CallerContext;
use OCA\OpenRegister\Service\Deletion\DeletionServiceBundle;
use OCA\OpenRegister\Service\Deletion\DestructionServices;
use OCA\OpenRegister\Service\Deletion\DeletionWindowService;
use OCA\OpenRegister\Service\Deletion\DestroyRightService;
use OCA\OpenRegister\Service\Deletion\DestructionRecorder;
use OCA\OpenRegister\Service\Deletion\DestructionScopeService;
use OCA\OpenRegister\Service\Deletion\RetentionClockService;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Gap tests for DeletedController covering uncovered branches.
 */
class DeletedControllerGapTest extends TestCase {
	private DeletedController $controller;
	private IRequest&MockObject $request;
	private MagicMapper&MockObject $objectMapper;
	private RegisterMapper&MockObject $registerMapper;
	private SchemaMapper&MockObject $schemaMapper;
	private IUserSession&MockObject $userSession;
	private IGroupManager&MockObject $groupManager;
	private PermissionHandler&MockObject $permissionHandler;

	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(IRequest::class);
		$this->objectMapper = $this->createMock(MagicMapper::class);
		// The trash list reads its page and total in one walk; here that walk answers what this test's
		// list and count stubs answer, so their expectations still describe the one walk.
		$this->objectMapper->method('findDeletedPageAcrossAllMagicTables')->willReturnCallback(
			fn (ListQuery $page, array $access = [], $filter = null): array => [
				'objects' => $this->objectMapper->findDeletedAcross($page, ($access['rbac'] ?? true), ($access['multitenancy'] ?? true), $filter),
				'total'   => $this->objectMapper->countDeletedAcrossAllMagicTables(($access['rbac'] ?? true), ($access['multitenancy'] ?? true), $filter),
			]
		);
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->permissionHandler = $this->createMock(PermissionHandler::class);

		$deletion = new DeletionServiceBundle(
			$this->createMock(DeletionWindowService::class),
			$this->createMock(DestroyRightService::class),
			$this->createMock(RetentionClockService::class),
			new DestructionServices($this->createMock(DestructionScopeService::class), $this->createMock(DestructionRecorder::class), $this->createMock(\OCA\OpenRegister\Service\Deletion\DestroyRightService::class), $this->createMock(\OCA\OpenRegister\Service\Deletion\RetentionClockService::class)),
		);

		$authorizer = new DeletedObjectAuthorizer(
			$this->schemaMapper,
			new CallerContext($this->userSession, $this->groupManager),
			$this->permissionHandler,
		);

		$this->controller = DeletedControllerFactory::create(
			$this->request,
			$this->objectMapper,
			$this->registerMapper,
			$this->userSession,
			$this->createMock(AuditTrailMapper::class),
			$deletion,
			$authorizer,
			$this->createMock(\OCA\OpenRegister\Service\Object\RenderObject::class)
		);

		// index()/statistics() now scan magic tables directly (BUG-1 fix).
		// PHPUnit auto-returns [] / 0 for the array/int return types, so most
		// param-branch tests need no explicit stub; tests asserting a specific
		// total override countDeletedAcrossAllMagicTables individually.
	}

	/**
	 * Helper: stub the user session as an admin so RBAC gates pass.
	 */
	private function stubAdminUser(string $userId = 'admin'): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($userId);
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('isAdmin')->with($userId)->willReturn(true);
	}

	/**
	 * Test index with admin user (covers isCurrentUserAdmin=true, multitenancy=false).
	 */
	public function testIndexWithAdminUser(): void {
		$this->request->method('getParams')->willReturn([]);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$this->userSession->method('getUser')->willReturn($user);

		// OC::$server->getGroupManager() is used in isCurrentUserAdmin.
		// We can't easily mock that, so this test covers the user !== null branch.
		// The actual admin check goes through OC::$server which is available in the container.
		$result = $this->controller->index();
		$this->assertEquals(200, $result->getStatus());
	}

	/**
	 * Test index with explicit offset param (covers offset !== null branch).
	 */
	public function testIndexWithExplicitOffset(): void {
		$this->request->method('getParams')->willReturn([
			'offset' => '10',
		]);
		$this->userSession->method('getUser')->willReturn(null);

		$result = $this->controller->index();
		$this->assertEquals(200, $result->getStatus());
		$data = $result->getData();
		$this->assertEquals(10, $data['offset']);
	}

	/**
	 * Test index with _offset param (covers _offset branch).
	 */
	public function testIndexWithUnderscoreOffset(): void {
		$this->request->method('getParams')->willReturn([
			'_offset' => '5',
		]);
		$this->userSession->method('getUser')->willReturn(null);

		$result = $this->controller->index();
		$this->assertEquals(200, $result->getStatus());
		$data = $result->getData();
		$this->assertEquals(5, $data['offset']);
	}

	/**
	 * Test index with sort and order params (covers sort branch).
	 */
	public function testIndexWithSortParams(): void {
		$this->request->method('getParams')->willReturn([
			'sort' => 'name',
			'order' => 'ASC',
		]);
		$this->userSession->method('getUser')->willReturn(null);

		$result = $this->controller->index();
		$this->assertEquals(200, $result->getStatus());
	}

	/**
	 * Test index with _sort param (covers _sort branch).
	 */
	public function testIndexWithUnderscoreSortParams(): void {
		$this->request->method('getParams')->willReturn([
			'_sort' => 'created',
			'_order' => 'DESC',
		]);
		$this->userSession->method('getUser')->willReturn(null);

		$result = $this->controller->index();
		$this->assertEquals(200, $result->getStatus());
	}

	/**
	 * Test index with search param (covers search branch).
	 */
	public function testIndexWithSearchParam(): void {
		$this->request->method('getParams')->willReturn([
			'search' => 'test search',
		]);
		$this->userSession->method('getUser')->willReturn(null);

		$result = $this->controller->index();
		$this->assertEquals(200, $result->getStatus());
	}

	/**
	 * Test index with _search param (covers _search branch).
	 */
	public function testIndexWithUnderscoreSearchParam(): void {
		$this->request->method('getParams')->willReturn([
			'_search' => 'another search',
		]);
		$this->userSession->method('getUser')->willReturn(null);

		$result = $this->controller->index();
		$this->assertEquals(200, $result->getStatus());
	}

	/**
	 * Test index with custom filters (covers filter merge loop).
	 */
	public function testIndexWithCustomFilters(): void {
		$this->request->method('getParams')->willReturn([
			'status' => 'archived',
			'type' => 'document',
		]);
		$this->userSession->method('getUser')->willReturn(null);

		$this->objectMapper->method('countDeletedAcrossAllMagicTables')->willReturn(5);

		$result = $this->controller->index();
		$this->assertEquals(200, $result->getStatus());
		$data = $result->getData();
		$this->assertEquals(5, $data['total']);
	}

	/**
	 * Test index with page and no offset (covers page-to-offset calculation).
	 */
	public function testIndexWithPageCalculatesOffset(): void {
		$this->request->method('getParams')->willReturn([
			'page' => '3',
			'limit' => '10',
		]);
		$this->userSession->method('getUser')->willReturn(null);

		$result = $this->controller->index();
		$this->assertEquals(200, $result->getStatus());
		$data = $result->getData();
		// page 3, limit 10 => offset = (3-1)*10 = 20
		$this->assertEquals(20, $data['offset']);
		$this->assertEquals(3, $data['page']);
	}

	/**
	 * Test index with _page param (covers _page branch).
	 */
	public function testIndexWithUnderscorePageParam(): void {
		$this->request->method('getParams')->willReturn([
			'_page' => '2',
		]);
		$this->userSession->method('getUser')->willReturn(null);

		$result = $this->controller->index();
		$this->assertEquals(200, $result->getStatus());
		$data = $result->getData();
		$this->assertEquals(2, $data['page']);
	}

	/**
	 * Test index pages calculation with positive limit and total.
	 */
	public function testIndexPageCalculation(): void {
		$this->request->method('getParams')->willReturn([
			'limit' => '10',
		]);
		$this->userSession->method('getUser')->willReturn(null);

		$this->objectMapper->method('countDeletedAcrossAllMagicTables')->willReturn(25);

		$result = $this->controller->index();
		$this->assertEquals(200, $result->getStatus());
		$data = $result->getData();
		$this->assertEquals(3, $data['pages']); // ceil(25/10) = 3
	}

	/**
	 * Test restoreMultiple with mixed deleted and non-deleted objects.
	 */
	public function testRestoreMultipleWithMixedObjects(): void {
		$this->stubAdminUser();
		// Create one deleted and one non-deleted object
		$deletedObject = new ObjectEntity();
		$deletedObject->setDeleted(['deleted' => '2024-01-01']);
		$deletedObject->setUuid('uuid-1');
		$deletedObject->setSchema('10');

		$notDeletedObject = new ObjectEntity();
		// Never deleted. NOTE: `getDeleted()` answers `[]` here, not null — the
		// property's declared default, which the row hydrator never overwrites
		// for a live row. The controller therefore asks isSoftDeleted().
		$notDeletedObject->setUuid('uuid-2');
		$notDeletedObject->setSchema('10');

		$this->request->method('getParam')
			->willReturnMap([
				['ids', [], ['uuid-1', 'uuid-2', 'uuid-missing']],
			]);

		$this->objectMapper->method('findMultipleAcrossAllMagicTables')
			->willReturn([$this->slim(full: $deletedObject), $this->slim(full: $notDeletedObject)]);
		$this->objectMapper->method('find')->willReturnCallback(
			static fn (...$args): ObjectEntity => ['uuid-1' => $deletedObject, 'uuid-2' => $notDeletedObject][$args[0]]
		);
		$this->objectMapper->method('restoreObject')
			->willReturn($deletedObject);

		$result = $this->controller->restoreMultiple();

		$this->assertEquals(200, $result->getStatus());
		$data = $result->getData();
		$this->assertTrue($data['success']);
		// Only the genuinely soft-deleted object is restored. uuid-2 is live and
		// uuid-missing was never found, so both count as failed.
		$this->assertEquals(1, $data['restored']);
		$this->assertEquals(2, $data['failed']);
		$this->assertEquals(1, $data['notFound']);
		$this->assertStringContainsString('not found', $data['message']);
	}

	/**
	 * Test destroyMultiple with mixed deleted and non-deleted objects.
	 */
	public function testDestroyMultipleWithMixedObjects(): void {
		$this->stubAdminUser();
		$deletedObject = new ObjectEntity();
		$deletedObject->setDeleted(['deleted' => '2024-01-01']);
		$deletedObject->setUuid('uuid-1');
		$deletedObject->setSchema('10');

		$notDeletedObject = new ObjectEntity();
		$notDeletedObject->setUuid('uuid-2');
		$notDeletedObject->setSchema('10');

		$this->request->method('getParam')
			->willReturnMap([
				['ids', [], ['uuid-1', 'uuid-2', 'uuid-missing']],
			]);

		$this->objectMapper->method('findMultipleAcrossAllMagicTables')
			->willReturn([$this->slim(full: $deletedObject), $this->slim(full: $notDeletedObject)]);
		$this->objectMapper->method('find')->willReturnCallback(
			static fn (...$args): ObjectEntity => ['uuid-1' => $deletedObject, 'uuid-2' => $notDeletedObject][$args[0]]
		);

		$result = DeletedControllerFactory::destructionOf($this->controller)->destroyMultiple();

		$this->assertEquals(200, $result->getStatus());
		$data = $result->getData();
		$this->assertTrue($data['success']);
		// Only the genuinely soft-deleted object is purged. Purging uuid-2 would
		// have destroyed a LIVE record — the defect this endpoint shipped with.
		$this->assertEquals(1, $data['deleted']);
		$this->assertEquals(2, $data['failed']);
		$this->assertEquals(1, $data['notFound']);
		$this->assertStringContainsString('not found', $data['message']);
	}

	/**
	 * Test restoreMultiple when individual restore throws exception (covers inner catch).
	 */
	public function testRestoreMultipleInnerException(): void {
		$this->stubAdminUser();
		$deletedObject = new ObjectEntity();
		$deletedObject->setDeleted(['deleted' => '2024-01-01']);
		$deletedObject->setUuid('uuid-1');

		$this->request->method('getParam')
			->willReturnMap([
				['ids', [], ['uuid-1']],
			]);

		$this->objectMapper->method('findMultipleAcrossAllMagicTables')
			->willReturn([$deletedObject]);
		$this->objectMapper->method('restoreObject')
			->willThrowException(new \Exception('DB error'));

		$result = $this->controller->restoreMultiple();

		$this->assertEquals(200, $result->getStatus());
		$data = $result->getData();
		$this->assertTrue($data['success']);
		$this->assertEquals(0, $data['restored']);
		$this->assertEquals(1, $data['failed']);
	}

	/**
	 * Test destroyMultiple when individual delete throws exception (covers inner catch).
	 */
	public function testDestroyMultipleInnerException(): void {
		$this->stubAdminUser();
		$deletedObject = new ObjectEntity();
		$deletedObject->setDeleted(['deleted' => '2024-01-01']);
		$deletedObject->setUuid('uuid-1');

		$this->request->method('getParam')
			->willReturnMap([
				['ids', [], ['uuid-1']],
			]);

		$this->objectMapper->method('findMultipleAcrossAllMagicTables')
			->willReturn([$deletedObject]);
		$this->objectMapper->method('delete')
			->willThrowException(new \Exception('DB error'));

		$result = DeletedControllerFactory::destructionOf($this->controller)->destroyMultiple();

		$this->assertEquals(200, $result->getStatus());
		$data = $result->getData();
		$this->assertTrue($data['success']);
		$this->assertEquals(0, $data['deleted']);
		$this->assertEquals(1, $data['failed']);
	}

	/**
	 * Test restore with object having empty deleted array (covers === [] branch).
	 */
	public function testRestoreObjectWithEmptyDeletedArray(): void {
		// Restore is a write and now requires an authenticated caller.
		$this->stubAdminUser();
		$object = new ObjectEntity();
		// getDeleted returns [] for null (Entity __call behavior)
		$this->objectMapper->method('find')->willReturn($object);

		$result = $this->controller->restore('uuid-123');

		$this->assertEquals(400, $result->getStatus());
		$data = $result->getData();
		$this->assertStringContainsString('not deleted', $data['error']);
	}

	/**
	 * Test formatRestoreMessage with no notFound (covers notFound === 0 branch).
	 */
	public function testRestoreMultipleMessageWithNoNotFound(): void {
		$this->stubAdminUser();
		$deletedObject = new ObjectEntity();
		$deletedObject->setDeleted(['deleted' => '2024-01-01']);
		$deletedObject->setUuid('uuid-1');

		$this->request->method('getParam')
			->willReturnMap([
				['ids', [], ['uuid-1']],
			]);

		$this->objectMapper->method('findMultipleAcrossAllMagicTables')
			->willReturn([$deletedObject]);
		$this->objectMapper->method('restoreObject')
			->willReturn($deletedObject);

		$result = $this->controller->restoreMultiple();

		$this->assertEquals(200, $result->getStatus());
		$data = $result->getData();
		$this->assertStringNotContainsString('not found', $data['message']);
	}

	/**
	 * Test formatDeleteMessage with no notFound.
	 */
	public function testDestroyMultipleMessageWithNoNotFound(): void {
		$this->stubAdminUser();
		$deletedObject = new ObjectEntity();
		$deletedObject->setDeleted(['deleted' => '2024-01-01']);
		$deletedObject->setUuid('uuid-1');

		$this->request->method('getParam')
			->willReturnMap([
				['ids', [], ['uuid-1']],
			]);

		$this->objectMapper->method('findMultipleAcrossAllMagicTables')
			->willReturn([$deletedObject]);

		$result = DeletedControllerFactory::destructionOf($this->controller)->destroyMultiple();

		$this->assertEquals(200, $result->getStatus());
		$data = $result->getData();
		$this->assertStringNotContainsString('not found', $data['message']);
	}

	/**
	 * The row as the cross-table lookup answers it: uuid and schema, no deleted stamp.
	 *
	 * @param ObjectEntity $full The stored row.
	 *
	 * @return ObjectEntity
	 */
	private function slim(ObjectEntity $full): ObjectEntity {
		$slim = new ObjectEntity();
		$slim->setUuid($full->getUuid());
		$slim->setSchema($full->getSchema());

		return $slim;
	}

	/**
	 * A row that disappears between the bulk lookup and its full read counts as failed, and nothing is deleted.
	 */
	public function testDestroyMultipleCountsARowThatVanishedBeforeItsFullReadAsFailed(): void {
		$this->stubAdminUser();
		$slim = new ObjectEntity();
		$slim->setDeleted(['deleted' => '2024-01-01']);
		$slim->setUuid('uuid-1');

		$this->request->method('getParam')->willReturnMap([['ids', [], ['uuid-1']]]);
		$this->objectMapper->method('findMultipleAcrossAllMagicTables')->willReturn([$slim]);
		$this->objectMapper->method('find')->willThrowException(new \OCP\AppFramework\Db\DoesNotExistException('gone'));
		$this->objectMapper->expects($this->never())->method('delete');

		$data = DeletedControllerFactory::destructionOf($this->controller)->destroyMultiple()->getData();

		$this->assertSame([0, 1, 0], [$data['deleted'], $data['failed'], $data['notFound']]);
	}
}

