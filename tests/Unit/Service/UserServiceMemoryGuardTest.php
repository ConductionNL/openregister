<?php

/**
 * UserService's memory-safe used-space lookup refuses to query when the process is already heavy.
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
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAvatarManager;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\L10N\IFactory;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\OpenRegister\Service\UserService
 * @uses   \OCA\OpenRegister\Service\User\UserAccountStores
 * @uses   \OCA\OpenRegister\Service\User\UserPlatform
 * @uses   \OCA\OpenRegister\Service\User\UserStorage
 */
class UserServiceMemoryGuardTest extends TestCase {

	/**
	 * Above 128 MB of real memory the lookup logs a warning, answers 0 and never touches the database.
	 *
	 * @return void
	 */
	public function testHighMemoryUsageShortCircuitsToZero(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->never())->method('getQueryBuilder');

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('warning')
			->with(
				'[UserService] Memory usage too high for quota calculation',
				$this->callback(static fn (array $ctx): bool => $ctx['user'] === 'alice' && $ctx['memory_usage'] > 128 * 1024 * 1024)
			);

		$service = new UserService(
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

		// Hold enough real memory to cross the 128 MB guard for the duration of the call.
		$ballast = str_repeat('x', 160 * 1024 * 1024);
		$method  = new \ReflectionMethod(UserService::class, 'getUsedSpaceMemorySafe');
		$result  = $method->invoke($service, 'alice');
		$this->assertSame(160 * 1024 * 1024, strlen($ballast));
		unset($ballast);

		$this->assertSame(0, $result);
	}//end testHighMemoryUsageShortCircuitsToZero()
}//end class
