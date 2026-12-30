<?php

/**
 * Direct tests for DisplayNames: a uid resolves to the user's trimmed display name, or stays the uid.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notification;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Notification\DisplayNames;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Notification\DisplayNames::class)]
final class DisplayNamesTest extends TestCase {

	/**
	 * A known user resolves to the display name, trimmed.
	 *
	 * @return void
	 */
	public function testAKnownUserGivesTheTrimmedDisplayName(): void {
		$names = new DisplayNames($this->managerWith(['alice' => '  Alice de Vries ']));

		$this->assertSame('Alice de Vries', $names->forUid('alice'));
	}//end testAKnownUserGivesTheTrimmedDisplayName()

	/**
	 * A uid the user manager does not know stays the uid.
	 *
	 * @return void
	 */
	public function testAnUnknownUserStaysTheUid(): void {
		$names = new DisplayNames($this->managerWith(['alice' => 'Alice']));

		$this->assertSame('bob', $names->forUid('bob'));
	}//end testAnUnknownUserStaysTheUid()

	/**
	 * A user whose display name is blank stays the uid, not an empty string.
	 *
	 * @return void
	 */
	public function testABlankDisplayNameStaysTheUid(): void {
		$names = new DisplayNames($this->managerWith(['carol' => "  \t "]));

		$this->assertSame('carol', $names->forUid('carol'));
	}//end testABlankDisplayNameStaysTheUid()

	/**
	 * Without a user manager every uid is returned as given.
	 *
	 * @return void
	 */
	public function testWithoutAUserManagerTheUidIsReturned(): void {
		$this->assertSame('alice', (new DisplayNames(null))->forUid('alice'));
	}//end testWithoutAUserManagerTheUidIsReturned()

	/**
	 * An empty uid is returned as is, without asking the user manager.
	 *
	 * @return void
	 */
	public function testAnEmptyUidIsNotLookedUp(): void {
		$manager = $this->createMock(IUserManager::class);
		$manager->expects($this->never())->method('get');

		$this->assertSame('', (new DisplayNames($manager))->forUid(''));
	}//end testAnEmptyUidIsNotLookedUp()

	/**
	 * A user manager that knows the given uids, each with its display name.
	 *
	 * @param array<string, string> $names Uid => display name.
	 *
	 * @return IUserManager
	 */
	private function managerWith(array $names): IUserManager {
		$manager = $this->createMock(IUserManager::class);
		$manager->method('get')->willReturnCallback(
			function (string $uid) use ($names): ?IUser {
				if (array_key_exists($uid, $names) === false) {
					return null;
				}

				$user = $this->createMock(IUser::class);
				$user->method('getDisplayName')->willReturn($names[$uid]);
				return $user;
			}
		);

		return $manager;
	}//end managerWith()
}//end class
