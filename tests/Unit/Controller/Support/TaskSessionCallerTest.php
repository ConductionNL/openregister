<?php

/**
 * The session caller of the task routes unit test
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\TaskSessionCaller;
use OCA\OpenRegister\Db\TaskInboxAudience;
use OCA\OpenRegister\Service\Task\TaskTemporalProjection;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Who asks the task routes: the session user, their groups and their admin standing, each fail-closed.
 */
#[CoversClass(TaskSessionCaller::class)]
#[UsesClass(TaskInboxAudience::class)]
#[UsesClass(TaskTemporalProjection::class)]
final class TaskSessionCallerTest extends TestCase {

	/**
	 * Without a session there is no acting identity.
	 *
	 * @return void
	 */
	public function testWithoutASessionThereIsNoUid(): void {
		$this->assertNull(actual: $this->caller(user: null)->uid());
	}//end testWithoutASessionThereIsNoUid()

	/**
	 * The session user's uid is the acting identity.
	 *
	 * @return void
	 */
	public function testTheSessionUsersUidIsTheActingIdentity(): void {
		$this->assertSame(expected: 'anna', actual: $this->caller(user: $this->user(uid: 'anna'))->uid());
	}//end testTheSessionUsersUidIsTheActingIdentity()

	/**
	 * The audience carries the caller's groups, admin standing and scope.
	 *
	 * @return void
	 */
	public function testTheAudienceCarriesGroupsAdminAndScope(): void {
		$user   = $this->user(uid: 'anna');
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->with($user)->willReturn(['staff', 'legal']);
		$groups->method('isAdmin')->with('anna')->willReturn(true);

		$audience = $this->caller(user: $user, groups: $groups)->audienceOf(uid: 'anna', scope: 'pool');

		$this->assertSame(expected: 'anna', actual: $audience->uid);
		$this->assertSame(expected: ['staff', 'legal'], actual: $audience->groupIds);
		$this->assertTrue(condition: $audience->isAdmin);
		$this->assertSame(expected: 'pool', actual: $audience->scope);
	}//end testTheAudienceCarriesGroupsAdminAndScope()

	/**
	 * Without a group backend, for another user, or when the backend fails, the audience has no groups and no admin standing.
	 *
	 * @return void
	 */
	public function testTheAudienceFailsClosed(): void {
		$user = $this->user(uid: 'anna');

		$none = $this->caller(user: $user, groups: null)->audienceOf(uid: 'anna', scope: 'assigned');
		$this->assertSame(expected: [], actual: $none->groupIds);
		$this->assertFalse(condition: $none->isAdmin);

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->willReturn(['staff']);
		$other = $this->caller(user: $user, groups: $groups)->audienceOf(uid: 'bram', scope: 'assigned');
		$this->assertSame(expected: [], actual: $other->groupIds);

		$failing = $this->createMock(IGroupManager::class);
		$failing->method('getUserGroupIds')->willThrowException(new RuntimeException('backend down'));
		$failing->method('isAdmin')->willThrowException(new RuntimeException('backend down'));
		$broken = $this->caller(user: $user, groups: $failing)->audienceOf(uid: 'anna', scope: 'assigned');
		$this->assertSame(expected: [], actual: $broken->groupIds);
		$this->assertFalse(condition: $broken->isAdmin);
	}//end testTheAudienceFailsClosed()

	/**
	 * A session user double with the given uid.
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
	 * A caller over a session with this user.
	 *
	 * @param IUser|null          $user   The session user, or null for none.
	 * @param IGroupManager|null  $groups The group backend, or null for none.
	 *
	 * @return TaskSessionCaller
	 */
	private function caller(?IUser $user, ?IGroupManager $groups = null): TaskSessionCaller {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new TaskSessionCaller(userSession: $session, groupManager: $groups, temporal: new TaskTemporalProjection());
	}//end caller()
}//end class
