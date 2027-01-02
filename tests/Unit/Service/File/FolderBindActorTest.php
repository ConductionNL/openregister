<?php

/**
 * FolderBindActor: the user a folder bind acts as, falling back to the system principal in a system operation.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FileAccountInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterFolderRecordsInterface;
use OCA\OpenRegister\Service\File\FolderBindActor;
use OCA\OpenRegister\Service\File\FolderCaller;
use OCA\OpenRegister\Service\File\FolderManagementHandlerServices;
use OCA\OpenRegister\Service\File\FolderRecordMappers;
use OCA\OpenRegister\Service\File\FolderSignals;
use OCA\OpenRegister\Service\File\FolderTree;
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

#[UsesClass(\OCA\OpenRegister\Service\File\FolderManagementHandlerServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[CoversClass(\OCA\OpenRegister\Service\File\FolderBindActor::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderRecordMappers::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderSignals::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderTree::class)]
final class FolderBindActorTest extends TestCase {

	/** @var IUserSession&MockObject */
	private IUserSession $session;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	/**
	 * Fresh session and logger.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->session = $this->createMock(IUserSession::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The actor, with the given file account (or anything else the closure hands back).
	 *
	 * @param mixed $fileAccount What the file-account closure returns.
	 * @param int $calls How often the closure may be called.
	 *
	 * @return FolderBindActor
	 */
	private function actor(mixed $fileAccount = null, int $calls = 0): FolderBindActor {
		$asked = 0;
		$test = $this;

		return new FolderBindActor(
			new FolderManagementHandlerServices(
				tree: new FolderTree(rootFolder: $this->createMock(IRootFolder::class), mountCache: $this->createMock(IUserMountCache::class)),
				records: new FolderRecordMappers(
					objectEntityMapper: $this->createMock(MagicMapperInterface::class),
					registerMapper: $this->createMock(RegisterMapperInterface::class),
					folderRecorder: $this->createMock(RegisterFolderRecordsInterface::class)
				),
				caller: new FolderCaller(userSession: $this->session, groupManager: $this->createMock(IGroupManager::class)),
				signals: new FolderSignals(logger: $this->logger, eventDispatcher: $this->createMock(IEventDispatcher::class))
			),
			static function () use (&$asked, $calls, $fileAccount, $test): mixed {
				$asked++;
				$test->assertLessThanOrEqual($calls, $asked, 'The file account was asked for outside a system operation');
				return $fileAccount;
			}
		);
	}//end actor()

	/**
	 * A user.
	 *
	 * @param string $uid The uid.
	 *
	 * @return IUser
	 */
	private function user(string $uid): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);

		return $user;
	}//end user()

	/**
	 * A given user is used as is.
	 *
	 * @return void
	 */
	public function testAGivenUserActs(): void {
		$alice = $this->user('alice');
		$this->session->expects($this->never())->method('getUser');

		$this->assertSame($alice, $this->actor()->resolveActingUser($alice));
	}//end testAGivenUserActs()

	/**
	 * Without one, the session user acts.
	 *
	 * @return void
	 */
	public function testTheSessionUserActs(): void {
		$bob = $this->user('bob');
		$this->session->method('getUser')->willReturn($bob);

		$this->assertSame($bob, $this->actor()->resolveActingUser(null));
	}//end testTheSessionUserActs()

	/**
	 * Without a session and outside a system operation, nobody acts and the system principal is not asked.
	 *
	 * @return void
	 */
	public function testNobodyActsOutsideASystemOperation(): void {
		$this->session->method('getUser')->willReturn(null);

		$this->assertNull($this->actor()->resolveActingUser(null));
	}//end testNobodyActsOutsideASystemOperation()

	/**
	 * In a system operation without a session, the file account's system principal acts.
	 *
	 * @return void
	 */
	public function testTheSystemPrincipalActsInASystemOperation(): void {
		$this->session->method('getUser')->willReturn(null);
		$system = $this->user('openregister');
		$account = $this->createMock(FileAccountInterface::class);
		$account->method('getUser')->willReturn($system);
		$actor = $this->actor($account, 1);

		$this->assertSame($system, (new SystemOperationContext())->run(static fn (): ?IUser => $actor->resolveActingUser(null)));
	}//end testTheSystemPrincipalActsInASystemOperation()

	/**
	 * In a system operation a signed-in user still acts, and the system principal is not asked.
	 *
	 * @return void
	 */
	public function testASessionUserActsInASystemOperationToo(): void {
		$bob = $this->user('bob');
		$this->session->method('getUser')->willReturn($bob);
		$actor = $this->actor($this->createMock(FileAccountInterface::class), 0);

		$this->assertSame($bob, (new SystemOperationContext())->run(static fn (): ?IUser => $actor->resolveActingUser(null)));
	}//end testASessionUserActsInASystemOperationToo()

	/**
	 * No file account, or one whose principal is unavailable (logged), means nobody acts.
	 *
	 * @return void
	 */
	public function testAnUnavailableSystemPrincipalMeansNobody(): void {
		$this->session->method('getUser')->willReturn(null);
		$account = $this->createMock(FileAccountInterface::class);
		$account->method('getUser')->willThrowException(new RuntimeException('no system user'));
		$this->logger->expects($this->once())->method('warning')->with(
			'[FolderManagementHandler] System principal unavailable: no system user',
			$this->anything()
		);
		$context = new SystemOperationContext();

		$withoutAccount = $this->actor(new \stdClass(), 1);
		$this->assertNull($context->run(static fn (): ?IUser => $withoutAccount->resolveActingUser(null)));

		$failing = $this->actor($account, 1);
		$this->assertNull($context->run(static fn (): ?IUser => $failing->resolveActingUser(null)));
	}//end testAnUnavailableSystemPrincipalMeansNobody()
}//end class
