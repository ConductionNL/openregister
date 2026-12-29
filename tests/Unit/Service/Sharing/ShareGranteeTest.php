<?php

/**
 * ShareGrantee: a user holds a share entry that names them or one of their groups with an asked permission.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sharing;

use OCA\OpenRegister\Service\Sharing\ShareGrantee;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ShareGrantee::class)]
final class ShareGranteeTest extends TestCase {

	/**
	 * An entry naming the user, or a group the user is in, with an asked permission is held.
	 *
	 * @return void
	 */
	public function testAnEntryForTheUserOrTheirGroupWithAnAskedPermissionIsHeld(): void {
		$grantee = new ShareGrantee(userId: 'ann', groups: ['staff', 'legal']);

		self::assertTrue($grantee->holdsAnyOf(entries: [['type' => 'user', 'id' => 'ann', 'permission' => 'edit']], permissions: ['read', 'edit']));
		self::assertTrue($grantee->holdsAnyOf(entries: [['type' => 'group', 'id' => 'legal', 'permission' => 'read']], permissions: ['read']));
		self::assertTrue(
			$grantee->holdsAnyOf(
				entries: [['type' => 'user', 'id' => 'bob', 'permission' => 'read'], ['type' => 'group', 'id' => 'staff', 'permission' => 'read']],
				permissions: ['read']
			)
		);
	}//end testAnEntryForTheUserOrTheirGroupWithAnAskedPermissionIsHeld()

	/**
	 * Another user, another group, another permission or a type mix-up is not held.
	 *
	 * @return void
	 */
	public function testAnEntryForSomeoneElseOrAnotherPermissionIsNotHeld(): void {
		$grantee = new ShareGrantee(userId: 'ann', groups: ['staff']);

		self::assertFalse($grantee->holdsAnyOf(entries: [['type' => 'user', 'id' => 'bob', 'permission' => 'read']], permissions: ['read']));
		self::assertFalse($grantee->holdsAnyOf(entries: [['type' => 'group', 'id' => 'legal', 'permission' => 'read']], permissions: ['read']));
		self::assertFalse($grantee->holdsAnyOf(entries: [['type' => 'user', 'id' => 'ann', 'permission' => 'read']], permissions: ['edit']));
		self::assertFalse($grantee->holdsAnyOf(entries: [['type' => 'group', 'id' => 'ann', 'permission' => 'read']], permissions: ['read']));
		self::assertFalse($grantee->holdsAnyOf(entries: [['type' => 'user', 'id' => 'staff', 'permission' => 'read']], permissions: ['read']));
		self::assertFalse($grantee->holdsAnyOf(entries: [], permissions: ['read']));
	}//end testAnEntryForSomeoneElseOrAnotherPermissionIsNotHeld()

	/**
	 * A grantee without a user id holds nothing, not even an entry with an empty id.
	 *
	 * @return void
	 */
	public function testAnAnonymousGranteeHoldsNothing(): void {
		$grantee = new ShareGrantee(userId: '', groups: ['staff']);

		self::assertFalse($grantee->holdsAnyOf(entries: [['type' => 'user', 'id' => '', 'permission' => 'read']], permissions: ['read']));
		self::assertFalse($grantee->holdsAnyOf(entries: [['type' => 'group', 'id' => 'staff', 'permission' => 'read']], permissions: ['read']));
	}//end testAnAnonymousGranteeHoldsNothing()
}//end class
