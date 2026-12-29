<?php

/**
 * FlowRunActor: which enabled user a flow run acts as, and whether that user is an administrator.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\Nodes\FlowRunActor;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Service\Flow\Nodes\FlowRunActor
 */
final class FlowRunActorTest extends TestCase {

	/**
	 * The run-as user wins over the user who triggered the run.
	 *
	 * @return void
	 */
	public function testRunAsWinsOverTriggeredBy(): void {
		$actor = new FlowRunActor($this->usersWith(['bot' => true, 'alice' => true]), $this->createMock(IGroupManager::class));

		$user = $actor->user(['runAs' => ' bot ', 'triggeredBy' => 'alice'], $this->l10n());

		$this->assertSame('bot', $user->getUID());
	}//end testRunAsWinsOverTriggeredBy()

	/**
	 * Without a run-as user the run acts as whoever triggered it.
	 *
	 * @return void
	 */
	public function testWithoutRunAsTheTriggeringUserActs(): void {
		$actor = new FlowRunActor($this->usersWith(['alice' => true]), $this->createMock(IGroupManager::class));

		$user = $actor->user(['runAs' => '  ', 'triggeredBy' => 'alice'], $this->l10n());

		$this->assertSame('alice', $user->getUID());
	}//end testWithoutRunAsTheTriggeringUserActs()

	/**
	 * A run that names nobody is refused.
	 *
	 * @return void
	 */
	public function testARunActingAsNobodyIsRefused(): void {
		$actor = new FlowRunActor($this->usersWith([]), $this->createMock(IGroupManager::class));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('acts as nobody');

		$actor->user([], $this->l10n());
	}//end testARunActingAsNobodyIsRefused()

	/**
	 * A run acting as a disabled or unknown account is refused, naming the account.
	 *
	 * @return void
	 */
	public function testADisabledAccountIsRefused(): void {
		$actor = new FlowRunActor($this->usersWith(['carol' => false]), $this->createMock(IGroupManager::class));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('acts as "carol", which is not an enabled user account');

		$actor->user(['runAs' => 'carol'], $this->l10n());
	}//end testADisabledAccountIsRefused()

	/**
	 * Only an enabled, known user is returned by enabled().
	 *
	 * @return void
	 */
	public function testEnabledReturnsOnlyAnEnabledKnownUser(): void {
		$actor = new FlowRunActor($this->usersWith(['alice' => true, 'carol' => false]), $this->createMock(IGroupManager::class));

		$this->assertSame('alice', $actor->enabled(' alice ')?->getUID());
		$this->assertNull($actor->enabled('carol'));
		$this->assertNull($actor->enabled('nobody'));
	}//end testEnabledReturnsOnlyAnEnabledKnownUser()

	/**
	 * isAdmin() asks the group manager about the user's own uid.
	 *
	 * @return void
	 */
	public function testIsAdminAsksTheGroupManagerAboutTheUser(): void {
		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->once())->method('isAdmin')->with('alice')->willReturn(true);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');

		$this->assertTrue((new FlowRunActor($this->usersWith([]), $groups))->isAdmin($user));
	}//end testIsAdminAsksTheGroupManagerAboutTheUser()

	/**
	 * A user manager that knows the given uids, each enabled or not.
	 *
	 * @param array<string, bool> $accounts Uid => enabled.
	 *
	 * @return IUserManager
	 */
	private function usersWith(array $accounts): IUserManager {
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(
			function (string $uid) use ($accounts): ?IUser {
				if (array_key_exists($uid, $accounts) === false) {
					return null;
				}

				$user = $this->createMock(IUser::class);
				$user->method('getUID')->willReturn($uid);
				$user->method('isEnabled')->willReturn($accounts[$uid]);
				return $user;
			}
		);

		return $users;
	}//end usersWith()

	/**
	 * A translator that fills in its parameters and translates nothing.
	 *
	 * @return IL10N
	 */
	private function l10n(): IL10N {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters)
		);

		return $l10n;
	}//end l10n()
}//end class
