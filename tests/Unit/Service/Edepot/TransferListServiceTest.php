<?php

declare(strict_types=1);

/**
 * TransferListService Unit Tests
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Edepot
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 */

namespace Unit\Service\Edepot;

use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Edepot\TransferListService;
use OCP\IAppConfig;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Test class for TransferListService.
 */
class TransferListServiceTest extends TestCase {
	private \OCA\OpenRegister\Service\Edepot\TransferRecordService&MockObject $transferRecordService;
	private IAppConfig&MockObject $appConfig;
	private INotificationManager&MockObject $notificationManager;
	private LoggerInterface&MockObject $logger;
	private TransferListService $service;

	protected function setUp(): void {
		parent::setUp();

		$this->transferRecordService = $this->createMock(\OCA\OpenRegister\Service\Edepot\TransferRecordService::class);
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->notificationManager = $this->createMock(INotificationManager::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		// The durable persistence returns whatever it was handed (the array
		// shape the assertions below check) so the status-machine behaviour is
		// asserted independently of the object store.
		$this->transferRecordService->method('saveTransferList')
			->willReturnArgument(0);
		$this->appConfig->method('getValueString')
			->willReturnCallback(static fn ($app, $key, $default = '') => $default);

		$this->service = new TransferListService(
			new \OCA\OpenRegister\Service\Edepot\TransferStores(objects: $this->createMock(\OCA\OpenRegister\Db\MagicMapperInterface::class), records: $this->transferRecordService, settings: $this->appConfig, logger: $this->logger),
			$this->notificationManager,
		);
	}

	/**
	 * Test creating a transfer list.
	 */
	public function testCreateTransferList(): void {
		$objects = [
			$this->createObjectEntity('uuid-1', '1', '1'),
			$this->createObjectEntity('uuid-2', '1', '1'),
		];

		$result = $this->service->createTransferList($objects);

		$this->assertNotEmpty($result['uuid']);
		$this->assertEquals(TransferListService::STATUS_IN_REVIEW, $result['status']);
		$this->assertCount(2, $result['objectReferences']);
		$this->assertEquals(2, $result['objectCount']);
	}

	/**
	 * The references carry register and schema as integers, the type the
	 * transfer schema stores; a string id made the list fail validation and
	 * left it unpersisted.
	 */
	public function testReferencesCarryIntegerIds(): void {
		$result = $this->service->createTransferList([
			$this->createObjectEntity('uuid-1', '94', '29'),
			$this->createObjectEntity('uuid-2', null, ''),
		]);

		$this->assertSame(
			[
				['uuid' => 'uuid-1', 'schema' => 94, 'register' => 29],
				['uuid' => 'uuid-2', 'schema' => null, 'register' => null],
			],
			$result['objectReferences']
		);
	}

	/**
	 * Test creating a transfer list with no objects throws.
	 */
	public function testCreateTransferListEmptyThrows(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->service->createTransferList([]);
	}

	/**
	 * Test approving a transfer list.
	 */
	public function testApproveTransferList(): void {
		$list = $this->createSampleList();
		$result = $this->service->approveTransferList($list, 'archivist-1');

		$this->assertEquals(TransferListService::STATUS_APPROVED, $result['status']);
		$this->assertEquals('archivist-1', $result['approvalMetadata']['approvedBy']);
	}

	/**
	 * Test approving a non-in-review list throws.
	 */
	public function testApproveNonReviewListThrows(): void {
		$list = $this->createSampleList();
		$list['status'] = TransferListService::STATUS_APPROVED;

		$this->expectException(InvalidArgumentException::class);
		$this->service->approveTransferList($list, 'archivist-1');
	}

	/**
	 * Test rejecting a transfer list.
	 */
	public function testRejectTransferList(): void {
		$list = $this->createSampleList();
		$result = $this->service->reject($list, new \OCA\OpenRegister\Service\Edepot\TransferRejection(archivistId: 'archivist-1', reason: 'Not ready for transfer'));

		$this->assertEquals(TransferListService::STATUS_REJECTED, $result['status']);
		$this->assertEquals('Not ready for transfer', $result['approvalMetadata']['rejectionReason']);
	}

	/**
	 * Test rejecting without reason throws.
	 */
	public function testRejectWithoutReasonThrows(): void {
		$list = $this->createSampleList();

		$this->expectException(InvalidArgumentException::class);
		$this->service->reject($list, new \OCA\OpenRegister\Service\Edepot\TransferRejection(archivistId: 'archivist-1', reason: ''));
	}

	/**
	 * Test excluding objects from a transfer list.
	 */
	public function testExcludeObjects(): void {
		$list = $this->createSampleList();
		$result = $this->service->exclude($list, new \OCA\OpenRegister\Service\Edepot\TransferExclusion(objectUuids: ['uuid-1'], reason: 'Metadata incomplete'));

		$this->assertCount(1, $result['exclusions']);
		$this->assertCount(1, $result['objectReferences']);
		$this->assertEquals(1, $result['objectCount']);
		$this->assertEquals('uuid-2', $result['objectReferences'][0]['uuid']);
	}

	/**
	 * Test getting objects on active transfer lists.
	 */
	public function testGetObjectsOnActiveTransferLists(): void {
		$lists = [
			[
				'status' => TransferListService::STATUS_IN_REVIEW,
				'objectReferences' => [
					['uuid' => 'uuid-1'],
					['uuid' => 'uuid-2'],
				],
			],
			[
				'status' => TransferListService::STATUS_REJECTED,
				'objectReferences' => [
					['uuid' => 'uuid-3'],
				],
			],
		];

		$result = $this->service->getObjectsOnActiveTransferLists($lists);

		$this->assertCount(2, $result);
		$this->assertContains('uuid-1', $result);
		$this->assertContains('uuid-2', $result);
		$this->assertNotContains('uuid-3', $result);
	}

	/**
	 * Test notification sending.
	 */
	public function testNotifyArchivists(): void {
		$notification = $this->createMock(INotification::class);
		$notification->method('setApp')->willReturnSelf();
		$notification->method('setUser')->willReturnSelf();
		$notification->method('setDateTime')->willReturnSelf();
		$notification->method('setObject')->willReturnSelf();
		$notification->method('setSubject')->willReturnSelf();

		$this->notificationManager->expects($this->once())
			->method('createNotification')
			->willReturn($notification);

		$this->notificationManager->expects($this->once())
			->method('notify')
			->with($notification);

		$list = $this->createSampleList();
		$this->service->notifyArchivists($list);
	}

	/**
	 * A list read back from the store has no objectCount; the escalation counts
	 * its references instead of failing on the missing key.
	 */
	public function testAStoredListIsCountedFromItsReferences(): void {
		$notification = $this->createMock(INotification::class);
		foreach (['setApp', 'setUser', 'setDateTime', 'setObject'] as $method) {
			$notification->method($method)->willReturnSelf();
		}

		$notification->expects($this->once())
			->method('setSubject')
			->with('edepot_transfer_list_created', ['uuid' => 'transfer-uuid-1', 'objectCount' => 2])
			->willReturnSelf();
		$this->notificationManager->method('createNotification')->willReturn($notification);

		$list = $this->createSampleList();
		unset($list['objectCount']);
		$this->service->notifyArchivists($list);
	}

	/**
	 * A list that ran out of attempts escalates as a failure, naming how many
	 * attempts were made, not as a new list to review.
	 */
	public function testAnExhaustedListEscalatesAsAFailure(): void {
		$notification = $this->createMock(INotification::class);
		foreach (['setApp', 'setUser', 'setDateTime', 'setObject'] as $method) {
			$notification->method($method)->willReturnSelf();
		}

		$notification->expects($this->once())
			->method('setSubject')
			->with('edepot_transfer_failed', ['uuid' => 'transfer-uuid-1', 'objectCount' => 2, 'attempts' => 2])
			->willReturnSelf();
		$this->notificationManager->method('createNotification')->willReturn($notification);

		$list = $this->createSampleList();
		$list['status']   = TransferListService::STATUS_FAILED;
		$list['attempts'] = [['attempt' => 1], ['attempt' => 2]];
		$this->service->notifyArchivists($list);
	}

	/**
	 * Create a sample transfer list.
	 *
	 * @return array<string,mixed> Sample list data.
	 */
	private function createSampleList(): array {
		return [
			'uuid' => 'transfer-uuid-1',
			'status' => TransferListService::STATUS_IN_REVIEW,
			'objectReferences' => [
				['uuid' => 'uuid-1', 'schema' => 1, 'register' => 1],
				['uuid' => 'uuid-2', 'schema' => 1, 'register' => 1],
			],
			'exclusions' => [],
			'objectCount' => 2,
		];
	}

	/**
	 * Create a mock ObjectEntity.
	 *
	 * @param string $uuid The UUID.
	 * @param int|null $schema The schema ID.
	 * @param int|null $register The register ID.
	 *
	 * @return ObjectEntity&MockObject The mock object.
	 */
	// STRING, not int: `schema` and `register` are `addType(…, 'string')` fields
	// backed by `?string` properties, so an int is a value the entity cannot
	// hold. It went unnoticed while these getters were magic and untyped.
	private function createObjectEntity(string $uuid, ?string $schema = null, ?string $register = null): ObjectEntity&MockObject {
		$object = $this->getMockBuilder(ObjectEntity::class)
			->disableOriginalConstructor()
			->onlyMethods(['jsonSerialize'])
			->onlyMethods(['getUuid', 'getSchema', 'getRegister'])
			->getMock();
		$object->method('getUuid')->willReturn($uuid);
		$object->method('getSchema')->willReturn($schema);
		$object->method('getRegister')->willReturn($register);

		return $object;
	}
}
