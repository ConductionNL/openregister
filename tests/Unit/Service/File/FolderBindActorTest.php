<?php

/**
 * Unit tests for FolderBindActor.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FileAccountInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterFolderRecordsInterface;
use OCA\OpenRegister\Service\File\FolderBindActor;
use OCA\OpenRegister\Service\File\FolderManagementHandlerServices;
use OCA\OpenRegister\Service\SystemOperationContext;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\Config\IUserMountCache;
use OCP\Files\IRootFolder;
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
 * The user a folder bind acts as: the caller, else the session user, else (in a system scope) the file account.
 */
#[CoversClass(FolderBindActor::class)]
#[UsesClass(FolderManagementHandlerServices::class)]
#[UsesClass(SystemOperationContext::class)]
final class FolderBindActorTest extends TestCase {

	/**
	 * The session.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $session;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * How often the file account was asked for.
	 *
	 * @var int
	 */
	private int $accountAsked = 0;

	/**
	 * Build the session and logger mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->session = $this->createMock(IUserSession::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}

	/**
	 * Build the actor over a file account.
	 *
	 * @param mixed $account What the lazy file-account closure returns.
	 *
	 * @return FolderBindActor
	 */
	private function actor(mixed $account): FolderBindActor {
		$services = new FolderManagementHandlerServices(
			rootFolder: $this->createMock(IRootFolder::class),
			objectEntityMapper: $this->createMock(MagicMapperInterface::class),
			registerMapper: $this->createMock(RegisterMapperInterface::class),
			userSession: $this->session,
			groupManager: $this->createMock(IGroupManager::class),
			logger: $this->logger,
			eventDispatcher: $this->createMock(IEventDispatcher::class),
			mountCache: $this->createMock(IUserMountCache::class),
			folderRecorder: $this->createMock(RegisterFolderRecordsInterface::class),
		);

		return new FolderBindActor(
			$services,
			function () use ($account): mixed {
				$this->accountAsked++;
				return $account;
			}
		);
	}

	/**
	 * A file account whose user is the given one, or which throws.
	 *
	 * @param IUser|null $user The account user; null makes getUser() throw.
	 *
	 * @return FileAccountInterface
	 */
	private function account(?IUser $user): FileAccountInterface {
		$account = $this->createMock(FileAccountInterface::class);
		if ($user === null) {
			$account->method('getUser')->willThrowException(new RuntimeException('no openregister user'));
			return $account;
		}

		$account->method('getUser')->willReturn($user);
		return $account;
	}

	/**
	 * The caller's own user wins over the session.
	 *
	 * @return void
	 */
	public function testTheCurrentUserIsUsedFirst(): void {
		$current = $this->createMock(IUser::class);
		$this->session->expects($this->never())->method('getUser');

		$this->assertSame($current, $this->actor(null)->resolveActingUser($current));
	}

	/**
	 * Without a caller user, the session user acts.
	 *
	 * @return void
	 */
	public function testTheSessionUserIsTheFallback(): void {
		$sessionUser = $this->createMock(IUser::class);
		$this->session->method('getUser')->willReturn($sessionUser);

		$this->assertSame($sessionUser, $this->actor(null)->resolveActingUser(null));
		$this->assertSame(0, $this->accountAsked);
	}

	/**
	 * Outside a system scope, no user means no actor, and the file account is never asked.
	 *
	 * @return void
	 */
	public function testNoUserOutsideASystemScopeIsNoActor(): void {
		$principal = $this->createMock(IUser::class);

		$this->assertNull($this->actor($this->account($principal))->resolveActingUser(null));
		$this->assertSame(0, $this->accountAsked);
	}

	/**
	 * Inside a system scope with no user, the file account's user acts.
	 *
	 * @return void
	 */
	public function testASystemScopeActsAsTheFileAccount(): void {
		$principal = $this->createMock(IUser::class);
		$actor = $this->actor($this->account($principal));

		$resolved = (new SystemOperationContext())->run(static fn (): ?IUser => $actor->resolveActingUser(null));

		$this->assertSame($principal, $resolved);
		$this->assertSame(1, $this->accountAsked);
	}

	/**
	 * Inside a system scope, something that is not a file account yields no actor.
	 *
	 * @return void
	 */
	public function testASystemScopeWithoutAFileAccountIsNoActor(): void {
		$actor = $this->actor(new \stdClass());

		$this->assertNull((new SystemOperationContext())->run(static fn (): ?IUser => $actor->resolveActingUser(null)));
	}

	/**
	 * A file account that cannot give its user is logged and yields no actor.
	 *
	 * @return void
	 */
	public function testAnUnavailablePrincipalIsLoggedAndYieldsNoActor(): void {
		$actor = $this->actor($this->account(null));
		$this->logger->expects($this->once())->method('warning')->with(
			'[FolderManagementHandler] System principal unavailable: no openregister user',
			$this->anything()
		);

		$this->assertNull((new SystemOperationContext())->run(static fn (): ?IUser => $actor->resolveActingUser(null)));
	}
}
