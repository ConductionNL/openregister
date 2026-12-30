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
		$session = $this->createMock(IUserSession::class);
		$manager = $this->createMock(IGroupManager::class);
		$user    = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);
		$manager->method('getUserGroupIds')->willReturn($groups);

		return new StateFieldAudience($session, $manager);
	}//end audience()

	/**
	 * The key names the user and their sorted groups, so the same caller gets the same key.
	 *
	 * @return void
	 */
	public function testKeyNamesUserAndSortedGroups(): void {
		$this->assertSame('alice:admin,editors', $this->audience('alice', ['editors', 'admin'])->key());
		$this->assertSame('@anonymous', $this->audience(null)->key());
	}//end testKeyNamesUserAndSortedGroups()

	/**
	 * The condition document's `user` key carries the uid and groups, empty for an anonymous caller.
	 *
	 * @return void
	 */
	public function testUserKeyOfConditionDocument(): void {
		$this->assertSame(['uid' => 'alice', 'groups' => ['editors']], $this->audience('alice', ['editors'])->user());
		$this->assertSame(['uid' => '', 'groups' => []], $this->audience(null)->user());
	}//end testUserKeyOfConditionDocument()

	/**
	 * An entry without a usable `groups` clause applies to everyone.
	 *
	 * @return void
	 */
	public function testEntryWithoutGroupsAdmitsEveryone(): void {
		$anonymous = $this->audience(null);
		$this->assertTrue($anonymous->admits(['fields' => ['x']]));
		$this->assertTrue($anonymous->admits(['groups' => []]));
		$this->assertTrue($anonymous->admits(['groups' => 42]));
	}//end testEntryWithoutGroupsAdmitsEveryone()

	/**
	 * A `groups` clause admits members of a listed group and refuses others.
	 *
	 * @return void
	 */
	public function testGroupsClauseAdmitsOnlyMembers(): void {
		$this->assertTrue($this->audience('alice', ['editors'])->admits(['groups' => ['editors', 'other']]));
		$this->assertTrue($this->audience('alice', ['editors'])->admits(['groups' => 'editors']));
		$this->assertFalse($this->audience('bob', ['readers'])->admits(['groups' => ['editors']]));
		$this->assertFalse($this->audience('bob', ['readers'])->admits(['groups' => [7]]));
	}//end testGroupsClauseAdmitsOnlyMembers()

	/**
	 * The pseudo-groups: `public` admits everyone, `authenticated` only a signed-in user.
	 *
	 * @return void
	 */
	public function testPseudoGroups(): void {
		$this->assertTrue($this->audience(null)->admits(['groups' => ['public']]));
		$this->assertFalse($this->audience(null)->admits(['groups' => ['authenticated']]));
		$this->assertTrue($this->audience('alice')->admits(['groups' => ['authenticated']]));
	}//end testPseudoGroups()
}//end class
