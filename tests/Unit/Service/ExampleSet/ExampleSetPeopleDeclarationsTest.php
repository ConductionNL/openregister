<?php

/**
 * Unit tests for the groups, memberships and service accounts an example set plan declares.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-accounts-and-groups-come-from-the-cast-and-are-never-taken-over-req-exs-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\ExampleSet\ExampleSetPeoplePlan;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ExampleSetPeoplePlan::class)]
final class ExampleSetPeopleDeclarationsTest extends TestCase {

	/**
	 * @return array<string, mixed>
	 */
	private static function plan(): array {
		return [
			'cast' => [
				'groups' => [
					'clerks' => ['gid' => 'wilgenboom-clerks', 'displayName' => 'Clerks'],
					'bare' => [],
				],
				'people' => [
					'anna' => ['uid' => 'anna', 'groups' => ['clerks', 'bare']],
					'bram' => ['uid' => 'bram', 'groups' => 'clerks'],
					'cor' => ['uid' => 'cor'],
				],
			],
			'fragments' => [
				[
					'groups' => [
						['group' => 'wilgenboom-clerks', 'displayName' => 'Ignored', 'members' => ['cor', 'anna']],
						['group' => 'frag-group', 'displayName' => 'Fragment group', 'members' => ['bram']],
						['group' => '', 'displayName' => 'Nameless'],
					],
					'serviceAccounts' => [
						['key' => 'bot', 'uid' => 'svc-bot', 'displayName' => 'Bot', 'groups' => ['svc-group', 'frag-group']],
					],
				],
				['groups' => []],
			],
		];
	}

	public function testTheCastGroupsAreDeclaredByGidWithTheirDisplayName(): void {
		$groups = (new ExampleSetPeoplePlan())->declaredGroups(self::plan());

		$this->assertSame('Clerks', $groups['wilgenboom-clerks']);
	}

	public function testACastGroupWithoutAGidIsKeyedByItsKeyAndHasAnEmptyName(): void {
		$groups = (new ExampleSetPeoplePlan())->declaredGroups(self::plan());

		$this->assertArrayHasKey('bare', $groups);
		$this->assertSame('', $groups['bare']);
	}

	public function testAFragmentGroupIsAddedButNeverRenamesACastGroup(): void {
		$groups = (new ExampleSetPeoplePlan())->declaredGroups(self::plan());

		$this->assertSame('Fragment group', $groups['frag-group']);
		$this->assertSame('Clerks', $groups['wilgenboom-clerks']);
		$this->assertArrayNotHasKey('', $groups);
	}

	public function testAGroupOnlyAServiceAccountNamesIsDeclaredWithAnEmptyName(): void {
		$groups = (new ExampleSetPeoplePlan())->declaredGroups(self::plan());

		$this->assertSame('', $groups['svc-group']);
		$this->assertSame('Fragment group', $groups['frag-group']);
	}

	public function testMembershipsComeFromTheCastTheFragmentsAndTheServiceAccounts(): void {
		$pairs = (new ExampleSetPeoplePlan())->declaredMemberships(self::plan());

		$this->assertEqualsCanonicalizing(
			[
				['wilgenboom-clerks', 'anna'],
				['bare', 'anna'],
				['wilgenboom-clerks', 'bram'],
				['wilgenboom-clerks', 'cor'],
				['frag-group', 'bram'],
				['svc-group', 'svc-bot'],
				['frag-group', 'svc-bot'],
			],
			$pairs
		);
	}

	public function testAMembershipDeclaredTwiceIsListedOnce(): void {
		$pairs = (new ExampleSetPeoplePlan())->declaredMemberships(self::plan());

		$this->assertCount(7, $pairs);
		$this->assertSame(array_values($pairs), $pairs);
	}

	public function testAPersonWithoutGroupsDeclaresNoCastMembership(): void {
		$plan = self::plan();
		$plan['fragments'] = [];

		$pairs = (new ExampleSetPeoplePlan())->declaredMemberships($plan);

		$this->assertNotContains(['wilgenboom-clerks', 'cor'], $pairs);
		$this->assertCount(3, $pairs);
	}

	public function testServiceAccountsAreCollectedFromEveryFragment(): void {
		$plan = self::plan();
		$plan['fragments'][] = ['groups' => [], 'serviceAccounts' => [['key' => 'sync', 'uid' => 'svc-sync', 'displayName' => 'Sync', 'groups' => []]]];

		$accounts = (new ExampleSetPeoplePlan())->serviceAccounts($plan);

		$this->assertSame(['svc-bot', 'svc-sync'], array_column($accounts, 'uid'));
	}
}
