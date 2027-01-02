<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\BackgroundJob
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use OCA\OpenRegister\BackgroundJob\Support\TransferExecutionPlatform;
use OCA\OpenRegister\BackgroundJob\Support\TransferExecutionRecords;
use OCA\OpenRegister\BackgroundJob\Support\TransferExecutionTransports;
use OCA\OpenRegister\BackgroundJob\TransferExecutionJob;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Service\Edepot\EdepotTransferService;
use OCA\OpenRegister\Service\Edepot\TransferListService;
use OCA\OpenRegister\Service\Edepot\TransferRecordService;
use OCA\OpenRegister\Service\Edepot\TransferStores;
use OCA\OpenRegister\Service\Edepot\Transport\OpenConnectorTransport;
use OCA\OpenRegister\Service\Edepot\Transport\RestApiTransport;
use OCA\OpenRegister\Service\Edepot\Transport\SftpTransport;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\IAppConfig;
use OCP\Notification\IManager as INotificationManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The stored transfer list passes through every status of a transfer: the
 * approval, the move into in progress before anything is delivered, and the
 * completion. Each status is a write through the record service, which saves
 * it on the audited object path.
 */
class TransferExecutionJobStatusHistoryTest extends TestCase {

	/**
	 * The record service both the list service and the job write through.
	 *
	 * @var TransferRecordService&MockObject
	 */
	private TransferRecordService&MockObject $records;

	/**
	 * The transfer service whose attempt delivers the packages.
	 *
	 * @var EdepotTransferService&MockObject
	 */
	private EdepotTransferService&MockObject $transfer;

	/**
	 * The stored list, as the last save left it.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $stored = null;

	/**
	 * Every status saveTransferList() received, in order.
	 *
	 * @var list<string>
	 */
	private array $saved = [];

	protected function setUp(): void {
		parent::setUp();

		$this->records = $this->createMock(TransferRecordService::class);
		$this->records->method('saveTransferList')->willReturnCallback(
			function (array $list): array {
				$this->saved[] = (string)($list['status'] ?? '');
				$this->stored  = $list;
				return $list;
			}
		);
		$this->records->method('loadTransferList')->willReturnCallback(
			fn (string $uuid): ?array => (($this->stored['uuid'] ?? null) === $uuid) ? $this->stored : null
		);

		$this->transfer = $this->createMock(EdepotTransferService::class);
	}//end setUp()

	/**
	 * The list service, writing through the shared record service.
	 *
	 * @return TransferListService
	 */
	private function listService(): TransferListService {
		return new TransferListService(
			new TransferStores(
				objects: $this->createMock(MagicMapperInterface::class),
				records: $this->records,
				settings: $this->createMock(IAppConfig::class),
				logger: $this->createMock(LoggerInterface::class)
			),
			$this->createMock(INotificationManager::class)
		);
	}//end listService()

	/**
	 * Run the transfer job once.
	 *
	 * @param TransferListService $lists The list service.
	 * @param array<string,mixed> $argument The job argument.
	 *
	 * @return void
	 */
	private function runJob(TransferListService $lists, array $argument): void {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1000000);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnArgument(2);

		$job = new TransferExecutionJob(
			time: $time,
			records: new TransferExecutionRecords(transferService: $this->transfer, recordService: $this->records, listService: $lists),
			transports: new TransferExecutionTransports(
				sftpTransport: $this->createMock(SftpTransport::class),
				restTransport: $this->createMock(RestApiTransport::class),
				ocTransport: $this->createMock(OpenConnectorTransport::class)
			),
			platform: new TransferExecutionPlatform(
				jobList: $this->createMock(IJobList::class),
				appConfig: $appConfig,
				logger: $this->createMock(LoggerInterface::class)
			)
		);
		(new \ReflectionMethod($job, 'run'))->invoke($job, $argument);
	}//end runJob()

	/**
	 * Approving a list and running a first attempt that completes saves the
	 * list as approved, then in progress before any package is delivered,
	 * then completed.
	 *
	 * @spec openspec/specs/edepot-proof-of-transfer/spec.md#scenario-status-history-is-audited
	 *
	 * @e2e exclude no screen: the status writes happen in the background transfer job; asserted by phpunit:BackgroundJob\TransferExecutionJobStatusHistoryTest::testApprovedListIsSavedInProgressBeforeDeliveryAndCompletedAfter
	 *
	 * @return void
	 */
	public function testApprovedListIsSavedInProgressBeforeDeliveryAndCompletedAfter(): void {
		$lists = $this->listService();
		$lists->approveTransferList(['uuid' => 'tl-1', 'status' => TransferListService::STATUS_IN_REVIEW], 'archivist');

		$storedWhenDelivering = null;
		$this->transfer->expects($this->once())->method('executeAttempt')->willReturnCallback(
			function (array $list) use (&$storedWhenDelivering): array {
				$storedWhenDelivering = ($this->stored['status'] ?? null);
				return array_merge($list, ['status' => TransferListService::STATUS_COMPLETED]);
			}
		);

		$this->runJob(lists: $lists, argument: ['transferListId' => 'tl-1', 'attempt' => 1]);

		$this->assertSame(
			[TransferListService::STATUS_APPROVED, TransferListService::STATUS_IN_PROGRESS, TransferListService::STATUS_COMPLETED],
			$this->saved
		);
		$this->assertSame(TransferListService::STATUS_IN_PROGRESS, $storedWhenDelivering);
	}//end testApprovedListIsSavedInProgressBeforeDeliveryAndCompletedAfter()

	/**
	 * A retry starts from a list the previous attempt already left in
	 * progress, so it is not saved again before delivery.
	 *
	 * @return void
	 */
	public function testRetryOfAListInProgressDoesNotSaveItAgainBeforeDelivery(): void {
		$this->stored = ['uuid' => 'tl-2', 'status' => TransferListService::STATUS_IN_PROGRESS];
		$this->transfer->method('executeAttempt')->willReturnCallback(
			fn (array $list): array => array_merge($list, ['status' => TransferListService::STATUS_COMPLETED])
		);

		$this->runJob(lists: $this->listService(), argument: ['transferListId' => 'tl-2', 'attempt' => 2]);

		$this->assertSame([TransferListService::STATUS_COMPLETED], $this->saved);
	}//end testRetryOfAListInProgressDoesNotSaveItAgainBeforeDelivery()

	/**
	 * A failed in-progress save is logged and the attempt still runs.
	 *
	 * @return void
	 */
	public function testAFailedInProgressSaveDoesNotStopTheAttempt(): void {
		$this->stored  = ['uuid' => 'tl-3', 'status' => TransferListService::STATUS_APPROVED];
		$records       = $this->createMock(TransferRecordService::class);
		$records->method('loadTransferList')->willReturn($this->stored);
		$records->expects($this->exactly(2))->method('saveTransferList')->willReturnCallback(
			function (array $list): array {
				$this->saved[] = (string)$list['status'];
				if ($list['status'] === TransferListService::STATUS_IN_PROGRESS) {
					throw new \RuntimeException('store down');
				}

				return $list;
			}
		);
		$this->records = $records;
		$this->transfer->expects($this->once())->method('executeAttempt')
			->with(['uuid' => 'tl-3', 'status' => TransferListService::STATUS_IN_PROGRESS])
			->willReturn(['uuid' => 'tl-3', 'status' => TransferListService::STATUS_COMPLETED]);

		$this->runJob(lists: $this->listService(), argument: ['transferListId' => 'tl-3', 'attempt' => 1]);

		$this->assertSame([TransferListService::STATUS_IN_PROGRESS, TransferListService::STATUS_COMPLETED], $this->saved);
	}//end testAFailedInProgressSaveDoesNotStopTheAttempt()
}//end class
