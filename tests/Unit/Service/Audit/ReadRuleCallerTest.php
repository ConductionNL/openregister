<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use OCA\OpenRegister\Service\Audit\ReadRuleCaller;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The reader a read rule is matched against: whether it is an administrator
 * and which principals a rule entry may name for it, in the permission
 * check's order.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
 */
#[CoversClass(\OCA\OpenRegister\Service\Audit\ReadRuleCaller::class)]
class ReadRuleCallerTest extends TestCase {

	public function testAnAnonymousCallerHoldsPublicOnly(): void {
		$caller = new ReadRuleCaller(userId: null, groups: ['editors']);

		$this->assertSame(['public'], $caller->principals());
	}

	public function testASignedInCallerHoldsAuthenticatedTheOverrideSentinelItsGroupsAndPublicInOrder(): void {
		$caller = new ReadRuleCaller(userId: 'alice', groups: ['editors', 'admin']);

		$this->assertSame(['authenticated', '', 'editors', 'admin', 'public'], $caller->principals());
	}

	public function testGroupsKeyedByNameAreListedByValue(): void {
		$caller = new ReadRuleCaller(userId: 'alice', groups: ['first' => 'editors', 'second' => 'readers']);

		$this->assertSame(['authenticated', '', 'editors', 'readers', 'public'], $caller->principals());
	}

	public function testASignedInCallerWithoutGroupsHoldsAuthenticatedTheSentinelAndPublic(): void {
		$caller = new ReadRuleCaller(userId: 'alice');

		$this->assertSame(['authenticated', '', 'public'], $caller->principals());
	}

	public function testMembershipOfTheAdminGroupMakesAnAdministrator(): void {
		$this->assertTrue((new ReadRuleCaller(userId: 'alice', groups: ['editors', 'admin']))->isAdministrator());
		$this->assertFalse((new ReadRuleCaller(userId: 'alice', groups: ['editors', 'Admin']))->isAdministrator());
		$this->assertFalse((new ReadRuleCaller(userId: 'alice'))->isAdministrator());
	}

	public function testAnExplicitAnswerWinsOverTheGroups(): void {
		$this->assertFalse((new ReadRuleCaller(userId: 'alice', groups: ['admin'], administrator: false))->isAdministrator());
		$this->assertTrue((new ReadRuleCaller(userId: 'alice', groups: [], administrator: true))->isAdministrator());
	}
}
