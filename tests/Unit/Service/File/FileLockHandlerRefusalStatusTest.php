<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Exception\FileActionRefusedException;
use OCA\OpenRegister\Service\File\FileLockHandler;
use OCA\OpenRegister\Service\File\FileSession;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * #14260: every lock refusal carries its HTTP status, whatever the lock
 * holder's name says. A holder called "required" used to turn a 423 rename
 * refusal into a 400, because the controller read the status off the message.
 */
#[CoversClass(\OCA\OpenRegister\Service\File\FileLockHandler::class)]
#[CoversClass(\OCA\OpenRegister\Exception\FileActionRefusedException::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FileSession::class)]
class FileLockHandlerRefusalStatusTest extends TestCase {

	private const KEY = 'openregister:file-lock:5';

	private function handler(string $caller, string $holder, bool $admin = false): FileLockHandler {
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->with(self::KEY)->willReturn([
			'lockedBy' => $holder,
			'lockedAt' => (new \DateTime('-5 minutes'))->format('c'),
			'expiresAt' => (new \DateTime('+25 minutes'))->format('c'),
		]);
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('createDistributed')->willReturn($cache);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($caller);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn($admin);

		return new FileLockHandler($factory, new FileSession($session, $groups, $this->createMock(LoggerInterface::class)));
	}//end handler()

	/**
	 * @return array<string, array{0: callable(FileLockHandler): mixed, 1: string, 2: bool, 3: int}>
	 */
	public static function refusals(): array {
		return [
			'lock held by "required"' => [static fn (FileLockHandler $h) => $h->lockFile(5), 'required', false, 423],
			'lock held by "already exists"' => [static fn (FileLockHandler $h) => $h->lockFile(5), 'already exists', false, 423],
			'modify held by "required"' => [static fn (FileLockHandler $h) => $h->assertCanModify(5), 'required', false, 423],
			'modify held by "administrators"' => [static fn (FileLockHandler $h) => $h->assertCanModify(5), 'administrators', false, 423],
			'unlock someone else\'s lock' => [static fn (FileLockHandler $h) => $h->unlockFile(5), 'alice', false, 403],
			'force without admin rights' => [static fn (FileLockHandler $h) => $h->unlockFile(5, true), 'bob', false, 403],
		];
	}//end refusals()

	#[DataProvider('refusals')]
	public function testTheRefusalCarriesItsStatus(callable $act, string $holder, bool $admin, int $status): void {
		try {
			$act($this->handler(caller: 'bob', holder: $holder, admin: $admin));
		} catch (FileActionRefusedException $e) {
			$this->assertSame($status, $e->getHttpStatus());
			$this->assertSame($status, $e->getCode());
			return;
		}

		$this->fail('Expected a FileActionRefusedException');
	}//end testTheRefusalCarriesItsStatus()

	public function testARefusalDefaultsTo400AndKeepsWhatCausedIt(): void {
		$cause = new \RuntimeException('below');
		$e = new FileActionRefusedException(message: 'File name is required', previous: $cause);

		$this->assertSame(400, $e->getHttpStatus());
		$this->assertSame('File name is required', $e->getMessage());
		$this->assertSame($cause, $e->getPrevious());
	}//end testARefusalDefaultsTo400AndKeepsWhatCausedIt()
}//end class
