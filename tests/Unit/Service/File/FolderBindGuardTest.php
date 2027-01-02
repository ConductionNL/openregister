<?php

/**
 * Binding an object to a folder: only a readable folder in the acting user's own mount is accepted, every denial is audited, and a failed audit does not lift the denial.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Event\FolderAccessDeniedEvent;
use OCA\OpenRegister\Exception\FolderAccessDeniedException;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterFolderRecordsInterface;
use OCA\OpenRegister\Service\File\FolderBindGuard;
use OCA\OpenRegister\Service\File\FolderBindRun;
use OCA\OpenRegister\Service\File\FolderCaller;
use OCA\OpenRegister\Service\File\FolderManagementHandlerServices;
use OCA\OpenRegister\Service\File\FolderRecordMappers;
use OCA\OpenRegister\Service\File\FolderSignals;
use OCA\OpenRegister\Service\File\FolderTree;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\Config\IUserMountCache;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotPermittedException;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @spec openspec/specs/self-folder-access-control/spec.md
 */
#[UsesClass(\OCA\OpenRegister\Service\File\FolderBindRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderAccessDenial::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderManagementHandlerServices::class)]
#[UsesClass(\OCA\OpenRegister\Event\FolderAccessDeniedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Exception\FolderAccessDeniedException::class)]
#[CoversClass(\OCA\OpenRegister\Service\File\FolderBindGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderRecordMappers::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderSignals::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderTree::class)]
final class FolderBindGuardTest extends TestCase {

	/**
	 * The root folder.
	 *
	 * @var IRootFolder&MockObject
	 */
	private IRootFolder&MockObject $root;

	/**
	 * The event dispatcher.
	 *
	 * @var IEventDispatcher&MockObject
	 */
	private IEventDispatcher&MockObject $events;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The audit reasons dispatched, in order.
	 *
	 * @var array<int, string>
	 */
	private array $reasons = [];

	private FolderBindGuard $guard;

	/**
	 * Build the guard; every dispatched denial event's reason is recorded.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->root = $this->createMock(IRootFolder::class);
		$this->events = $this->createMock(IEventDispatcher::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$services = new FolderManagementHandlerServices(
 	tree: new FolderTree(rootFolder: $this->root, mountCache: $this->createMock(IUserMountCache::class)),
 	records: new FolderRecordMappers(
 		objectEntityMapper: $this->createMock(MagicMapperInterface::class),
 		registerMapper: $this->createMock(RegisterMapperInterface::class),
 		folderRecorder: $this->createMock(RegisterFolderRecordsInterface::class)
 	),
 	caller: new FolderCaller(userSession: $this->createMock(IUserSession::class), groupManager: $this->createMock(IGroupManager::class)),
 	signals: new FolderSignals(logger: $this->logger, eventDispatcher: $this->events)
 );

		$this->guard = new FolderBindGuard(services: $services);
	}//end setUp()

	/**
	 * Record every dispatched denial reason.
	 *
	 * @return void
	 */
	private function recordAudit(): void {
		$this->events->method('dispatchTyped')->willReturnCallback(
			function (FolderAccessDeniedEvent $event): void {
				$this->reasons[] = $event->folderId . '|' . $event->actorUid . '|' . $event->reason;
			}
		);
	}//end recordAudit()

	/**
	 * A bind of folder 42 by `alice`, whose mount holds the given nodes for that id.
	 *
	 * @param array<int, mixed> $nodes The nodes `getById(42)` returns.
	 *
	 * @return FolderBindRun
	 */
	private function bindAliceTo(array $nodes): FolderBindRun {
		$alice = $this->createMock(IUser::class);
		$alice->method('getUID')->willReturn('alice');
		$folder = $this->createMock(Folder::class);
		$folder->method('getById')->with(42)->willReturn($nodes);
		$this->root->method('getUserFolder')->with('alice')->willReturn($folder);

		return new FolderBindRun(folderId: '42', actingUser: $alice, objectEntity: null);
	}//end bindAliceTo()

	/**
	 * Assert that binding is denied for folder 42 and audited with this reason.
	 *
	 * @param FolderBindRun $bind The bind.
	 * @param string $reason The audited reason, after `42|<actor>|`.
	 *
	 * @return void
	 */
	private function assertDenied(FolderBindRun $bind, string $reason): void {
		try {
			$this->guard->readableBoundFolder(bind: $bind);
			$this->fail('The bind was accepted.');
		} catch (FolderAccessDeniedException $e) {
			$this->assertSame('42', $e->getAttemptedFolderId());
		}

		$this->assertSame([$reason], $this->reasons);
	}//end assertDenied()

	/**
	 * A readable folder in the actor's mount is returned, the first of the nodes, without an audit entry.
	 *
	 * @return void
	 */
	public function testReadableFolderInMountIsAccepted(): void {
		$this->recordAudit();
		$folder = $this->createMock(Folder::class);
		$folder->method('isReadable')->willReturn(true);

		$this->assertSame($folder, $this->guard->readableBoundFolder(bind: $this->bindAliceTo(nodes: [$folder, $this->createMock(Folder::class)])));
		$this->assertSame([], $this->reasons);
	}//end testReadableFolderInMountIsAccepted()

	/**
	 * Without an acting user the bind is denied by default and audited as the system.
	 *
	 * @return void
	 */
	public function testNoActingUserIsDenied(): void {
		$this->recordAudit();
		$this->root->expects($this->never())->method('getUserFolder');

		$this->assertDenied(
			bind: new FolderBindRun(folderId: '42', actingUser: null, objectEntity: null),
			reason: '42|system|no acting user (default-deny when no IUser is present)'
		);
	}//end testNoActingUserIsDenied()

	/**
	 * A folder id not in the actor's mount is denied.
	 *
	 * @return void
	 */
	public function testFolderOutsideTheMountIsDenied(): void {
		$this->recordAudit();

		$this->assertDenied(bind: $this->bindAliceTo(nodes: []), reason: '42|alice|not found in user folder mount');
	}//end testFolderOutsideTheMountIsDenied()

	/**
	 * A file id is denied.
	 *
	 * @return void
	 */
	public function testFileIsDenied(): void {
		$this->recordAudit();

		$this->assertDenied(
			bind: $this->bindAliceTo(nodes: [$this->createMock(File::class)]),
			reason: '42|alice|resolved node is not a Folder (file ID supplied?)'
		);
	}//end testFileIsDenied()

	/**
	 * An unreadable folder is denied.
	 *
	 * @return void
	 */
	public function testUnreadableFolderIsDenied(): void {
		$this->recordAudit();
		$folder = $this->createMock(Folder::class);
		$folder->method('isReadable')->willReturn(false);

		$this->assertDenied(bind: $this->bindAliceTo(nodes: [$folder]), reason: '42|alice|folder not readable for acting user');
	}//end testUnreadableFolderIsDenied()

	/**
	 * A lookup that fails is denied with the failure as the cause.
	 *
	 * @return void
	 */
	public function testLookupErrorIsDeniedWithItsCause(): void {
		$this->recordAudit();
		$alice = $this->createMock(IUser::class);
		$alice->method('getUID')->willReturn('alice');
		$failure = new NotPermittedException('storage offline');
		$this->root->method('getUserFolder')->willThrowException($failure);

		try {
			$this->guard->readableBoundFolder(bind: new FolderBindRun(folderId: '42', actingUser: $alice, objectEntity: null));
			$this->fail('The bind was accepted.');
		} catch (FolderAccessDeniedException $e) {
			$this->assertSame($failure, $e->getPrevious());
		}

		$this->assertSame(['42|alice|lookup error: storage offline'], $this->reasons);
	}//end testLookupErrorIsDeniedWithItsCause()

	/**
	 * When the audit cannot be written the denial still stands and a warning is logged.
	 *
	 * @return void
	 */
	public function testFailedAuditStillDenies(): void {
		$this->events->method('dispatchTyped')->willThrowException(new RuntimeException('audit db down'));
		$this->logger->expects($this->once())->method('warning')->with(
			'[FolderManagementHandler] Failed to write folder_access_denied audit entry: audit db down',
			$this->callback(fn (array $context): bool => $context['folder'] === '42' && $context['actor'] === 'alice' && $context['reason'] === 'not found in user folder mount')
		);

		$this->expectException(FolderAccessDeniedException::class);

		$this->guard->readableBoundFolder(bind: $this->bindAliceTo(nodes: []));
	}//end testFailedAuditStillDenies()
}//end class
