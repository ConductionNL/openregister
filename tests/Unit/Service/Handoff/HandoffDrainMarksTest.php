<?php

/**
 * HandoffDrainMarks records a drain's outcome on the queue entry: executed, failed-permission or failed-validation.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Handoff
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Handoff;

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\HandoffQueueEntry;
use OCA\OpenRegister\Db\HandoffQueueEntryMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\Handoff\HandoffAuditWriter;
use OCA\OpenRegister\Service\Handoff\HandoffDrainMarks;
use OCA\OpenRegister\Service\Handoff\HandoffLedger;
use OCA\OpenRegister\Service\Handoff\HandoffMappingEvaluator;
use OCA\OpenRegister\Service\Handoff\HandoffObjectAccess;
use OCA\OpenRegister\Service\Handoff\HandoffProviders;
use OCA\OpenRegister\Service\Handoff\HandoffRequesters;
use OCA\OpenRegister\Service\JsonLd\JsonLdContextService;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\SemanticTypeResolver;
use OCP\App\IAppManager;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IDBConnection;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[\PHPUnit\Framework\Attributes\CoversClass(HandoffDrainMarks::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Handoff\HandoffDrainFailureNotifier::class)]
final class HandoffDrainMarksTest extends TestCase {

	/**
	 * The queue mapper.
	 *
	 * @var HandoffQueueEntryMapper&MockObject
	 */
	private HandoffQueueEntryMapper&MockObject $queueMapper;

	/**
	 * The notification manager.
	 *
	 * @var INotificationManager&MockObject
	 */
	private INotificationManager&MockObject $notifications;

	/**
	 * The schema mapper the dequeue audit reads the source through.
	 *
	 * @var SchemaMapper&MockObject
	 */
	private SchemaMapper&MockObject $schemaMapper;

	/**
	 * The logger of the ledger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The marks under test.
	 *
	 * @var HandoffDrainMarks
	 */
	private HandoffDrainMarks $marks;

	/**
	 * Wire the marks over mocked mappers and a mocked notification manager.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->queueMapper   = $this->createMock(HandoffQueueEntryMapper::class);
		$this->notifications = $this->createMock(INotificationManager::class);
		$this->schemaMapper  = $this->createMock(SchemaMapper::class);
		$this->logger        = $this->createMock(LoggerInterface::class);
		$this->notifications->method('createNotification')->willReturn($this->createMock(INotification::class));

		$ledger = new HandoffLedger(
			auditTrailMapper: $this->createMock(AuditTrailMapper::class),
			queueMapper: $this->queueMapper,
			db: $this->createMock(IDBConnection::class),
			logger: $this->logger,
		);
		$requesters = new HandoffRequesters(
			userSession: $this->createMock(IUserSession::class),
			userManager: $this->createMock(IUserManager::class),
			notificationManager: $this->notifications,
			eventDispatcher: $this->createMock(IEventDispatcher::class),
		);
		$objects = new HandoffObjectAccess(
			objectService: $this->createMock(ObjectService::class),
			schemaMapper: $this->schemaMapper,
			objectMapper: $this->createMock(MagicMapper::class),
			permissionHandler: $this->createMock(PermissionHandler::class),
		);
		$providers = new HandoffProviders(
			semanticTypeResolver: new SemanticTypeResolver(
				catalog: new \OCA\OpenRegister\Db\SchemaCatalog(
					registers: $this->createMock(RegisterMapper::class),
					schemas: $this->schemaMapper,
					tables: $this->createMock(\OCA\OpenRegister\Db\MagicMapperInterface::class)
				),
				jsonLdContextService: new JsonLdContextService($this->createMock(IURLGenerator::class)),
				logger: $this->createMock(LoggerInterface::class),
				appManager: $this->createMock(IAppManager::class)
			),
			mappingEvaluator: new HandoffMappingEvaluator(),
		);

		$this->marks = new HandoffDrainMarks(
			ledger: $ledger,
			requesters: $requesters,
			auditWriter: new HandoffAuditWriter(objects: $objects, providers: $providers, ledger: $ledger)
		);
	}//end setUp()

	/**
	 * An entry whose requester is gone fails on permission, is saved, and notifies nobody.
	 *
	 * @return void
	 */
	public function testAMissingRequesterFailsOnPermission(): void {
		$entry = new HandoffQueueEntry();
		$this->queueMapper->expects($this->once())->method('update')->with($entry);
		$this->notifications->expects($this->never())->method('notify');

		$this->marks->failMissingRequester(entry: $entry);

		$this->assertSame(HandoffQueueEntry::STATUS_FAILED_PERMISSION, $entry->getStatus());
		$this->assertSame('Requesting user no longer exists.', $entry->getLastError());
	}//end testAMissingRequesterFailsOnPermission()

	/**
	 * A refusal at drain time is failed-permission, is saved, and notifies the requester.
	 *
	 * @return void
	 */
	public function testARefusalAtDrainTimeIsFailedPermission(): void {
		$entry = new HandoffQueueEntry();
		$entry->setRequestingUser('alice');
		$this->queueMapper->expects($this->once())->method('update')->with($entry);
		$this->notifications->expects($this->once())->method('notify');

		$this->marks->markDrainFailed(entry: $entry, error: new NotAuthorizedException('no create right'));

		$this->assertSame(HandoffQueueEntry::STATUS_FAILED_PERMISSION, $entry->getStatus());
		$this->assertSame('no create right', $entry->getLastError());
	}//end testARefusalAtDrainTimeIsFailedPermission()

	/**
	 * Any other failure is failed-validation.
	 *
	 * @return void
	 */
	public function testAnyOtherFailureIsFailedValidation(): void {
		$entry = new HandoffQueueEntry();
		$entry->setRequestingUser('alice');
		$this->queueMapper->expects($this->once())->method('update');

		$this->marks->markDrainFailed(entry: $entry, error: new RuntimeException('bad mapping'));

		$this->assertSame(HandoffQueueEntry::STATUS_FAILED_VALIDATION, $entry->getStatus());
		$this->assertSame('bad mapping', $entry->getLastError());
	}//end testAnyOtherFailureIsFailedValidation()

	/**
	 * A drained entry is executed with no error, saved, and its dequeue audit is attempted (a failing one is logged).
	 *
	 * @return void
	 */
	public function testADrainedEntryIsExecutedAndAudited(): void {
		$entry = new HandoffQueueEntry();
		$entry->setLastError('earlier failure');
		$entry->setSourceSchema(3);
		$this->queueMapper->expects($this->once())->method('update')->with($entry);
		$this->schemaMapper->expects($this->once())->method('find')->willThrowException(new RuntimeException('schema gone'));
		$this->logger->expects($this->once())->method('warning');

		$this->marks->markDrained(entry: $entry);

		$this->assertSame(HandoffQueueEntry::STATUS_EXECUTED, $entry->getStatus());
		$this->assertNull($entry->getLastError());
		$this->assertNotNull($entry->getExecutedAt());
	}//end testADrainedEntryIsExecutedAndAudited()
}//end class
