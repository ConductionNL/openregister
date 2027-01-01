<?php

/**
 * Direct tests for PolicyMatch: the decision a winning rule pre-sets and the uuids recorded for the audit row.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\RedactionPolicy;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\RedactionPolicy\PolicyMatch;
use OCA\OpenRegister\Service\RedactionPolicy\TermRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\RedactionPolicy\PolicyMatch::class)]
#[UsesClass(\OCA\OpenRegister\Service\RedactionPolicy\TermRule::class)]
final class PolicyMatchTest extends TestCase {

	/**
	 * A winning rule from the always list pre-sets redact.
	 *
	 * @return void
	 */
	public function testAnAlwaysRuleRedacts(): void {
		$rule  = new TermRule(['uuid' => 'a-1', 'list' => TermRule::LIST_ALWAYS]);
		$match = new PolicyMatch($rule, [$rule]);

		$this->assertSame(PolicyMatch::DECISION_REDACT, $match->decision());
		$this->assertSame('redact', $match->decision());
	}//end testAnAlwaysRuleRedacts()

	/**
	 * A winning rule from the never list pre-sets release.
	 *
	 * @return void
	 */
	public function testANeverRuleReleases(): void {
		$rule  = new TermRule(['uuid' => 'n-1', 'list' => TermRule::LIST_NEVER]);
		$match = new PolicyMatch($rule, [$rule]);

		$this->assertSame(PolicyMatch::DECISION_RELEASE, $match->decision());
		$this->assertSame('release', $match->decision());
	}//end testANeverRuleReleases()

	/**
	 * Only the winning rule decides: other matched rules of the other list do not change the decision.
	 *
	 * @return void
	 */
	public function testOnlyTheWinningRuleDecides(): void {
		$always = new TermRule(['uuid' => 'a-1', 'list' => TermRule::LIST_ALWAYS]);
		$never  = new TermRule(['uuid' => 'n-1', 'list' => TermRule::LIST_NEVER]);

		$this->assertSame(PolicyMatch::DECISION_RELEASE, (new PolicyMatch($never, [$always, $never]))->decision());
		$this->assertSame(PolicyMatch::DECISION_REDACT, (new PolicyMatch($always, [$never, $always]))->decision());
	}//end testOnlyTheWinningRuleDecides()

	/**
	 * The audit row gets the uuid of every matched rule of both lists, in matched order, the winner included.
	 *
	 * @return void
	 */
	public function testMatchedUuidsKeepEveryMatchInOrder(): void {
		$first  = new TermRule(['uuid' => 'n-2', 'list' => TermRule::LIST_NEVER]);
		$second = new TermRule(['uuid' => 'a-7', 'list' => TermRule::LIST_ALWAYS]);
		$third  = new TermRule(['uuid' => 'a-3', 'list' => TermRule::LIST_ALWAYS]);

		$match = new PolicyMatch($second, [$first, $second, $third]);

		$this->assertSame(['n-2', 'a-7', 'a-3'], $match->matchedUuids());
		$this->assertSame($second, $match->rule);
		$this->assertSame([$first, $second, $third], $match->matched);
	}//end testMatchedUuidsKeepEveryMatchInOrder()

	/**
	 * With no matched rules recorded the audit list is empty, not the winner alone.
	 *
	 * @return void
	 */
	public function testNoMatchedRulesGiveNoUuids(): void {
		$rule = new TermRule(['uuid' => 'a-1', 'list' => TermRule::LIST_ALWAYS]);

		$this->assertSame([], (new PolicyMatch($rule, []))->matchedUuids());
	}//end testNoMatchedRulesGiveNoUuids()
}//end class
