<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFileRightsInterface;
use OCA\OpenRegister\Service\Rbac\GrantManageGuard;
use OCA\OpenRegister\Service\Rbac\MountRefresh;
use OCA\OpenRegister\Service\Rbac\ShareGrantAttributes;
use OCA\OpenRegister\Service\Rbac\SharerFolderAccess;
use OCA\OpenRegister\Service\Rbac\SharerRights;
use OCA\OpenRegister\Service\Rbac\SharerViewMount;
use OCP\Files\Config\IMountProviderCollection;
use OCP\Files\Config\IUserMountCache;
use OCP\Files\Folder;
use OCP\Files\Mount\IMountManager;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\Share\IAttributes;
use OCP\Share\IManager;
use OCP\Share\IShare;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * How SharerFolderAccess ends the folder views of people who may no longer
 * share an object: a holder whose account is gone loses the view, a grant that
 * cannot be revoked does not keep the view alive, a view core refuses to delete
 * is logged and not counted, and allViews lists only sharer-access views.
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
 */
final class SharerFolderAccessEndingTest extends TestCase {

	/**
	 * Core's share manager.
	 *
	 * @var IManager&MockObject
	 */
	private IManager $shares;

	/**
	 * What was logged at warning level.
	 *
	 * @var list<string>
	 */
	private array $warnings = [];

	private function access(): SharerFolderAccess {
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturn(null);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(function (string $message): void {
			$this->warnings[] = $message;
		});

		return new SharerFolderAccess(
			shareManager: $this->shares,
			rights: new SharerRights(
				fileAccess: $this->createMock(ObjectFileRightsInterface::class),
				grantManage: $this->createMock(GrantManageGuard::class),
				userManager: $users,
				groupManager: $this->createMock(IGroupManager::class)
			),
			viewMount: new SharerViewMount(
				userManager: $users,
				mounts: new MountRefresh(
					providers: $this->createMock(IMountProviderCollection::class),
					cache: $this->createMock(IUserMountCache::class),
					manager: $this->createMock(IMountManager::class)
				)
			),
			logger: $logger
		);
	}

	protected function setUp(): void {
		parent::setUp();
		$this->shares = $this->createMock(IManager::class);
	}

	/**
	 * A user share from the openregister account, with or without the sharer-access mark.
	 *
	 * @param string $holder The account it is shared with.
	 * @param bool   $marked Whether it carries the sharer-access attribute.
	 *
	 * @return IShare&MockObject
	 */
	private function view(string $holder, bool $marked = true): IShare {
		$attributes = $this->createMock(IAttributes::class);
		$attributes->method('getAttribute')->willReturnMap([
			[ShareGrantAttributes::VERB_ATTRIBUTE_SCOPE, ShareGrantAttributes::SHARER_ACCESS_KEY, $marked],
		]);
		$view = $this->createMock(IShare::class);
		$view->method('getShareType')->willReturn(IShare::TYPE_USER);
		$view->method('getSharedBy')->willReturn('openregister');
		$view->method('getShareOwner')->willReturn('openregister');
		$view->method('getSharedWith')->willReturn($holder);
		$view->method('getAttributes')->willReturn($attributes);
		$view->method('getId')->willReturn('v-'.$holder);

		return $view;
	}

	public function testAHolderWhoseAccountIsGoneLosesTheViewAndTheGrantsMadeFromIt(): void {
		$view = $this->view('anna');
		$folder = $this->createMock(Folder::class);
		$view->method('getNode')->willReturn($folder);
		$grant = $this->createMock(IShare::class);
		$this->shares->method('shareProviderExists')->willReturnCallback(static fn (int $type): bool => $type === IShare::TYPE_LINK);
		$this->shares->expects($this->once())->method('getSharesBy')->with('anna', IShare::TYPE_LINK, $folder, false, -1)->willReturn([$grant]);
		$deleted = [];
		$this->shares->method('deleteShare')->willReturnCallback(static function (IShare $share) use (&$deleted): void {
			$deleted[] = $share;
		});

		$ended = $this->access()->endStaleViews(new ObjectEntity(), [$view]);

		$this->assertSame(1, $ended);
		$this->assertSame([$grant, $view], $deleted, 'The holder\'s link goes first, then the view itself.');
		$this->assertSame([], $this->warnings);
	}

	public function testAGrantThatCannotBeRevokedDoesNotKeepTheViewAlive(): void {
		$view = $this->view('anna');
		$view->method('getNode')->willThrowException(new RuntimeException('folder gone'));
		$this->shares->expects($this->once())->method('deleteShare')->with($view);

		$ended = $this->access()->endStaleViews(null, [$view]);

		$this->assertSame(1, $ended);
		$this->assertSame(['[SharerFolderAccess] Could not revoke every grant of a former sharer; the view still ends'], $this->warnings);
	}

	public function testAViewCoreWillNotDeleteIsLoggedAndNotCounted(): void {
		$view = $this->view('anna');
		$view->method('getNode')->willReturn($this->createMock(Folder::class));
		$this->shares->method('shareProviderExists')->willReturn(false);
		$this->shares->method('deleteShare')->willThrowException(new RuntimeException('locked'));

		$ended = $this->access()->endStaleViews(null, [$view]);

		$this->assertSame(0, $ended);
		$this->assertSame(['[SharerFolderAccess] Could not end a sharer view'], $this->warnings);
	}

	public function testAllViewsListsOnlyTheSharerAccessViews(): void {
		$marked = $this->view('anna');
		$plain  = $this->view('bart', false);
		$this->shares->expects($this->once())->method('getSharesBy')
			->with('openregister', IShare::TYPE_USER, null, false, -1)
			->willReturn([$plain, $marked]);

		$this->assertSame([$marked], $this->access()->allViews('openregister'));
	}
}
