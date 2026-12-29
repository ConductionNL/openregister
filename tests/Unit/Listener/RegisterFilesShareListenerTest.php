<?php

/**
 * Unit tests for RegisterFilesShareListener.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Event\RegisterUpdatedEvent;
use OCA\OpenRegister\Listener\RegisterFilesShareListener;
use OCA\OpenRegister\Service\File\FolderManagementHandler;
use OCA\OpenRegister\Service\File\RegisterFilesShare;
use OCA\OpenRegister\Service\File\RegisterFilesSharePolicy;
use OCP\EventDispatcher\Event;
use OCP\Files\Folder;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Share\IManager as IShareManager;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(RegisterFilesShareListener::class)]
#[UsesClass(RegisterFilesShare::class)]
#[UsesClass(RegisterFilesSharePolicy::class)]
#[UsesClass(RegisterUpdatedEvent::class)]
#[UsesClass(Register::class)]
#[UsesClass(Schema::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\JsonArrayColumn::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Register\RegisterSchemaIds::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\RegisterFilesShareRefusals::class)]
class RegisterFilesShareListenerTest extends TestCase {

	/**
	 * The session user at the moment each share was created.
	 *
	 * @var list<IUser|null>
	 */
	private array $userAtCreate = [];

	/**
	 * The session's current user.
	 *
	 * @var IUser|null
	 */
	private ?IUser $sessionUser = null;

	/**
	 * When set, finding the register folder throws this.
	 *
	 * @var \Throwable|null
	 */
	private ?\Throwable $folderFailure = null;

	/**
	 * The logger handed to the listener.
	 *
	 * @var LoggerInterface|null
	 */
	private ?LoggerInterface $listenerLogger = null;

	/**
	 * The listener over a real RegisterFilesShare with doubles behind it.
	 *
	 * @return RegisterFilesShareListener
	 */
	private function listener(): RegisterFilesShareListener {
		$folders = $this->createMock(FolderManagementHandler::class);
		$folders->method('getRegisterFolderById')->willReturnCallback(
			function (): Folder {
				if ($this->folderFailure !== null) {
					throw $this->folderFailure;
				}

				return $this->createMock(Folder::class);
			}
		);

		$schema = new Schema();
		$schema->setSlug('cases');
		$schema->setAuthorization(['read' => ['team']]);
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('findMultiple')->willReturn([$schema]);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('{"enabled": false}');

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturnCallback(fn (): ?IUser => $this->sessionUser);
		$session->method('setVolatileActiveUser')->willReturnCallback(
			function (?IUser $user): void {
				$this->sessionUser = $user;
			}
		);

		$manager = $this->createMock(IShareManager::class);
		$manager->method('getSharesBy')->willReturn([]);
		$manager->method('newShare')->willReturnCallback(fn (): IShare => $this->createMock(IShare::class));
		$manager->method('createShare')->willReturnCallback(
			function (IShare $share): IShare {
				$this->userAtCreate[] = $this->sessionUser;
				return $share;
			}
		);

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('groupExists')->willReturn(true);

		$share = new RegisterFilesShare(
			folders: $folders,
			refusals: new \OCA\OpenRegister\Service\File\RegisterFilesShareRefusals(
				schemas: $schemas,
				appConfig: $appConfig,
				groupManager: $groups
			),
			shareManager: $manager,
			logger: $this->createMock(LoggerInterface::class)
		);

		return new RegisterFilesShareListener(share: $share, userSession: $session, logger: ($this->listenerLogger ?? $this->createMock(LoggerInterface::class)));
	}//end listener()

	/**
	 * A register with the given filesShare setting.
	 *
	 * @param array<string, mixed>|null $setting The setting, or null for none.
	 *
	 * @return Register
	 */
	private function register(?array $setting): Register {
		$register = new Register();
		$register->setSchemas([1]);
		$configuration = [];
		if ($setting !== null) {
			$configuration['filesShare'] = $setting;
		}

		$register->setConfiguration($configuration);
		return $register;
	}//end register()

	/**
	 * Switching the setting on shares at once, without the saving user in the session, and restores that user.
	 *
	 * @return void
	 */
	public function testSwitchingOnSharesAtOnceWithoutTheSessionUser(): void {
		$admin             = $this->createMock(IUser::class);
		$this->sessionUser = $admin;

		$this->listener()->handle(
			new RegisterUpdatedEvent(newRegister: $this->register(setting: ['group' => 'team']), oldRegister: $this->register(setting: null))
		);

		self::assertSame([null], $this->userAtCreate);
		self::assertSame($admin, $this->sessionUser);
	}//end testSwitchingOnSharesAtOnceWithoutTheSessionUser()

	/**
	 * A save that leaves the setting as it was changes nothing.
	 *
	 * @return void
	 */
	public function testAnUnchangedSettingDoesNothing(): void {
		$setting = ['group' => 'team'];
		$this->listener()->handle(
			new RegisterUpdatedEvent(newRegister: $this->register(setting: $setting), oldRegister: $this->register(setting: $setting))
		);

		self::assertSame([], $this->userAtCreate);
	}//end testAnUnchangedSettingDoesNothing()

	/**
	 * A failing reconcile is logged as a warning and the session user is still restored.
	 *
	 * @return void
	 */
	public function testAFailingReconcileIsLoggedAndTheSessionUserRestored(): void {
		$admin                = $this->createMock(IUser::class);
		$this->sessionUser    = $admin;
		$this->folderFailure  = new \RuntimeException('disk gone');
		$this->listenerLogger = $this->createMock(LoggerInterface::class);
		$this->listenerLogger->expects($this->once())->method('warning')->with(
			'[RegisterFilesShareListener] reconcile failed',
			['register' => 7, 'exception' => 'disk gone']
		);

		$register = $this->register(setting: ['group' => 'team']);
		$register->setId(7);
		$this->listener()->handle(new RegisterUpdatedEvent(newRegister: $register, oldRegister: $this->register(setting: null)));

		self::assertSame([], $this->userAtCreate);
		self::assertSame($admin, $this->sessionUser);
	}//end testAFailingReconcileIsLoggedAndTheSessionUserRestored()

	/**
	 * Any other event is ignored.
	 *
	 * @return void
	 */
	public function testOtherEventsAreIgnored(): void {
		$this->listener()->handle(new Event());

		self::assertSame([], $this->userAtCreate);
	}//end testOtherEventsAreIgnored()
}//end class
