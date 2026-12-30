<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\Rbac\FolderShareAsk;
use OCA\OpenRegister\Service\Rbac\FolderShareKind;
use OCA\OpenRegister\Service\Rbac\GrantManageGuard;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFolderLookupInterface;
use OCA\OpenRegister\Service\Rbac\ObjectFolderShares;
use OCA\OpenRegister\Service\Rbac\ObjectShareSurface;
use OCA\OpenRegister\Service\Rbac\ObjectSharingContext;
use OCA\OpenRegister\Service\Rbac\SharerFolderAccess;
use OCP\Files\Folder;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Share\IManager;
use OCP\Share\IShare;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The share ObjectFolderShares prepares on an object's folder.
 *
 */
#[CoversClass(\OCA\OpenRegister\Service\Rbac\ObjectFolderShares::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\FolderShareAsk::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\FolderShareKind::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectShareSurface::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectSharingContext::class)]
final class ObjectFolderSharesTest extends TestCase {

	/**
	 * The folder lookup.
	 *
	 * @var ObjectFolderLookupInterface&MockObject
	 */
	private ObjectFolderLookupInterface&MockObject $folders;

	/**
	 * The share manager.
	 *
	 * @var IManager&MockObject
	 */
	private IManager&MockObject $shareManager;

	/**
	 * The sharer's folder access.
	 *
	 * @var SharerFolderAccess&MockObject
	 */
	private SharerFolderAccess&MockObject $sharerAccess;

	/**
	 * The user session.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $session;

	protected function setUp(): void {
		$this->folders      = $this->createMock(ObjectFolderLookupInterface::class);
		$this->shareManager = $this->createMock(IManager::class);
		$this->sharerAccess = $this->createMock(SharerFolderAccess::class);
		$this->session      = $this->createMock(IUserSession::class);
	}

	private function shares(): ObjectFolderShares {
		return new ObjectFolderShares(
			shares: new ObjectShareSurface(folders: $this->folders, shareManager: $this->shareManager, sharerAccess: $this->sharerAccess),
			context: new ObjectSharingContext(
				userSession: $this->session,
				groupManager: $this->createMock(IGroupManager::class),
				logger: $this->createMock(LoggerInterface::class),
			),
		);
	}

	private function signIn(string $uid): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->session->method('getUser')->willReturn($user);
	}

	private function ask(): FolderShareAsk {
		return new FolderShareAsk(object: new ObjectEntity(), kind: new FolderShareKind(type: IShare::TYPE_USER, permissions: 1));
	}

	public function testTheResolvedFolderIsReturned(): void {
		$folder = $this->createMock(Folder::class);
		$this->folders->method('getObjectFolder')->willReturn($folder);

		$this->assertSame($folder, $this->shares()->resolveFolder(object: new ObjectEntity()));
	}

	public function testAFolderLookupThatFailsOrIsNoFolderResolvesToNull(): void {
		$this->folders->method('getObjectFolder')->willReturnOnConsecutiveCalls(null, $this->throwException(new RuntimeException('gone')));

		$this->assertNull($this->shares()->resolveFolder(object: new ObjectEntity()));
		$this->assertNull($this->shares()->resolveFolder(object: new ObjectEntity()));
	}

	public function testAnOwnerShareIsMadeOnTheFolderInTheCallersName(): void {
		$folder = $this->createMock(Folder::class);
		$this->folders->method('getObjectFolder')->willReturn($folder);
		$this->signIn('alice');
		$share = $this->createMock(IShare::class);
		$this->shareManager->method('newShare')->willReturn($share);
		$share->expects($this->once())->method('setNode')->with($folder);
		$share->expects($this->once())->method('setShareType')->with(IShare::TYPE_USER);
		$share->expects($this->once())->method('setSharedBy')->with('alice');
		$share->expects($this->never())->method('setMailSend');
		$this->sharerAccess->expects($this->once())->method('ensureFor');

		$this->assertSame($share, $this->shares()->shareOnFolder(ask: $this->ask(), admittedAs: GrantManageGuard::AS_OWNER));
	}

	public function testWithoutASessionNoShareIsMade(): void {
		$this->folders->method('getObjectFolder')->willReturn($this->createMock(Folder::class));
		$this->session->method('getUser')->willReturn(null);
		$this->shareManager->expects($this->never())->method('newShare');

		$this->expectException(NotAuthorizedException::class);
		$this->shares()->shareOnFolder(ask: $this->ask());
	}

	public function testAnUnresolvableFolderIsRefused(): void {
		$this->folders->method('getObjectFolder')->willReturn(null);
		$this->signIn('alice');

		$this->expectException(InvalidArgumentException::class);
		$this->shares()->shareOnFolder(ask: $this->ask());
	}

	public function testAHolderWithoutACeilingIsRefused(): void {
		$this->folders->method('getObjectFolder')->willReturn($this->createMock(Folder::class));
		$this->signIn('bob');

		$this->expectException(NotAuthorizedException::class);
		$this->shares()->shareOnFolder(ask: $this->ask(), admittedAs: GrantManageGuard::AS_HOLDER);
	}
}
