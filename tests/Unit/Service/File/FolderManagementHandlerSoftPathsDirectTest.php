<?php

/**
 * FolderManagementHandler's predicate and fallback paths.
 *
 * Whether a folder id is one OpenRegister manages is read from the mount cache and fails to
 * "not managed"; the system principal is the file account's user, or nobody when it cannot be
 * read; a denial whose audit event cannot be dispatched is still a denial, with a warning
 * naming the folder, the actor and the reason; an object folder that already exists is reused,
 * and a file in its place is refused; an access denial on folder creation reaches the caller.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use Exception;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Exception\FolderAccessDeniedException;
use OCA\OpenRegister\Kernel\Contracts\Core\FileAccountInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterFolderRecordsInterface;
use OCA\OpenRegister\Service\File\FolderBindRun;
use OCA\OpenRegister\Service\File\FolderManagementHandler;
use OCA\OpenRegister\Service\File\FolderManagementHandlerServices;
use OCA\OpenRegister\Service\File\FolderSignals;
use OCA\OpenRegister\Service\File\FolderCaller;
use OCA\OpenRegister\Service\File\FolderRecordMappers;
use OCA\OpenRegister\Service\File\FolderTree;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\Config\ICachedMountFileInfo;
use OCP\Files\Config\IUserMountCache;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use ReflectionProperty;

#[CoversClass(\OCA\OpenRegister\Service\File\FolderManagementHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Event\FolderAccessDeniedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Exception\FolderAccessDeniedException::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderAccessDenial::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderBindRun::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFolderOptions::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderManagementHandlerServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderRecordMappers::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderSignals::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderTree::class)]
final class FolderManagementHandlerSoftPathsDirectTest extends TestCase {

	/**
	 * The mount cache double.
	 *
	 * @var IUserMountCache&MockObject
	 */
	private IUserMountCache&MockObject $mounts;

	/**
	 * The event dispatcher double.
	 *
	 * @var IEventDispatcher&MockObject
	 */
	private IEventDispatcher&MockObject $events;

	/**
	 * Lines logged, as [level, message, context].
	 *
	 * @var array<int, array{0: string, 1: string, 2: array}>
	 */
	private array $logged = [];

	/**
	 * Fresh doubles for each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->mounts = $this->createMock(IUserMountCache::class);
		$this->events = $this->createMock(IEventDispatcher::class);
	}//end setUp()

	/**
	 * A handler over the doubles.
	 *
	 * @param FileAccountInterface|null $fileService The file account.
	 *
	 * @return FolderManagementHandler The handler.
	 */
	private function handler(?FileAccountInterface $fileService = null): FolderManagementHandler {
		$logger = $this->createMock(LoggerInterface::class);
		foreach (['warning', 'debug', 'error', 'info'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string $message, array $context = []) use ($level): void {
					$this->logged[] = [$level, $message, $context];
				}
			);
		}

		return new FolderManagementHandler(
			services: new FolderManagementHandlerServices(
				tree: new FolderTree($this->createMock(IRootFolder::class), $this->mounts),
				records: new FolderRecordMappers(
					$this->createMock(MagicMapperInterface::class),
					$this->createMock(RegisterMapperInterface::class),
					$this->createMock(RegisterFolderRecordsInterface::class)
				),
				caller: new FolderCaller(
					$this->createMock(IUserSession::class),
					$this->createMock(IGroupManager::class)
				),
				signals: new FolderSignals($logger, $this->events)
			),
			fileService: $fileService,
		);
	}//end handler()

	/**
	 * Call a private method of the handler, or of the collaborator it moved to.
	 *
	 * @param FolderManagementHandler $handler The handler.
	 * @param string $method The method.
	 * @param mixed ...$args Its arguments, by name.
	 *
	 * @return mixed What it returns.
	 */
	private function call(FolderManagementHandler $handler, string $method, mixed ...$args): mixed {
		$collaborators = [
			'isManagedFolder'        => 'managedCheck',
			'resolveSystemPrincipal' => 'bindActor',
			'logFolderAccessDenied'  => 'bindGuard',
		];
		$target        = $handler;
		if (isset($collaborators[$method]) === true) {
			$target = (new ReflectionProperty(FolderManagementHandler::class, $collaborators[$method]))->getValue($handler);
		}

		return (new ReflectionMethod($target, $method))->invoke($target, ...$args);
	}//end call()

	/**
	 * The logged lines of one level.
	 *
	 * @param string $level The level.
	 *
	 * @return array<int, array{0: string, 1: string, 2: array}> The lines.
	 */
	private function loggedAt(string $level): array {
		return array_values(array_filter($this->logged, static fn (array $line): bool => $line[0] === $level));
	}//end loggedAt()

	/**
	 * A mount whose path is the given one.
	 *
	 * @param string $path The path.
	 *
	 * @return ICachedMountFileInfo The mount.
	 */
	private function mountAt(string $path): ICachedMountFileInfo {
		$mount = $this->createMock(ICachedMountFileInfo::class);
		$mount->method('getPath')->willReturn($path);

		return $mount;
	}//end mountAt()

	// ------------------------------------------------------- managed folder

	/**
	 * A folder in any home's Open Registers tree is managed; elsewhere it is not.
	 *
	 * @return void
	 */
	public function testAManagedFolderIsOneInAnOpenRegistersTree(): void {
		$this->mounts->method('getMountsForFileId')->willReturnMap(
			[
				[12, null, [$this->mountAt('/anja/files/Open Registers/cases/u-1')]],
				[13, null, [$this->mountAt('/anja/files/Documents/u-1'), $this->mountAt('/openregister/files/Open Registers')]],
				[14, null, [$this->mountAt('/anja/files/Open Registers Old/u-1')]],
				[15, null, []],
			]
		);
		$handler = $this->handler();

		$this->assertTrue($this->call($handler, 'isManagedFolder', folderId: '12'));
		$this->assertTrue($this->call($handler, 'isManagedFolder', folderId: '13'));
		$this->assertFalse($this->call($handler, 'isManagedFolder', folderId: '14'));
		$this->assertFalse($this->call($handler, 'isManagedFolder', folderId: '15'));
	}//end testAManagedFolderIsOneInAnOpenRegistersTree()

	/**
	 * A non-numeric id is never managed, and the mount cache is not asked.
	 *
	 * @return void
	 */
	public function testANonNumericIdIsNotManaged(): void {
		$this->mounts->expects($this->never())->method('getMountsForFileId');

		$this->assertFalse($this->call($this->handler(), 'isManagedFolder', folderId: 'Open Registers/x'));
		$this->assertFalse($this->call($this->handler(), 'isManagedFolder', folderId: '-12'));
	}//end testANonNumericIdIsNotManaged()

	/**
	 * A mount cache that fails answers "not managed", logged at debug.
	 *
	 * @return void
	 */
	public function testAFailingMountCacheIsNotManaged(): void {
		$this->mounts->method('getMountsForFileId')->willThrowException(new Exception('cache down'));

		$this->assertFalse($this->call($this->handler(), 'isManagedFolder', folderId: '12'));
		$debug = $this->loggedAt('debug');
		$this->assertCount(1, $debug);
		$this->assertStringContainsString('Managed-folder lookup failed for 12: cache down', $debug[0][1]);
	}//end testAFailingMountCacheIsNotManaged()

	// ----------------------------------------------------- system principal

	/**
	 * The system principal is the file account's user; without an account it is nobody.
	 *
	 * @return void
	 */
	public function testTheSystemPrincipalIsTheFileAccountsUser(): void {
		$user = $this->createMock(IUser::class);
		$account = $this->createMock(FileAccountInterface::class);
		$account->method('getUser')->willReturn($user);

		$this->assertSame($user, $this->call($this->handler(fileService: $account), 'resolveSystemPrincipal'));
		$this->assertNull($this->call($this->handler(), 'resolveSystemPrincipal'));
	}//end testTheSystemPrincipalIsTheFileAccountsUser()

	/**
	 * A file account that cannot give its user gives nobody, with a warning.
	 *
	 * @return void
	 */
	public function testAnUnavailableSystemPrincipalIsNobody(): void {
		$account = $this->createMock(FileAccountInterface::class);
		$account->method('getUser')->willThrowException(new Exception('no account'));

		$this->assertNull($this->call($this->handler(fileService: $account), 'resolveSystemPrincipal'));
		$this->assertSame('[FolderManagementHandler] System principal unavailable: no account', $this->loggedAt('warning')[0][1]);
	}//end testAnUnavailableSystemPrincipalIsNobody()

	// --------------------------------------------------------- denial audit

	/**
	 * A denial whose audit event cannot be dispatched is warned about with folder, actor and reason.
	 *
	 * @return void
	 */
	public function testAFailedDenialAuditIsAWarningNamingTheDenial(): void {
		$this->events->expects($this->once())->method('dispatchTyped')->willThrowException(new Exception('audit table gone'));
		$actor = $this->createMock(IUser::class);
		$actor->method('getUID')->willReturn('anja');

		$this->call(
			$this->handler(),
			'logFolderAccessDenied',
			bind: new FolderBindRun(folderId: '42', actingUser: $actor, objectEntity: null),
			reason: 'not_readable'
		);

		$warning = $this->loggedAt('warning');
		$this->assertCount(1, $warning);
		$this->assertSame('[FolderManagementHandler] Failed to write folder_access_denied audit entry: audit table gone', $warning[0][1]);
		$this->assertSame('42', $warning[0][2]['folder']);
		$this->assertSame('anja', $warning[0][2]['actor']);
		$this->assertSame('not_readable', $warning[0][2]['reason']);
	}//end testAFailedDenialAuditIsAWarningNamingTheDenial()

	/**
	 * Without an acting user the denial names the system as actor.
	 *
	 * @return void
	 */
	public function testAFailedDenialAuditWithoutActorNamesTheSystem(): void {
		$this->events->method('dispatchTyped')->willThrowException(new Exception('x'));

		$this->call($this->handler(), 'logFolderAccessDenied', bind: new FolderBindRun(folderId: '7', actingUser: null, objectEntity: 'u-1'), reason: 'outside');

		$this->assertSame('system', $this->loggedAt('warning')[0][2]['actor']);
	}//end testAFailedDenialAuditWithoutActorNamesTheSystem()

	// -------------------------------------------------------- object folder

	/**
	 * An object folder that already exists in the register folder is reused.
	 *
	 * @return void
	 */
	public function testAnExistingObjectFolderIsReused(): void {
		$existing = $this->createMock(Folder::class);
		$register = $this->createMock(Folder::class);
		$register->method('get')->with('u-1')->willReturn($existing);
		$register->expects($this->never())->method('newFolder');

		$this->assertSame($existing, $this->call($this->handler(), 'createObjectFolderInRegister', registerFolder: $register, objectEntity: 'u-1'));
		$this->assertStringContainsString('Object folder already exists: u-1', $this->loggedAt('debug')[0][1]);
	}//end testAnExistingObjectFolderIsReused()

	/**
	 * A file where the object folder should be is refused, not used.
	 *
	 * @return void
	 */
	public function testAFileInPlaceOfTheObjectFolderIsRefused(): void {
		$register = $this->createMock(Folder::class);
		$register->method('get')->willReturn($this->createMock(File::class));
		$register->expects($this->never())->method('newFolder');

		$this->expectExceptionMessage('Object folder u-1 is a file, not a folder');
		$this->call($this->handler(), 'createObjectFolderInRegister', registerFolder: $register, objectEntity: 'u-1');
	}//end testAFileInPlaceOfTheObjectFolderIsRefused()

	/**
	 * An access denial while creating an object's folder reaches the caller.
	 *
	 * @return void
	 */
	public function testAnAccessDenialOnCreateEntityFolderReachesTheCaller(): void {
		$handler = $this->getMockBuilder(FolderManagementHandler::class)
			->disableOriginalConstructor()
			->onlyMethods(['createObjectFolderById'])
			->getMock();
		$services = new FolderManagementHandlerServices(
			tree: new FolderTree($this->createMock(IRootFolder::class), $this->mounts),
			records: new FolderRecordMappers(
				$this->createMock(MagicMapperInterface::class),
				$this->createMock(RegisterMapperInterface::class),
				$this->createMock(RegisterFolderRecordsInterface::class)
			),
			caller: new FolderCaller(
				$this->createMock(IUserSession::class),
				$this->createMock(IGroupManager::class)
			),
			signals: new FolderSignals($this->createMock(LoggerInterface::class), $this->events)
		);
		(new ReflectionProperty(FolderManagementHandler::class, 'services'))->setValue($handler, $services);
		$handler->method('createObjectFolderById')->willThrowException(new FolderAccessDeniedException('42'));

		$this->expectException(FolderAccessDeniedException::class);
		$handler->createEntityFolder(new ObjectEntity());
	}//end testAnAccessDenialOnCreateEntityFolderReachesTheCaller()
}//end class
