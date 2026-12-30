<?php

/**
 * Unit tests for StateFieldAudience.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Service\Lifecycle\StateFieldAudience;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * The caller's `groups` admission and memo key.
 */
class StateFieldAudienceTest extends TestCase {

	/**
	 * An audience for a signed-in user in the given groups, or for an anonymous caller.
	 *
	 * @param string|null        $uid    The user id, null for anonymous.
	 * @param array<int, string> $groups The user's groups.
	 *
	 * @return StateFieldAudience
	 */
	private function audience(?string $uid, array $groups=[]): StateFieldAudience {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$manager = $this->createMock(originalClassName: IGroupManager::class);
		$user    = null;
		if ($uid !== null) {
			$user = $this->createMock(originalClassName: IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);
		$manager->method('getUserGroupIds')->willReturn($groups);

		return new StateFieldAudience(userSession: $session, groupManager: $manager);
	}//end audience()

	/**
	 * The key names the user and their sorted groups, so the same caller gets the same key.
	 *
	 * @return void
	 */
	public function testKeyNamesUserAndSortedGroups(): void {
		$this->assertSame(expected: 'alice:admin,editors', actual: $this->audience(uid: 'alice', groups: ['editors', 'admin'])->key());
		$this->assertSame(expected: '@anonymous', actual: $this->audience(uid: null)->key());
	}//end testKeyNamesUserAndSortedGroups()

	/**
	 * The condition document's `user` key carries the uid and groups, empty for an anonymous caller.
	 *
	 * @return void
	 */
	public function testUserKeyOfConditionDocument(): void {
		$this->assertSame(expected: ['uid' => 'alice', 'groups' => ['editors']], actual: $this->audience(uid: 'alice', groups: ['editors'])->user());
		$this->assertSame(expected: ['uid' => '', 'groups' => []], actual: $this->audience(uid: null)->user());
	}//end testUserKeyOfConditionDocument()

	/**
	 * An entry without a usable `groups` clause applies to everyone.
	 *
	 * @return void
	 */
	public function testEntryWithoutGroupsAdmitsEveryone(): void {
		$anonymous = $this->audience(uid: null);
		$this->assertTrue(condition: $anonymous->admits(['fields' => ['x']]));
		$this->assertTrue(condition: $anonymous->admits(['groups' => []]));
		$this->assertTrue(condition: $anonymous->admits(['groups' => 42]));
	}//end testEntryWithoutGroupsAdmitsEveryone()

	/**
	 * A `groups` clause admits members of a listed group and refuses others.
	 *
	 * @return void
	 */
	public function testGroupsClauseAdmitsOnlyMembers(): void {
		$this->assertTrue(condition: $this->audience(uid: 'alice', groups: ['editors'])->admits(['groups' => ['editors', 'other']]));
		$this->assertTrue(condition: $this->audience(uid: 'alice', groups: ['editors'])->admits(['groups' => 'editors']));
		$this->assertFalse(condition: $this->audience(uid: 'bob', groups: ['readers'])->admits(['groups' => ['editors']]));
		$this->assertFalse(condition: $this->audience(uid: 'bob', groups: ['readers'])->admits(['groups' => [7]]));
	}//end testGroupsClauseAdmitsOnlyMembers()

	/**
	 * The pseudo-groups: `public` admits everyone, `authenticated` only a signed-in user.
	 *
	 * @return void
	 */
	public function testPseudoGroups(): void {
		$this->assertTrue(condition: $this->audience(uid: null)->admits(['groups' => ['public']]));
		$this->assertFalse(condition: $this->audience(uid: null)->admits(['groups' => ['authenticated']]));
		$this->assertTrue(condition: $this->audience(uid: 'alice')->admits(['groups' => ['authenticated']]));
	}//end testPseudoGroups()
}//end class
