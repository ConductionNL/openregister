<?php

/**
 * AdminRecipientExpander turns the `@admins` token into the addresses of the
 * admin group's members, names the members it skipped, and caps the list.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Service
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-a-report-can-go-to-all-administrators
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\AdminRecipientExpander;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the @admins recipient expansion.
 */
#[CoversClass(AdminRecipientExpander::class)]
class AdminRecipientExpanderTest extends TestCase {

	/**
	 * A user with a uid, a display name and an address.
	 *
	 * @param string      $uid     The uid.
	 * @param string|null $address The e-mail address, if any.
	 *
	 * @return IUser
	 */
	private function user(string $uid, ?string $address): IUser {
		$user = $this->createStub(originalClassName: IUser::class);
		$user->method('getUID')->willReturn(value: $uid);
		$user->method('getDisplayName')->willReturn(value: ucfirst(string: $uid));
		$user->method('getEMailAddress')->willReturn(value: $address);

		return $user;
	}//end user()

	/**
	 * An expander whose admin group holds the given users, or that has no admin group.
	 *
	 * @param IUser[]|null $admins The admin group's members; null for no group.
	 *
	 * @return AdminRecipientExpander
	 */
	private function expander(?array $admins): AdminRecipientExpander {
		$group = null;
		if ($admins !== null) {
			$group = $this->createStub(originalClassName: IGroup::class);
			$group->method('getUsers')->willReturn(value: $admins);
		}

		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('get')->with('admin')->willReturn(value: $group);

		return new AdminRecipientExpander(groups: $groups);
	}//end expander()

	/**
	 * The token becomes the admins' addresses in uid order, beside the plain recipients; members without one are named.
	 *
	 * @return void
	 */
	public function testTokenExpandsToAdminAddressesAndNamesTheSkipped(): void {
		$expander = $this->expander(admins: [
			$this->user(uid: 'zoe', address: 'zoe@example.org'),
			$this->user(uid: 'bob', address: '  '),
			$this->user(uid: 'ann', address: 'ann@example.org'),
			$this->user(uid: 'carl', address: null),
		]);

		$result = $expander->expand(configured: ['ops@example.org', AdminRecipientExpander::TOKEN], cap: 20);

		self::assertSame(
			expected: ['ops@example.org' => 'ops@example.org', 'ann@example.org' => 'Ann', 'zoe@example.org' => 'Zoe'],
			actual: $result['recipients']
		);
		self::assertSame(expected: ['Administrators without an e-mail address were skipped: bob, carl.'], actual: $result['notes']);
	}//end testTokenExpandsToAdminAddressesAndNamesTheSkipped()

	/**
	 * Without the token the admin group is never read and the list is kept as configured, once per address.
	 *
	 * @return void
	 */
	public function testWithoutTokenTheListStaysAsConfigured(): void {
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->expects($this->never())->method('get');

		$result = (new AdminRecipientExpander(groups: $groups))->expand(configured: ['a@example.org', 'a@example.org', 'b@example.org'], cap: 20);

		self::assertSame(expected: ['a@example.org' => 'a@example.org', 'b@example.org' => 'b@example.org'], actual: $result['recipients']);
		self::assertSame(expected: [], actual: $result['notes']);
	}//end testWithoutTokenTheListStaysAsConfigured()

	/**
	 * No admin group expands the token to nobody, without a note.
	 *
	 * @return void
	 */
	public function testNoAdminGroupExpandsToNobody(): void {
		$result = $this->expander(admins: null)->expand(configured: [AdminRecipientExpander::TOKEN], cap: 20);

		self::assertSame(expected: ['recipients' => [], 'notes' => []], actual: $result);
	}//end testNoAdminGroupExpandsToNobody()

	/**
	 * Over the cap, the first recipients are kept and the overflow is named.
	 *
	 * @return void
	 */
	public function testOverTheCapKeepsTheFirstAndNamesTheOverflow(): void {
		$expander = $this->expander(admins: [
			$this->user(uid: 'ann', address: 'ann@example.org'),
			$this->user(uid: 'bob', address: 'bob@example.org'),
		]);

		$result = $expander->expand(configured: ['ops@example.org', AdminRecipientExpander::TOKEN], cap: 2);

		self::assertSame(expected: ['ops@example.org' => 'ops@example.org', 'ann@example.org' => 'Ann'], actual: $result['recipients']);
		self::assertSame(expected: ['1 recipients were left out, over the cap of 2.'], actual: $result['notes']);
	}//end testOverTheCapKeepsTheFirstAndNamesTheOverflow()

	/**
	 * Exactly at the cap nothing is left out.
	 *
	 * @return void
	 */
	public function testAtTheCapNothingIsLeftOut(): void {
		$result = $this->expander(admins: null)->expand(configured: ['a@example.org', 'b@example.org'], cap: 2);

		self::assertCount(expectedCount: 2, haystack: $result['recipients']);
		self::assertSame(expected: [], actual: $result['notes']);
	}//end testAtTheCapNothingIsLeftOut()
}//end class
