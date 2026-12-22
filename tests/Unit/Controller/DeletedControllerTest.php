<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Tests\Unit\Controller\Support\DeletedControllerFactory;
use OCA\OpenRegister\Controller\DeletedController;
use OCA\OpenRegister\Db\AuditTrailMapper;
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
use OCA\OpenRegister\Tests\Unit\Service\Object\PermissionAskArgs;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class DeletedControllerTest extends TestCase {
	private DeletedController $controller;

	/**
	 * The statistics controller, built from the same services.
	 *
	 * @var \OCA\OpenRegister\Controller\DeletedStatisticsController
	 */
	private \OCA\OpenRegister\Controller\DeletedStatisticsController $statisticsController;
	private IRequest&MockObject $request;
	private MagicMapper&MockObject $objectMapper;
	private RegisterMapper&MockObject $registerMapper;
	private SchemaMapper&MockObject $schemaMapper;
	private IUserSession&MockObject $userSession;
	private IGroupManager&MockObject $groupManager;
	private PermissionHandler&MockObject $permissionHandler;

	/**
	 * The controller's logger.
	 *
	 * @var \Psr\Log\LoggerInterface&\PHPUnit\Framework\MockObject\MockObject
	 */
	private \Psr\Log\LoggerInterface $logger;

	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(IRequest::class);
		$this->objectMapper = $this->createMock(MagicMapper::class);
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
			$this->createMock(\OCA\OpenRegister\Service\Object\RenderObject::class),
			$this->logger = $this->createMock(\Psr\Log\LoggerInterface::class)
		);
		$this->statisticsController = DeletedControllerFactory::createStatistics(
			$this->request,
			$this->objectMapper,
			$this->registerMapper,
			$this->userSession,
			$this->createMock(AuditTrailMapper::class),
			$deletion,
			$authorizer,
			$this->createMock(\OCA\OpenRegister\Service\Object\RenderObject::class),
			$this->logger = $this->createMock(\Psr\Log\LoggerInterface::class)
		);
	}

	/**
	 * Helper: stub the user session as an admin user so RBAC gates pass.
	 */
	private function stubAdminUser(string $userId = 'admin'): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($userId);
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('isAdmin')->with($userId)->willReturn(true);
	}

	public function testIndexSuccess(): void {
		$this->request->method('getParams')->willReturn([]);
		$this->userSession->method('getUser')->willReturn(null);

		// index() now scans every magic table for soft-deleted rows directly
		// (the register/schema-less searchObjectsPaginated path always returned
		// empty — BUG-1).
		$this->objectMapper->method('findDeletedPageAcrossAllMagicTables')->willReturn(['objects' => [], 'total' => 0]);

		$result = $this->controller->index();

		$this->assertEquals(200, $result->getStatus());
		$data = $result->getData();
		$this->assertArrayHasKey('results', $data);
		$this->assertArrayHasKey('total', $data);
	}

	/**
	 * The list reads its page and its total in one walk over the magic tables: no separate count walk.
	 *
	 * @return void
	 */
	public function testIndexReadsThePageAndItsTotalInOneWalk(): void {
		$this->request->method('getParams')->willReturn(['_limit' => '5', '_page' => '2']);
		$this->userSession->method('getUser')->willReturn(null);

		$this->objectMapper->expects($this->once())->method('findDeletedPageAcrossAllMagicTables')
			->with(5, 5, true, true, $this->isInstanceOf(\OCA\OpenRegister\Db\MagicMapper\DeletedFilter::class))
			->willReturn(['objects' => [], 'total' => 7]);
		$this->objectMapper->expects($this->never())->method('findDeletedAcrossAllMagicTables');
		$this->objectMapper->expects($this->never())->method('countDeletedAcrossAllMagicTables');

		$result = $this->controller->index();

		$this->assertEquals(200, $result->getStatus());
		$this->assertSame(7, $result->getData()['total']);
	}

	public function testIndexException(): void {
		$this->request->method('getParams')->willReturn([]);
		$this->userSession->method('getUser')->willReturn(null);
		$this->objectMapper->method('findDeletedPageAcrossAllMagicTables')
			->willThrowException(new \Exception('Error'));

		$result = $this->controller->index();

		$this->assertEquals(500, $result->getStatus());
	}

	/**
	 * Answer the one-walk trash count and record each call's moments.
	 *
	 * @param int                                          $total The total.
	 * @param int                                          $week  The last seven days.
	 * @param int                                          $today Today.
	 * @param array<int, array<string, \DateTimeImmutable>> $calls Receives each call's moments.
	 *
	 * @return void
	 */
	private function trashCounts(int $total, int $week, int $today, array &$calls, ?\DateTimeImmutable $oldest = null): void {
		$this->objectMapper->method('countDeletedSinceAcrossAllMagicTables')->willReturnCallback(
			static function (array $since, bool $_rbac = true, bool $_multitenancy = true) use (&$calls, $total, $week, $today, $oldest): array {
				$calls[] = $since;
				return ['total' => $total, 'since' => ['week' => $week, 'today' => $today], 'byDeleter' => [], 'oldest' => $oldest];
			}
		);
	}

	/**
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-statistics-name-the-top-deleters-and-the-oldest-deletion-from-the-same-walk
	 */
	public function testOldestDaysCountsWholeDaysSinceTheEarliestDeletion(): void {
		$calls = [];
		$this->trashCounts(total: 3, week: 1, today: 0, calls: $calls, oldest: (new \DateTimeImmutable())->modify('-30 days -2 hours'));

		$data = $this->statisticsController->statistics()->getData();

		$this->assertSame(30, $data['oldestDays']);
		$this->assertCount(1, $calls);
	}

	/**
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-statistics-count-every-window-in-one-walk
	 */
	public function testStatisticsSuccess(): void {
		// All three come from one walk over the magic tables: the total, and this
		// week and today as deletion windows of that walk.
		$calls = [];
		$this->objectMapper->expects($this->never())->method('countAll');
		$this->objectMapper->expects($this->never())->method('countDeletedAcrossAllMagicTables');
		$this->trashCounts(total: 100, week: 20, today: 5, calls: $calls);

		$result = $this->statisticsController->statistics();

		$this->assertEquals(200, $result->getStatus());
		$data = $result->getData();
		$this->assertEquals(100, $data['totalDeleted']);
		$this->assertEquals(5, $data['deletedToday']);
		$this->assertEquals(20, $data['deletedThisWeek']);

		$this->assertCount(1, $calls);
		$today = new \DateTimeImmutable('today');
		$this->assertEquals(['week' => $today->modify('-7 days'), 'today' => $today], $calls[0]);
	}

	/**
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-statistics-count-a-window-only-when-the-wider-one-holds-rows
	 */
	public function testAnEmptyTrashIsCountedOnce(): void {
		$calls = [];
		$this->trashCounts(total: 0, week: 0, today: 0, calls: $calls);

		$data = $this->statisticsController->statistics()->getData();

		$this->assertSame(['totalDeleted' => 0, 'deletedToday' => 0, 'deletedThisWeek' => 0, 'oldestDays' => 0], $data);
		$this->assertCount(1, $calls);
	}

	/**
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-statistics-count-every-window-in-one-walk
	 */
	public function testNothingDeletedThisWeekReadsAsZeroFromTheSameWalk(): void {
		$calls = [];
		$this->trashCounts(total: 7, week: 0, today: 0, calls: $calls);

		$data = $this->statisticsController->statistics()->getData();

		$this->assertSame(7, $data['totalDeleted']);
		$this->assertSame(0, $data['deletedThisWeek']);
		$this->assertSame(0, $data['deletedToday']);
		$this->assertCount(1, $calls);
	}

	public function testStatisticsException(): void {
		$this->objectMapper->method('countDeletedSinceAcrossAllMagicTables')
			->willThrowException(new \Exception('Error at db-host'));
		$this->logger->expects($this->once())->method('error')->with(
			'[' . \OCA\OpenRegister\Controller\DeletedStatisticsController::class . '] Failed to get statistics: Error at db-host',
			$this->anything()
		);

		$result = $this->statisticsController->statistics();

		// The cause goes to the server log, never into the response body.
		$this->assertEquals(500, $result->getStatus());
		$this->assertSame(['error' => 'Internal server error'], $result->getData());
	}

	public function testStatisticsTypedFailureKeepsItsStatus(): void {
		$this->objectMapper->method('countDeletedSinceAcrossAllMagicTables')
			->willThrowException(new \OCA\OpenRegister\Exception\NotAuthorizedException('Not allowed to read the trash'));

		$result = $this->statisticsController->statistics();

		$this->assertSame(403, $result->getStatus());
		$this->assertSame(['message' => 'Not allowed to read the trash', 'error' => 'not-authorized'], $result->getData());
	}

	/**
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-statistics-name-the-top-deleters-and-the-oldest-deletion-from-the-same-walk
	 */
	public function testTopDeleters(): void {
		// topDeleters exposes cross-user deletion analytics → admin-only, over the whole trash.
		$this->stubAdminUser();
		$byDeleter = ['anna' => 1, 'pieter' => 3, 'bram' => 1];
		for ($i = 1; $i <= 10; $i++) {
			$byDeleter['user' . $i] = 1;
		}

		$this->objectMapper->expects($this->once())->method('countDeletedSinceAcrossAllMagicTables')
			->with([], false, false)
			->willReturn(['total' => 14, 'since' => [], 'byDeleter' => $byDeleter, 'oldest' => null]);

		$result = $this->statisticsController->topDeleters();

		$this->assertEquals(200, $result->getStatus());
		$data = $result->getData();
		// Most first, ties by name, at most ten.
		$this->assertCount(10, $data);
		$this->assertSame(['user' => 'pieter', 'count' => 3], $data[0]);
		$this->assertSame(['user' => 'anna', 'count' => 1], $data[1]);
		$this->assertSame(['user' => 'bram', 'count' => 1], $data[2]);
		$this->assertSame(['user' => 'user1', 'count' => 1], $data[3]);
	}

	/**
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-statistics-name-the-top-deleters-and-the-oldest-deletion-from-the-same-walk
	 */
	public function testAnEmptyTrashHasNoTopDeleters(): void {
		$this->stubAdminUser();
		$this->objectMapper->method('countDeletedSinceAcrossAllMagicTables')
			->willReturn(['total' => 0, 'since' => [], 'byDeleter' => [], 'oldest' => null]);

		$this->assertSame([], $this->statisticsController->topDeleters()->getData());
	}

	public function testTopDeletersRejectsNonAdmin(): void {
		$bob = $this->createMock(IUser::class);
		$bob->method('getUID')->willReturn('bob');
		$this->userSession->method('getUser')->willReturn($bob);
		$this->groupManager->method('isAdmin')->with('bob')->willReturn(false);

		$result = $this->statisticsController->topDeleters();

		$this->assertEquals(403, $result->getStatus());
	}

	/**
	 * Restoring needs a session: anonymous is 401 and nothing is looked up.
	 *
	 * @return void
	 */
	public function testRestoreAnonymousRejected(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->objectMapper->expects($this->never())->method('find');

		$result = $this->controller->restore('some-uuid');

		$this->assertSame([401, ['error' => 'Not authenticated']], [$result->getStatus(), $result->getData()]);
	}

	public function testRestoreObjectNotDeleted(): void {
		// Restore is a write and now requires an authenticated caller, the
		// same gate restoreMultiple() has had since the wave-3 C4 finding.
		$this->stubAdminUser();
		$object = new ObjectEntity();
		$object->setDeleted(null);
		$this->objectMapper->method('find')->willReturn($object);

		$result = $this->controller->restore('uuid-123');

		$this->assertEquals(400, $result->getStatus());
	}

	public function testRestoreException(): void {
		$this->stubAdminUser();
		$this->objectMapper->method('find')
			->willThrowException(new \Exception('Not found'));

		$result = $this->controller->restore('bad-uuid');

		$this->assertEquals(500, $result->getStatus());
	}

	public function testRestoreMultipleNoIds(): void {
		$this->stubAdminUser();
		$this->request->method('getParam')
			->willReturnMap([
				['ids', [], []],
			]);

		$result = $this->controller->restoreMultiple();

		$this->assertEquals(400, $result->getStatus());
	}

	public function testDestroyObjectNotDeleted(): void {
		// A purge empties the trash, so an object that is not IN the trash is
		// refused. This test previously asserted 200 and explained why: the
		// guard compared `getDeleted()` with null, and the property defaults to
		// `[]`, so the guard never fired and destroyed live records. It now
		// pins the intended contract instead of the defect.
		$this->stubAdminUser();
		$object = new ObjectEntity();
		$object->setSchema('10');
		$object->setDeleted(null);
		$this->objectMapper->method('find')->willReturn($object);

		$result = $this->controller->destroy('uuid-123');

		$this->assertEquals(400, $result->getStatus());
		$this->assertEquals('Object is not deleted', $result->getData()['error']);
	}

	/**
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-permanent-deletion-purge-must-require-prior-soft-delete-and-authorization
	 */
	public function testDestroySuccess(): void {
		$this->stubAdminUser();
		$object = new ObjectEntity();
		$object->setSchema('10');
		$object->setDeleted(['deleted' => '2024-01-01']);
		$this->objectMapper->method('find')->willReturn($object);
		// The row is physically removed.
		$this->objectMapper->expects($this->once())->method('delete')->with($object)->willReturn($object);

		$result = $this->controller->destroy('uuid-123');

		$this->assertEquals(200, $result->getStatus());
		$data = $result->getData();
		$this->assertTrue($data['success']);
		$this->assertSame('Object permanently deleted', $data['message']);
	}

	public function testDestroyException(): void {
		$this->stubAdminUser();
		$this->objectMapper->method('find')
			->willThrowException(new \Exception('Error'));

		$result = $this->controller->destroy('bad-uuid');

		$this->assertEquals(500, $result->getStatus());
	}

	public function testDestroyAnonymousRejected(): void {
		// Wave-3 C4 regression guard: unauthenticated callers must not be
		// able to permanently delete soft-deleted objects.
		$this->userSession->method('getUser')->willReturn(null);

		$result = $this->controller->destroy('uuid-123');

		$this->assertEquals(401, $result->getStatus());
	}

	public function testDestroyMultipleNoIds(): void {
		$this->stubAdminUser();
		$this->request->method('getParam')
			->willReturnMap([
				['ids', [], []],
			]);

		$result = $this->controller->destroyMultiple();

		$this->assertEquals(400, $result->getStatus());
	}

	public function testDestroyMultipleAnonymousRejected(): void {
		// Wave-3 C4 regression guard: unauthenticated callers must not be
		// able to bulk-wipe soft-deleted objects.
		$this->userSession->method('getUser')->willReturn(null);

		$result = $this->controller->destroyMultiple();

		$this->assertEquals(401, $result->getStatus());
	}

	public function testRestoreMultipleAnonymousRejected(): void {
		// Wave-3 C4 regression guard: unauthenticated callers must not be
		// able to bulk-restore soft-deleted objects.
		$this->userSession->method('getUser')->willReturn(null);

		$result = $this->controller->restoreMultiple();

		$this->assertEquals(401, $result->getStatus());
	}

	/**
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-soft-deleted-objects-must-be-restorable-through-the-trash-api
	 */
	public function testRestoreSuccess(): void {
		$this->stubAdminUser();
		$object = new ObjectEntity();
		$object->setDeleted(['deleted' => '2024-01-01']);
		$object->setUuid('uuid-123');
		$this->objectMapper->method('find')->willReturn($object);

		// restore() now delegates to the magic-table-aware restoreObject()
		// (the old direct UPDATE openregister_objects matched zero rows — BUG-2).
		$this->objectMapper->expects($this->once())
			->method('restoreObject')
			->with($this->equalTo('uuid-123'))
			->willReturn($object);

		$result = $this->controller->restore('uuid-123');

		$this->assertEquals(200, $result->getStatus());
		$data = $result->getData();
		$this->assertTrue($data['success']);
		$this->assertSame('Object restored successfully', $data['message']);
	}

	/**
	 * Three soft-deleted objects restored in one call: restored 3, failed 0, notFound 0.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-soft-deleted-objects-must-be-restorable-through-the-trash-api
	 */
	public function testRestoreMultipleSuccess(): void {
		$this->stubAdminUser();
		$ids = ['uuid-1', 'uuid-2', 'uuid-3'];
		$deleted = [];
		foreach ($ids as $uuid) {
			$object = new ObjectEntity();
			$object->setDeleted(['deleted' => '2024-01-01']);
			$object->setUuid($uuid);
			$deleted[$uuid] = $object;
		}

		$this->request->method('getParam')
			->willReturnMap([
				['ids', [], $ids],
			]);

		// Bulk restore now resolves across all magic tables by UUID and
		// delegates each restore to the magic-table-aware restoreObject().
		$this->objectMapper->method('findMultipleAcrossAllMagicTables')->willReturn(array_values($deleted));
		$this->objectMapper->expects($this->exactly(3))->method('restoreObject')
			->willReturnCallback(static fn (string $uuid): ObjectEntity => $deleted[$uuid]);
		$this->objectMapper->method('find')->willReturnCallback(static fn (string $uuid): ObjectEntity => $deleted[$uuid]);

		$result = $this->controller->restoreMultiple();

		$this->assertEquals(200, $result->getStatus());
		$data = $result->getData();
		$this->assertTrue($data['success']);
		$this->assertSame(3, $data['restored']);
		$this->assertSame(0, $data['failed']);
		$this->assertSame(0, $data['notFound']);
	}

	/**
	 * A non-admin whose right on the schema follows from owning the row.
	 *
	 * The cross-table lookup answers the row without its owner and deleted
	 * stamp; only the stored row carries them.
	 *
	 * @param bool $owns Whether bob owns the stored row.
	 *
	 * @return void
	 */
	private function bulkAsOwner(bool $owns): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('bob');
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('isAdmin')->willReturn(false);
		$this->schemaMapper->method('find')->willReturn(new \OCA\OpenRegister\Db\Schema());
		$this->permissionHandler->method('hasPermission')->willReturnCallback(PermissionAskArgs::spread(
			static fn (...$args): bool => ($args[3] ?? null) === 'bob'
		));

		$slim = new ObjectEntity();
		$slim->setUuid('uuid-1');
		$slim->setSchema('10');
		$full = new ObjectEntity();
		$full->setUuid('uuid-1');
		$full->setSchema('10');
		$full->setOwner($owns === true ? 'bob' : 'carol');
		$full->setDeleted(['deleted' => '2024-01-01']);

		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, $default = null) => ($key === 'ids') ? ['uuid-1'] : $default
		);
		$this->objectMapper->method('findMultipleAcrossAllMagicTables')->willReturn([$slim]);
		$this->objectMapper->method('find')->willReturn($full);
	}

	public function testABulkRestoreAsksTheRightOnTheStoredRow(): void {
		$this->bulkAsOwner(owns: true);
		$this->objectMapper->expects($this->once())->method('restoreObject')->with('uuid-1');

		$this->assertSame(1, $this->controller->restoreMultiple()->getData()['restored']);
	}

	public function testABulkRestoreWithoutTheRightRestoresNothing(): void {
		$this->bulkAsOwner(owns: false);
		$this->objectMapper->expects($this->never())->method('restoreObject');

		$this->assertSame(1, $this->controller->restoreMultiple()->getData()['failed']);
	}

	public function testABulkDestroyAsksTheRightOnTheStoredRow(): void {
		$this->bulkAsOwner(owns: true);
		$this->objectMapper->expects($this->once())->method('delete');

		$this->assertSame(1, $this->controller->destroyMultiple()->getData()['deleted']);
	}

	public function testABulkDestroyWithoutTheRightDestroysNothing(): void {
		$this->bulkAsOwner(owns: false);
		$this->objectMapper->expects($this->never())->method('delete');

		$this->assertSame(1, $this->controller->destroyMultiple()->getData()['failed']);
	}

	public function testRestoreMultipleException(): void {
		$this->stubAdminUser();
		$this->request->method('getParam')
			->willReturnMap([
				['ids', [], ['uuid-1']],
			]);

		$this->objectMapper->method('findMultipleAcrossAllMagicTables')
			->willThrowException(new \Exception('Error'));

		$result = $this->controller->restoreMultiple();

		$this->assertEquals(500, $result->getStatus());
	}

	/**
	 * Three soft-deleted objects destroyed in one call: deleted 3, failed 0, notFound 0.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-permanent-deletion-purge-must-require-prior-soft-delete-and-authorization
	 */
	public function testDestroyMultipleSuccess(): void {
		$this->stubAdminUser();
		$ids = ['uuid-1', 'uuid-2', 'uuid-3'];
		$deleted = [];
		foreach ($ids as $uuid) {
			$object = new ObjectEntity();
			$object->setSchema('10');
			$object->setDeleted(['deleted' => '2024-01-01']);
			$object->setUuid($uuid);
			$deleted[$uuid] = $object;
		}

		$this->request->method('getParam')
			->willReturnMap([
				['ids', [], $ids],
			]);

		$this->objectMapper->method('findMultipleAcrossAllMagicTables')->willReturn(array_values($deleted));
		$this->objectMapper->expects($this->exactly(3))->method('delete')->willReturnArgument(0);
		$this->objectMapper->method('find')->willReturnCallback(static fn (string $uuid): ObjectEntity => $deleted[$uuid]);

		$result = $this->controller->destroyMultiple();

		$this->assertEquals(200, $result->getStatus());
		$data = $result->getData();
		$this->assertTrue($data['success']);
		$this->assertSame(3, $data['deleted']);
		$this->assertSame(0, $data['failed']);
		$this->assertSame(0, $data['notFound']);
	}

	public function testDestroyMultipleException(): void {
		$this->stubAdminUser();
		$this->request->method('getParam')
			->willReturnMap([
				['ids', [], ['uuid-1']],
			]);

		$this->objectMapper->method('findMultipleAcrossAllMagicTables')
			->willThrowException(new \Exception('Error'));

		$result = $this->controller->destroyMultiple();

		$this->assertEquals(500, $result->getStatus());
	}

	public function testIndexWithPagination(): void {
		$this->request->method('getParams')->willReturn([
			'_limit' => '5',
			'_page' => '2',
		]);
		$this->userSession->method('getUser')->willReturn(null);

		$this->objectMapper->method('findDeletedPageAcrossAllMagicTables')->willReturn(['objects' => [], 'total' => 0]);

		$result = $this->controller->index();

		$this->assertEquals(200, $result->getStatus());
	}

	public function testTopDeletersException(): void {
		$this->stubAdminUser();
		$this->objectMapper->method('countDeletedSinceAcrossAllMagicTables')
			->willThrowException(new \Exception('Error at db-host'));

		$result = $this->statisticsController->topDeleters();

		// The cause goes to the server log, never into the response body.
		$this->assertEquals(500, $result->getStatus());
		$this->assertSame(['error' => 'Internal server error'], $result->getData());
	}
}
