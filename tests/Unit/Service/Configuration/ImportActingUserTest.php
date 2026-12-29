<?php

/**
 * Unit tests for ImportActingUser.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/import-resilient-per-entity-and-no-user-context/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Service\Configuration\ImportActingUser;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The acting user's precedence: session, first admin, any first user, none.
 */
class ImportActingUserTest extends TestCase {

	/** @var array<int, string> Every warning, in order. */
	private array $warnings = [];

	/** @var LoggerInterface&MockObject Records the warnings. */
	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		parent::setUp();
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->logger->method('warning')->willReturnCallback(
			function (string $message, array $context = []): void {
				$this->warnings[] = $message . ' ' . json_encode(array_keys($context));
			}
		);
	}//end setUp()

	private function user(string $uid): IUser&MockObject {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		return $user;
	}//end user()

	private function session(?IUser $user): IUserSession {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		return $session;
	}//end session()

	private function adminGroup(array|\Throwable|null $admins): IGroupManager {
		$groupManager = $this->createMock(IGroupManager::class);
		if ($admins instanceof \Throwable) {
			$groupManager->method('get')->willThrowException($admins);
		} else if ($admins === null) {
			$groupManager->method('get')->willReturn(null);
		} else {
			$group = $this->createMock(IGroup::class);
			$group->method('getUsers')->willReturn($admins);
			$groupManager->method('get')->with('admin')->willReturn($group);
		}

		return $groupManager;
	}//end adminGroup()

	private function users(array|\Throwable $found): IUserManager {
		$userManager = $this->createMock(IUserManager::class);
		if ($found instanceof \Throwable) {
			$userManager->method('search')->willThrowException($found);
		} else {
			$userManager->method('search')->with('', 1, 0)->willReturn($found);
		}

		return $userManager;
	}//end users()

	private function resolve(?IUserSession $session, ?IGroupManager $groups, ?IUserManager $users): ?IUser {
		return (new ImportActingUser(
			logger: $this->logger,
			userSession: $session,
			groupManager: $groups,
			userManager: $users
		))->resolve();
	}//end resolve()

	public function testTheSessionUserWinsOverAdminsAndUsers(): void {
		$alice = $this->user('alice');
		$root  = $this->user('root');
		$this->assertSame($alice, $this->resolve($this->session($alice), $this->adminGroup([$root]), $this->users([$root])));
		$this->assertSame([], $this->warnings);
	}//end testTheSessionUserWinsOverAdminsAndUsers()

	public function testWithoutASessionUserTheFirstAdminActs(): void {
		$root  = $this->user('root');
		$other = $this->user('other');
		$this->assertSame($root, $this->resolve($this->session(null), $this->adminGroup([$root, $other]), $this->users([$other])));
		$this->assertSame($root, $this->resolve(null, $this->adminGroup(['root' => $root]), null));
		$this->assertSame([], $this->warnings);
	}//end testWithoutASessionUserTheFirstAdminActs()

	public function testWithoutAdminsTheFirstUserFoundActs(): void {
		$bob = $this->user('bob');
		$this->assertSame($bob, $this->resolve(null, $this->adminGroup([]), $this->users(['bob' => $bob])));
		$this->assertSame($bob, $this->resolve(null, $this->adminGroup(null), $this->users([$bob])));
		$this->assertSame($bob, $this->resolve(null, null, $this->users([$bob])));
		$this->assertSame([], $this->warnings);
	}//end testWithoutAdminsTheFirstUserFoundActs()

	public function testAFailingAdminLookupIsLoggedAndFallsBackToAnyUser(): void {
		$bob = $this->user('bob');
		$this->assertSame($bob, $this->resolve(null, $this->adminGroup(new RuntimeException('ldap down')), $this->users([$bob])));
		$this->assertSame(
			['[ImportHandler] Failed to resolve admin acting user from admin group: ldap down ["file","line"]'],
			$this->warnings
		);
	}//end testAFailingAdminLookupIsLoggedAndFallsBackToAnyUser()

	public function testNobodyActsWhenNoUserIsResolvable(): void {
		$none = '[ImportHandler] No acting user resolvable for import - user-dependent ops (folders) may skip ["file","line"]';

		$this->assertNull($this->resolve(null, null, null));
		$this->assertNull($this->resolve($this->session(null), $this->adminGroup([]), $this->users([])));
		$this->assertNull($this->resolve(null, $this->adminGroup(null), $this->users(new RuntimeException('db down'))));

		$this->assertSame(
			[$none, $none, '[ImportHandler] Failed to resolve any fallback acting user: db down ["file","line"]', $none],
			$this->warnings
		);
	}//end testNobodyActsWhenNoUserIsResolvable()
}//end class
