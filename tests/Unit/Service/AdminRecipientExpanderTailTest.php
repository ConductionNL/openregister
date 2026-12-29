<?php

/**
 * Tail tests for AdminRecipientExpander: an instance without an admin group.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-a-report-can-go-to-all-administrators
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\AdminRecipientExpander;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The admins token: no admin group, admins with and without an address, and the cap.
 */
#[CoversClass(AdminRecipientExpander::class)]
final class AdminRecipientExpanderTailTest extends TestCase {

	/**
	 * Without an admin group only the configured addresses remain, with no note.
	 *
	 * @return void
	 */
	public function testAMissingAdminGroupAddsNobody(): void {
		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->once())->method('get')->with('admin')->willReturn(null);

		$this->assertSame(
			['recipients' => ['ops@example.org' => 'ops@example.org'], 'notes' => []],
			(new AdminRecipientExpander($groups))->expand(['ops@example.org', AdminRecipientExpander::TOKEN], 10)
		);
	}//end testAMissingAdminGroupAddsNobody()

	/**
	 * Admins are added in user-id order, those without an address are named in a note,
	 * and the list is cut at the cap with a note saying how many were left out.
	 *
	 * @return void
	 */
	public function testAdminsAreAddedInOrderSkippedAndCapped(): void {
		$group = $this->createMock(IGroup::class);
		$group->method('getUsers')->willReturn([
			$this->user(uid: 'carol', email: 'carol@example.org'),
			$this->user(uid: 'bob', email: ' '),
			$this->user(uid: 'alice', email: 'alice@example.org'),
		]);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('get')->with('admin')->willReturn($group);

		$this->assertSame(
			[
				'recipients' => ['ops@example.org' => 'ops@example.org', 'alice@example.org' => 'Name of alice'],
				'notes' => [
					'Administrators without an e-mail address were skipped: bob.',
					'1 recipients were left out, over the cap of 2.',
				],
			],
			(new AdminRecipientExpander($groups))->expand(['ops@example.org', AdminRecipientExpander::TOKEN], 2)
		);
	}//end testAdminsAreAddedInOrderSkippedAndCapped()

	/**
	 * A list within the cap is returned whole, without a note.
	 *
	 * @return void
	 */
	public function testAListWithinTheCapHasNoNote(): void {
		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->never())->method('get');

		$this->assertSame(
			['recipients' => ['a@example.org' => 'a@example.org', 'b@example.org' => 'b@example.org'], 'notes' => []],
			(new AdminRecipientExpander($groups))->expand(['a@example.org', 'b@example.org'], 2)
		);
	}//end testAListWithinTheCapHasNoNote()

	/**
	 * A user stub with an id, an address and a display name derived from the id.
	 *
	 * @param string $uid   The user id.
	 * @param string $email The address.
	 *
	 * @return IUser The stub.
	 */
	private function user(string $uid, string $email): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$user->method('getEMailAddress')->willReturn($email);
		$user->method('getDisplayName')->willReturn('Name of ' . $uid);
		return $user;
	}//end user()
}//end class
