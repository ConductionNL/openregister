<?php

declare(strict_types=1);

/*
 * FileOwnershipHandler Unit Tests
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use Exception;
use OCA\OpenRegister\Files\Service\File\FileOwnershipHandler;
use OCA\OpenRegister\Files\Service\File\FileSharingHandlerInterface;
use OCA\OpenRegister\Files\Service\File\UserShareGrant;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Covers the system-account lookup, its creation, and the user-owned vs system-owned file and folder transfer.
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */
class FileOwnershipHandlerTest extends TestCase {

	/**
	 * @var IUserManager&MockObject
	 */
	private $userManager;

	/**
	 * @var IGroupManager&MockObject
	 */
	private $groupManager;

	/**
	 * @var IUserSession&MockObject
	 */
	private $userSession;

	/**
	 * @var LoggerInterface&MockObject
	 */
	private $logger;

	/**
	 * @var FileOwnershipHandler
	 */
	private FileOwnershipHandler $handler;

	/**
	 * Build the handler over mocked Nextcloud managers.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->userManager  = $this->createMock(IUserManager::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->userSession  = $this->createMock(IUserSession::class);
		$this->logger       = $this->createMock(LoggerInterface::class);
		$this->handler      = new FileOwnershipHandler($this->userManager, $this->groupManager, $this->userSession, $this->logger);
	}//end setUp()

	/**
	 * A user mock with a uid.
	 *
	 * @param string $uid The uid.
	 *
	 * @return IUser&MockObject
	 */
	private function user(string $uid): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		return $user;
	}//end user()

	/**
	 * An existing system account is returned and nothing is created.
	 *
	 * @return void
	 */
	public function testGetUserReturnsTheExistingSystemAccount(): void {
		$account = $this->user('openregister');
		$this->userManager->method('get')->willReturn($account);
		$this->userManager->expects($this->never())->method('createUser');

		$this->assertSame($account, $this->handler->getUser());
	}//end testGetUserReturnsTheExistingSystemAccount()

	/**
	 * A missing system account is created unlimited and put in the app group with the caller.
	 *
	 * @return void
	 */
	public function testGetUserCreatesTheAccountUnlimitedAndJoinsTheGroup(): void {
		$account = $this->user('openregister');
		$account->expects($this->once())->method('setQuota')->with('none');
		$caller = $this->user('alice');
		$group  = $this->createMock(IGroup::class);

		$this->userManager->method('get')->willReturn(null);
		$this->userManager->expects($this->once())->method('createUser')->willReturn($account);
		$this->groupManager->method('get')->willReturn(null);
		$this->groupManager->expects($this->once())->method('createGroup')->with('openregister')->willReturn($group);
		$this->userSession->method('getUser')->willReturn($caller);

		$added = [];
		$group->method('addUser')->willReturnCallback(function (IUser $u) use (&$added): void {
			$added[] = $u->getUID();
		});

		$this->assertSame($account, $this->handler->getUser());
		$this->assertSame(['openregister', 'alice'], $added);
	}//end testGetUserCreatesTheAccountUnlimitedAndJoinsTheGroup()

	/**
	 * A refused account creation is an exception.
	 *
	 * @return void
	 */
	public function testGetUserThrowsWhenTheAccountCannotBeCreated(): void {
		$this->userManager->method('get')->willReturn(null);
		$this->userManager->method('createUser')->willReturn(false);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Failed to create OpenRegister user account.');
		$this->handler->getUser();
	}//end testGetUserThrowsWhenTheAccountCannotBeCreated()

	/**
	 * The current user is whoever the session holds, or null.
	 *
	 * @return void
	 */
	public function testGetCurrentUserIsTheSessionUser(): void {
		$caller = $this->user('alice');
		$this->userSession->method('getUser')->willReturnOnConsecutiveCalls($caller, null);

		$this->assertSame($caller, $this->handler->getCurrentUser());
		$this->assertNull($this->handler->getCurrentUser());
	}//end testGetCurrentUserIsTheSessionUser()

	/**
	 * A file the caller can already write is left with its owner.
	 *
	 * @return void
	 */
	public function testAWritableFileKeepsItsOwner(): void {
		$file = $this->createMock(File::class);
		$file->method('isUpdateable')->willReturn(true);
		$file->expects($this->never())->method('getOwner');
		$sharing = $this->createMock(FileSharingHandlerInterface::class);
		$sharing->expects($this->never())->method('shareFileWithUser');

		$this->handler->transferFileOwnershipIfNeeded($file, $sharing);
	}//end testAWritableFileKeepsItsOwner()

	/**
	 * A read-only file owned by the caller moves to the system account and is shared back.
	 *
	 * @return void
	 */
	public function testAReadOnlyFileOwnedByTheCallerIsReownedAndSharedBack(): void {
		$file = $this->createMock(File::class);
		$file->method('isUpdateable')->willReturn(false);
		$file->method('getName')->willReturn('a.pdf');
		$file->method('getOwner')->willReturn($this->user('alice'));
		$file->method('getInternalPath')->willReturn('files/a.pdf');
		$storage = new class {
			public array $chowned = [];
			public function chown(string $path, string $uid): void {
				$this->chowned[] = [$path, $uid];
			}
		};
		$file->method('getStorage')->willReturn($storage);
		$this->userSession->method('getUser')->willReturn($this->user('alice'));
		$this->userManager->method('get')->willReturn($this->user('openregister'));

		$grants  = [];
		$sharing = $this->createMock(FileSharingHandlerInterface::class);
		$sharing->expects($this->once())->method('shareFileWithUser')->willReturnCallback(function (UserShareGrant $g) use (&$grants): void {
			$grants[] = $g->userId;
		});

		$this->handler->transferFileOwnershipIfNeeded($file, $sharing);

		$this->assertSame([['files/a.pdf', 'openregister']], $storage->chowned);
		$this->assertSame(['alice'], $grants);
	}//end testAReadOnlyFileOwnedByTheCallerIsReownedAndSharedBack()

	/**
	 * A file owned by somebody else is not re-owned.
	 *
	 * @return void
	 */
	public function testAFileOwnedByAnotherUserIsNotReowned(): void {
		$file = $this->createMock(File::class);
		$file->method('isUpdateable')->willReturn(false);
		$file->method('getOwner')->willReturn($this->user('bob'));
		$file->expects($this->never())->method('getStorage');
		$this->userSession->method('getUser')->willReturn($this->user('alice'));
		$this->userManager->method('get')->willReturn($this->user('openregister'));

		$this->handler->transferFileOwnershipIfNeeded($file);
	}//end testAFileOwnedByAnotherUserIsNotReowned()

	/**
	 * A node without an owner is skipped with a warning.
	 *
	 * @return void
	 */
	public function testANodeWithoutAnOwnerIsSkippedWithAWarning(): void {
		$folder = $this->createMock(Folder::class);
		$folder->method('getName')->willReturn('docs');
		$folder->method('getOwner')->willReturn(null);
		$folder->expects($this->never())->method('getStorage');
		$this->userSession->method('getUser')->willReturn($this->user('alice'));
		$this->userManager->method('get')->willReturn($this->user('openregister'));
		$this->logger->expects($this->once())->method('warning');

		$this->handler->transferFolderOwnershipIfNeeded($folder);
	}//end testANodeWithoutAnOwnerIsSkippedWithAWarning()

	/**
	 * Nobody signed in, or the caller being the system account, leaves the folder alone.
	 *
	 * @return void
	 */
	public function testNoCallerOrTheSystemCallerLeavesTheFolderAlone(): void {
		$folder = $this->createMock(Folder::class);
		$folder->expects($this->never())->method('getOwner');
		$this->userManager->method('get')->willReturn($this->user('openregister'));
		$this->userSession->method('getUser')->willReturnOnConsecutiveCalls(null, $this->user('openregister'));

		$this->handler->transferFolderOwnershipIfNeeded($folder);
		$this->handler->transferFolderOwnershipIfNeeded($folder);
	}//end testNoCallerOrTheSystemCallerLeavesTheFolderAlone()

	/**
	 * A folder owned by the caller is re-owned and shared back as a folder.
	 *
	 * @return void
	 */
	public function testAFolderOwnedByTheCallerIsSharedBackAsAFolder(): void {
		$folder = $this->createMock(Folder::class);
		$folder->method('getName')->willReturn('docs');
		$folder->method('getOwner')->willReturn($this->user('alice'));
		$folder->method('getInternalPath')->willReturn('files/docs');
		$folder->method('getStorage')->willReturn(new \stdClass());
		$this->userSession->method('getUser')->willReturn($this->user('alice'));
		$this->userManager->method('get')->willReturn($this->user('openregister'));

		$sharing = $this->createMock(FileSharingHandlerInterface::class);
		$sharing->expects($this->never())->method('shareFileWithUser');
		$sharing->expects($this->once())->method('shareFolderWithUser');

		$this->handler->transferFolderOwnershipIfNeeded($folder, $sharing);
	}//end testAFolderOwnedByTheCallerIsSharedBackAsAFolder()

	/**
	 * A failing transfer is logged and never thrown, so the file operation goes on.
	 *
	 * @return void
	 */
	public function testAFailingTransferIsLoggedNotThrown(): void {
		$folder = $this->createMock(Folder::class);
		$folder->method('getName')->willReturn('docs');
		$this->userSession->method('getUser')->willReturn($this->user('alice'));
		$this->userManager->method('get')->willThrowException(new Exception('boom'));
		$this->logger->expects($this->once())->method('error')->with($this->stringContains('boom'));

		$this->handler->transferFolderOwnershipIfNeeded($folder);
	}//end testAFailingTransferIsLoggedNotThrown()
}//end class
