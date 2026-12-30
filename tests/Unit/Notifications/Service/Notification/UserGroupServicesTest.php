<?php

/**
 * Unit tests for UserGroupServices.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use OCA\OpenRegister\Notifications\Service\Notification\UserGroupServices;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A user's group ids, or null for an unknown user or a failed read.
 */
class UserGroupServicesTest extends TestCase {

	/**
	 * A known user's group ids, as a list.
	 *
	 * @return void
	 */
	public function testAKnownUsersGroupIds(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$users = $this->createMock(originalClassName: IUserManager::class);
		$users->method('get')->with('anna')->willReturn($user);
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('getUserGroupIds')->with($user)->willReturn([3 => 'staff', 7 => 'admin']);

		$this->assertSame(expected: ['staff', 'admin'], actual: (new UserGroupServices(groupManager: $groups, userManager: $users))->groupIdsOf(userId: 'anna', logger: $this->createMock(originalClassName: LoggerInterface::class)));
	}//end testAKnownUsersGroupIds()

	/**
	 * An unknown user has no answer.
	 *
	 * @return void
	 */
	public function testAnUnknownUserGivesNull(): void {
		$users = $this->createMock(originalClassName: IUserManager::class);
		$users->method('get')->willReturn(null);

		$this->assertNull(actual: (new UserGroupServices(groupManager: $this->createMock(originalClassName: IGroupManager::class), userManager: $users))->groupIdsOf(userId: 'ghost', logger: $this->createMock(originalClassName: LoggerInterface::class)));
	}//end testAnUnknownUserGivesNull()

	/**
	 * A failed read is logged at debug level and gives null.
	 *
	 * @return void
	 */
	public function testAFailedReadIsLoggedAndGivesNull(): void {
		$users = $this->createMock(originalClassName: IUserManager::class);
		$users->method('get')->willThrowException(new RuntimeException('ldap down'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with('[NotificationPreferenceService] group membership read failed: ldap down');

		$this->assertNull(actual: (new UserGroupServices(groupManager: $this->createMock(originalClassName: IGroupManager::class), userManager: $users))->groupIdsOf(userId: 'anna', logger: $logger));
	}//end testAFailedReadIsLoggedAndGivesNull()
}//end class
