<?php

declare(strict_types=1);

/**
 * UserService's memory-safe used-space lookup below the memory guard: the file-cache query path.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditEntryWriterInterface;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\User\UserAccountStores;
use OCA\OpenRegister\Service\User\UserPlatform;
use OCA\OpenRegister\Service\User\UserStorage;
use OCA\OpenRegister\Service\UserService;
use OCP\Accounts\IAccountManager;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAvatarManager;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\L10N\IFactory;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The memory guard only lets the query through in a light process, so the
 * getUsedSpaceMemorySafe() tests run in a separate PHP process.
 *
 * @covers \OCA\OpenRegister\Service\UserService
 * @uses   \OCA\OpenRegister\Service\User\UserAccountStores
 * @uses   \OCA\OpenRegister\Service\User\UserPlatform
 * @uses   \OCA\OpenRegister\Service\User\UserStorage
 */
class UserServiceUsedSpaceTest extends TestCase {

	/**
	 * Build the service around the given database and logger.
	 *
	 * @param IDBConnection   $db     The database connection mock
	 * @param LoggerInterface $logger The logger mock
	 *
	 * @return UserService
	 */
	private function makeService(IDBConnection $db, LoggerInterface $logger): UserService {
		return new UserService(
			directory: new UserAccountStores(
				userManager: $this->createMock(IUserManager::class),
				groupManager: $this->createMock(IGroupManager::class),
				accountManager: $this->createMock(IAccountManager::class),
				avatarManager: $this->createMock(IAvatarManager::class)
			),
			platform: new UserPlatform(
				userSession: $this->createMock(IUserSession::class),
				eventDispatcher: $this->createMock(IEventDispatcher::class),
				l10nFactory: $this->createMock(IFactory::class),
				logger: $logger
			),
			storage: new UserStorage(
				config: $this->createMock(IConfig::class),
				db: $db,
				auditTrailMapper: $this->createMock(AuditTrailMapper::class),
				secureRandom: $this->createMock(ISecureRandom::class),
				auditEntries: $this->createMock(AuditEntryWriterInterface::class)
			),
			organisationService: $this->createMock(OrganisationService::class)
		);
	}//end makeService()

	/**
	 * A database whose query builder answers the given row.
	 *
	 * @param array|false $row    The row fetch() returns
	 * @param array       $params Collects the named parameters the query binds
	 *
	 * @return IDBConnection&MockObject
	 */
	private function dbReturning(array|false $row, array &$params=[]): IDBConnection {
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(static fn ($a, $b): string => $a . '=' . $b);

		$result = $this->createMock(IResult::class);
		$result->method('fetch')->willReturn($row);
		$result->expects($this->once())->method('closeCursor');

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnCallback(
			static function ($value) use (&$params): string {
				$params[] = $value;
				return ':p' . count($params);
			}
		);
		$qb->expects($this->once())->method('select')->with('f.size')->willReturnSelf();
		$qb->expects($this->once())->method('from')->with('filecache', 'f')->willReturnSelf();
		$qb->expects($this->once())->method('innerJoin')
			->with('f', 'mounts', 'm', 'f.storage=m.storage_id')->willReturnSelf();
		$qb->method('where')->willReturnSelf();
		$qb->method('andWhere')->willReturnSelf();
		$qb->expects($this->once())->method('setMaxResults')->with(1)->willReturnSelf();
		$qb->expects($this->once())->method('executeQuery')->willReturn($result);

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);
		return $db;
	}//end dbReturning()

	/**
	 * Invoke a private method of the service.
	 *
	 * @param UserService $service The service
	 * @param string      $name    The method name
	 * @param string      $userId  The user id argument
	 *
	 * @return mixed
	 */
	private function invoke(UserService $service, string $name, string $userId): mixed {
		$method = new \ReflectionMethod(UserService::class, $name);
		return $method->invoke($service, $userId);
	}//end invoke()

	/**
	 * A numeric size on the home storage root is the used space; the query binds the user's mount.
	 *
	 * @return void
	 */
	public function testFetchHomeStorageRootSizeReturnsNumericSize(): void {
		$params  = [];
		$service = $this->makeService(
			db: $this->dbReturning(['size' => '4096'], $params),
			logger: $this->createMock(LoggerInterface::class)
		);

		$this->assertSame(4096, $this->invoke($service, 'fetchHomeStorageRootSize', 'alice'));
		$this->assertSame(['alice', '', '/alice/'], $params);
	}//end testFetchHomeStorageRootSizeReturnsNumericSize()

	/**
	 * No row, a row without size, or a non-numeric size all answer null.
	 *
	 * @return void
	 */
	public function testFetchHomeStorageRootSizeReturnsNullWithoutNumericSize(): void {
		foreach ([false, ['other' => 1], ['size' => 'unknown']] as $row) {
			$service = $this->makeService(
				db: $this->dbReturning($row),
				logger: $this->createMock(LoggerInterface::class)
			);
			$this->assertNull($this->invoke($service, 'fetchHomeStorageRootSize', 'bob'));
		}
	}//end testFetchHomeStorageRootSizeReturnsNullWithoutNumericSize()

	/**
	 * Below the guard, a stored size is returned as-is without any log.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testUsedSpaceReturnsStoredSizeBelowMemoryGuard(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');
		$logger->expects($this->never())->method('info');

		$service = $this->makeService(db: $this->dbReturning(['size' => 12345]), logger: $logger);

		$this->assertSame(12345, $this->invoke($service, 'getUsedSpaceMemorySafe', 'alice'));
	}//end testUsedSpaceReturnsStoredSizeBelowMemoryGuard()

	/**
	 * Below the guard, a missing size logs the fallback and answers 0.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testUsedSpaceFallsBackToZeroWhenNoSizeStored(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')
			->with('[UserService] Using fallback quota calculation for user: carol', $this->isType('array'));
		$logger->expects($this->never())->method('warning');

		$service = $this->makeService(db: $this->dbReturning(false), logger: $logger);

		$this->assertSame(0, $this->invoke($service, 'getUsedSpaceMemorySafe', 'carol'));
	}//end testUsedSpaceFallsBackToZeroWhenNoSizeStored()

	/**
	 * Below the guard, any throwable from the query degrades to a warning and 0.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testUsedSpaceSwallowsThrowableIntoZero(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willThrowException(new \Error('driver gone'));

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with(
				'[UserService] Memory-safe quota calculation failed for user: dave',
				$this->callback(static fn (array $ctx): bool => $ctx['exception'] === 'driver gone')
			);

		$service = $this->makeService(db: $db, logger: $logger);

		$this->assertSame(0, $this->invoke($service, 'getUsedSpaceMemorySafe', 'dave'));
	}//end testUsedSpaceSwallowsThrowableIntoZero()
}//end class
