<?php

/**
 * Tests for keeping an existing sharer view current, and for mounting a new one within the request.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/object-level-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFileRightsInterface;
use OCA\OpenRegister\Service\Rbac\GrantManageGuard;
use OCA\OpenRegister\Service\Rbac\MountRefresh;
use OCA\OpenRegister\Service\Rbac\SharerFolderAccess;
use OCA\OpenRegister\Service\Rbac\SharerRights;
use OCA\OpenRegister\Service\Rbac\SharerViewMount;
use OCP\Constants;
use OCP\Files\Config\IMountProviderCollection;
use OCP\Files\Config\IUserMountCache;
use OCP\Files\Folder;
use OCP\Files\Mount\IMountManager;
use OCP\Files\Mount\IMountPoint;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Share\Exceptions\AlreadySharedException;
use OCP\Share\IAttributes;
use OCP\Share\IManager;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A view the caller already has follows their rights; a new view is mounted for them at once.
 */
#[CoversClass(\OCA\OpenRegister\Service\Rbac\SharerFolderAccess::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\MountRefresh::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ShareGrantAttributes::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\GrantCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\SharerRights::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\SharerViewMount::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class SharerFolderAccessViewKeptTest extends TestCase {

	private IManager&MockObject $shareManager;

	private IMountProviderCollection&MockObject $providers;

	private IMountManager&MockObject $mountManager;

	/**
	 * The mounts added to the mount manager, by mount point.
	 *
	 * @var string[]
	 */
	private array $added = [];

	/**
	 * Build the fakes: alice may read and add files, and is admitted as owner.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->added = [];
		$this->shareManager = $this->createMock(IManager::class);
		$this->providers = $this->createMock(IMountProviderCollection::class);
		$this->mountManager = $this->createMock(IMountManager::class);
		$this->mountManager->method('addMount')->willReturnCallback(
			function (IMountPoint $mount): void {
				$this->added[] = (string)$mount->getMountPoint();
			}
		);
	}//end setUp()

	/**
	 * The access service.
	 *
	 * @return SharerFolderAccess The service.
	 */
	private function access(): SharerFolderAccess {
		$fileAccess = $this->createMock(ObjectFileRightsInterface::class);
		$fileAccess->method('mayRead')->willReturn(true);
		$fileAccess->method('mayChangeFiles')->willReturnCallback(
			static fn (ObjectEntity $object, string $verb): bool => $verb === ObjectFileRightsInterface::ADD_FILES
		);
		$grantManage = $this->createMock(GrantManageGuard::class);
		$grantManage->method('admittedAs')->willReturn(GrantManageGuard::AS_OWNER);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(fn (string $uid): IUser => $this->user(uid: $uid));

		return new SharerFolderAccess(
			shareManager: $this->shareManager,
			rights: new SharerRights(
				fileAccess: $fileAccess,
				grantManage: $grantManage,
				userManager: $users,
				groupManager: $this->createMock(IGroupManager::class)
			),
			viewMount: new SharerViewMount(
				userManager: $users,
				mounts: new MountRefresh(providers: $this->providers, cache: $this->createMock(IUserMountCache::class), manager: $this->mountManager)
			),
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end access()

	/**
	 * A user.
	 *
	 * @param string $uid The uid.
	 *
	 * @return IUser The user.
	 */
	private function user(string $uid): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);

		return $user;
	}//end user()

	/**
	 * The object's folder, owned by the openregister account.
	 *
	 * @return Folder The folder.
	 */
	private function folder(): Folder {
		$folder = $this->createMock(Folder::class);
		$folder->method('getOwner')->willReturn($this->user(uid: 'openregister'));
		$folder->method('getId')->willReturn(42);

		return $folder;
	}//end folder()

	/**
	 * A marked view of the folder for a holder, carrying the given rights.
	 *
	 * @param string $holder      The holder.
	 * @param int    $permissions The rights it carries.
	 *
	 * @return IShare&MockObject The view.
	 */
	private function view(string $holder, int $permissions): IShare {
		$attributes = $this->createMock(IAttributes::class);
		$attributes->method('getAttribute')->willReturnCallback(
			static fn (string $scope, string $key): mixed => ($scope === 'openregister' && $key === 'sharerAccess') ? true : null
		);
		$view = $this->createMock(IShare::class);
		$view->method('getShareType')->willReturn(IShare::TYPE_USER);
		$view->method('getSharedBy')->willReturn('openregister');
		$view->method('getShareOwner')->willReturn('openregister');
		$view->method('getSharedWith')->willReturn($holder);
		$view->method('getAttributes')->willReturn($attributes);
		$view->method('getPermissions')->willReturn($permissions);

		return $view;
	}//end view()

	/**
	 * What alice's view carries: read and add, plus the share bit.
	 *
	 * @return int The rights.
	 */
	private static function aliceRights(): int {
		return (Constants::PERMISSION_READ | Constants::PERMISSION_UPDATE | Constants::PERMISSION_CREATE | Constants::PERMISSION_SHARE);
	}//end aliceRights()

	/**
	 * A view already carrying what its holder holds is left as it is, and no second view is made.
	 *
	 * @return void
	 */
	public function testAViewThatIsCurrentIsLeftAlone(): void {
		$view = $this->view(holder: 'alice', permissions: self::aliceRights());
		$view->expects($this->never())->method('setPermissions');
		$this->shareManager->method('getSharesBy')->willReturn([$this->view(holder: 'bob', permissions: Constants::PERMISSION_READ), $view]);
		$this->shareManager->expects($this->never())->method('updateShare');
		$this->shareManager->expects($this->never())->method('newShare');

		$this->access()->ensureFor(object: new ObjectEntity(), folder: $this->folder(), uid: 'alice', permissions: Constants::PERMISSION_READ);
	}//end testAViewThatIsCurrentIsLeftAlone()

	/**
	 * A view whose holder's rights changed is brought to what they hold now.
	 *
	 * @return void
	 */
	public function testAViewIsBroughtToTheRightsHeldNow(): void {
		$view = $this->view(holder: 'alice', permissions: (Constants::PERMISSION_READ | Constants::PERMISSION_SHARE));
		$view->expects($this->once())->method('setPermissions')->with(self::aliceRights());
		$this->shareManager->method('getSharesBy')->willReturn([$view]);
		$this->shareManager->expects($this->once())->method('updateShare')->with($view);
		$this->shareManager->expects($this->never())->method('newShare');

		$this->access()->ensureFor(object: new ObjectEntity(), folder: $this->folder(), uid: 'alice', permissions: Constants::PERMISSION_READ);
	}//end testAViewIsBroughtToTheRightsHeldNow()

	/**
	 * When core says the user already reaches the folder, no view is accepted or mounted.
	 *
	 * @return void
	 */
	public function testAUserWhoAlreadyReachesTheFolderGetsNoView(): void {
		$this->shareManager->method('getSharesBy')->willReturn([]);
		$new = $this->createMock(IShare::class);
		$new->method('newAttributes')->willReturn($this->createMock(IAttributes::class));
		$this->shareManager->method('newShare')->willReturn($new);
		$this->shareManager->method('createShare')->willThrowException(new AlreadySharedException('Already shared', $new));
		$this->shareManager->expects($this->never())->method('acceptShare');
		$this->providers->expects($this->never())->method('getMountsForUser');

		$this->access()->ensureFor(object: new ObjectEntity(), folder: $this->folder(), uid: 'alice', permissions: Constants::PERMISSION_READ);
	}//end testAUserWhoAlreadyReachesTheFolderGetsNoView()

	/**
	 * A new view is mounted for its holder at once, only for the folder's storage and only where it is not mounted yet.
	 *
	 * @return void
	 */
	public function testANewViewIsMountedOnceForItsFolder(): void {
		$this->shareManager->method('getSharesBy')->willReturn([]);
		$new = $this->createMock(IShare::class);
		$new->method('newAttributes')->willReturn($this->createMock(IAttributes::class));
		$this->shareManager->method('newShare')->willReturn($new);
		$this->shareManager->method('createShare')->willReturn($new);

		$fresh = $this->mount(point: '/alice/files/Zaak 12/', root: 42);
		$elsewhere = $this->mount(point: '/alice/files/Ander/', root: 7);
		$already = $this->mount(point: '/alice/files/Zaak 12 (2)/', root: 42);
		$this->providers->method('getMountsForUser')->willReturn([$fresh, $elsewhere, $already]);
		$this->mountManager->method('find')->willReturnCallback(
			fn (string $point): ?IMountPoint => ($point === '/alice/files/Zaak 12 (2)/' ? $already : null)
		);

		$this->access()->ensureFor(object: new ObjectEntity(), folder: $this->folder(), uid: 'alice', permissions: Constants::PERMISSION_READ);

		$this->assertSame(['/alice/files/Zaak 12/'], $this->added);
	}//end testANewViewIsMountedOnceForItsFolder()

	/**
	 * A mount at a point, over a storage root.
	 *
	 * @param string $point The mount point.
	 * @param int    $root  The storage root id.
	 *
	 * @return IMountPoint The mount.
	 */
	private function mount(string $point, int $root): IMountPoint {
		$mount = $this->createMock(IMountPoint::class);
		$mount->method('getMountPoint')->willReturn($point);
		$mount->method('getStorageRootId')->willReturn($root);

		return $mount;
	}//end mount()
}//end class
