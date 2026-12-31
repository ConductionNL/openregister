<?php

/**
 * How a condition reads the properties of the signed-in user.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\ConditionUserResolvers;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The user properties a condition may read, and what each answers when the user or the group manager is missing.
 */
#[CoversClass(\OCA\OpenRegister\Service\ConditionUserResolvers::class)]
final class ConditionUserResolversTest extends TestCase {
	/**
	 * A session whose user is the given one, or nobody.
	 *
	 * @param IUser|null $user The signed-in user.
	 *
	 * @return IUserSession
	 */
	private function session(?IUser $user): IUserSession {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return $session;
	}//end session()

	/**
	 * A user with an account name, an email address and a display name.
	 *
	 * @return IUser
	 */
	private function anna(): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anna');
		$user->method('getEMailAddress')->willReturn('anna@example.nl');
		$user->method('getDisplayName')->willReturn('Anna Jansen');

		return $user;
	}//end anna()

	/**
	 * Nobody signed in resolves to nothing, whatever is asked.
	 *
	 * @return void
	 */
	public function testNobodySignedInResolvesToNull(): void {
		$resolvers = new ConditionUserResolvers($this->session(null));
		$logger    = $this->createMock(LoggerInterface::class);

		self::assertNull($resolvers->userProperty('uid', $logger));
		self::assertNull($resolvers->userProperty('groups', $logger));
	}//end testNobodySignedInResolvesToNull()

	/**
	 * The account name, email address and display name come from the user.
	 *
	 * @return void
	 */
	public function testTheUserPropertiesAreRead(): void {
		$resolvers = new ConditionUserResolvers($this->session($this->anna()));
		$logger    = $this->createMock(LoggerInterface::class);

		self::assertSame('anna', $resolvers->userProperty('uid', $logger));
		self::assertSame('anna@example.nl', $resolvers->userProperty('email', $logger));
		self::assertSame('Anna Jansen', $resolvers->userProperty('displayName', $logger));
	}//end testTheUserPropertiesAreRead()

	/**
	 * The groups are the ids the group manager gives for the user.
	 *
	 * @return void
	 */
	public function testTheGroupsComeFromTheGroupManager(): void {
		$user    = $this->anna();
		$manager = $this->createMock(IGroupManager::class);
		$manager->expects($this->once())->method('getUserGroupIds')->with($user)->willReturn(['staff', 'council']);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$resolvers = new ConditionUserResolvers($this->session($user), $manager);

		self::assertSame(['staff', 'council'], $resolvers->userProperty('groups', $logger));
	}//end testTheGroupsComeFromTheGroupManager()

	/**
	 * Without a group manager the groups are empty and a warning says why.
	 *
	 * @return void
	 */
	public function testWithoutAGroupManagerTheGroupsAreEmptyAndWarned(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('[ConditionMatcher] $user.groups requested but no IGroupManager available')
		);

		$resolvers = new ConditionUserResolvers($this->session($this->anna()));

		self::assertSame([], $resolvers->userProperty('groups', $logger));
	}//end testWithoutAGroupManagerTheGroupsAreEmptyAndWarned()

	/**
	 * A group manager that fails gives empty groups and a warning that names the error.
	 *
	 * @return void
	 */
	public function testAFailingGroupManagerGivesEmptyGroupsAndAWarning(): void {
		$manager = $this->createMock(IGroupManager::class);
		$manager->method('getUserGroupIds')->willThrowException(new RuntimeException('backend down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('[ConditionMatcher] Failed to resolve $user.groups'),
			$this->callback(static fn (array $context): bool => ($context['error'] ?? null) === 'backend down')
		);

		$resolvers = new ConditionUserResolvers($this->session($this->anna()), $manager);

		self::assertSame([], $resolvers->userProperty('groups', $logger));
	}//end testAFailingGroupManagerGivesEmptyGroupsAndAWarning()
}//end class
