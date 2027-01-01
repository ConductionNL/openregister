<?php

/**
 * Unit tests for ExampleSetPeopleRefusals: what an example set's accounts and groups refuse before anything is written.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-accounts-and-groups-come-from-the-cast-and-are-never-taken-over-req-exs-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- fixtures named by their type.

use OCA\OpenRegister\Service\ExampleSet\ExampleSetAccounts;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetPeoplePlan;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetPeopleRefusals;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetVouchedAccounts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(ExampleSetPeopleRefusals::class)]
#[CoversClass(ExampleSetPeoplePlan::class)]
#[UsesClass(ExampleSetVouchedAccounts::class)]
final class ExampleSetPeopleRefusalsTest extends TestCase {
	private ExampleSetAccounts&MockObject $accounts;
	private ExampleSetPeopleRefusals $refusals;

	protected function setUp(): void {
		parent::setUp();
		$this->accounts = $this->createMock(ExampleSetAccounts::class);
		$this->refusals = new ExampleSetPeopleRefusals(accounts: $this->accounts);
	}//end setUp()

	private static function plan(array $people=[], array $groups=[], array $fragments=[]): array {
		return ['set' => 'demo', 'cast' => ['people' => $people, 'groups' => $groups], 'fragments' => $fragments];
	}//end plan()

	private static function nobodyVouched(): ExampleSetVouchedAccounts {
		return new ExampleSetVouchedAccounts(['users' => []], []);
	}//end nobodyVouched()

	public function testAPlanWithOnlyItsOwnPeopleAndGroupsIsNotRefused(): void {
		$this->accounts->method('userExists')->willReturn(false);
		$plan = self::plan(
			['ann' => ['uid' => 'ann', 'bsn' => '111222333', 'groups' => ['team']]],
			['team' => ['gid' => 'demo-team', 'subAdmins' => ['ann']]]
		);

		self::assertSame([], $this->refusals->refusals(plan: $plan, vouched: self::nobodyVouched()));
	}//end testAPlanWithOnlyItsOwnPeopleAndGroupsIsNotRefused()

	public function testTheAdministratorsGroupIsRefusedWhateverItsCase(): void {
		$this->accounts->method('userExists')->willReturn(false);
		$plan = self::plan([], ['admins' => ['gid' => 'Admin']]);

		$refusals = $this->refusals->refusals(plan: $plan, vouched: self::nobodyVouched());

		self::assertCount(1, $refusals);
		self::assertStringStartsWith('group "Admin": an example set never adds anyone to Nextcloud\'s administrators.', $refusals[0]);
	}//end testTheAdministratorsGroupIsRefusedWhateverItsCase()

	public function testASubAdminWithoutAnAccountIsRefused(): void {
		$this->accounts->method('userExists')->willReturn(false);
		$plan = self::plan(['bob' => ['groups' => []]], ['team' => ['gid' => 'demo-team', 'subAdmins' => ['bob', 'eve']]]);

		self::assertSame(
			[
				'group "demo-team": sub-admin "bob" is not a cast person with an account',
				'group "demo-team": sub-admin "eve" is not a cast person with an account',
			],
			$this->refusals->refusals(plan: $plan, vouched: self::nobodyVouched())
		);
	}//end testASubAdminWithoutAnAccountIsRefused()

	public function testAnExistingAccountIsRefusedUnlessTheSetOrTheAdministratorVouchesForIt(): void {
		$this->accounts->method('userExists')->willReturn(true);
		$plan = self::plan(['ann' => ['uid' => 'ann', 'groups' => []]]);

		$refused = $this->refusals->refusals(plan: $plan, vouched: self::nobodyVouched());
		self::assertCount(1, $refused);
		self::assertStringStartsWith('account "ann" exists and this set did not create it', $refused[0]);

		self::assertSame([], $this->refusals->refusals(plan: $plan, vouched: new ExampleSetVouchedAccounts(['users' => ['ann' => []]], [])));
		self::assertSame([], $this->refusals->refusals(plan: $plan, vouched: new ExampleSetVouchedAccounts(['users' => []], ['ann'])));
	}//end testAnExistingAccountIsRefusedUnlessTheSetOrTheAdministratorVouchesForIt()

	public function testTheElevenTest(): void {
		self::assertTrue(ExampleSetPeopleRefusals::passesElevenTest(bsn: '111222333'));
		self::assertTrue(ExampleSetPeopleRefusals::passesElevenTest(bsn: '123456782'));
		self::assertFalse(ExampleSetPeopleRefusals::passesElevenTest(bsn: '123456789'));
		self::assertFalse(ExampleSetPeopleRefusals::passesElevenTest(bsn: '12345678'));
		self::assertFalse(ExampleSetPeopleRefusals::passesElevenTest(bsn: '12345678a'));
	}//end testTheElevenTest()

	public function testGroupsWithSubAdminsReadsCastAndFragmentGroupsAndDropsEmptyOnes(): void {
		$plan = self::plan(
			[],
			['team' => ['subAdmins' => ['ann']], 'quiet' => ['gid' => 'quiet-group']],
			[['groups' => [['group' => 'app-admins', 'subAdmins' => ['bob', 7]], ['subAdmins' => ['carl']]]]]
		);

		self::assertSame(
			[['team', ['ann']], ['app-admins', ['bob', '7']]],
			(new ExampleSetPeoplePlan())->groupsWithSubAdmins(plan: $plan)
		);
	}//end testGroupsWithSubAdminsReadsCastAndFragmentGroupsAndDropsEmptyOnes()
}//end class
