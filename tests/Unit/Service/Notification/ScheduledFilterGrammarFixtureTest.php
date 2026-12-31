<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Notification;

use OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterGrammar;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The grammar fixture hydra gate-18 check (c) reads is ScheduledFilterGrammar's
 * (notification-scheduled-filter-grammar task 5.3).
 *
 * `tests/fixtures/notifications/scheduled_filter_grammar.json` is the copy of
 * ConductionNL/.github `hydra-gates/scripts/lib/fixtures/scheduled_filter_grammar.json`.
 * When an operator or a combinator changes here, this test fails until the
 * fixture is regenerated, and the regenerated file goes to the gate as well,
 * so the gate and the parser cannot drift apart silently.
 */
#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterGrammar::class)]
final class ScheduledFilterGrammarFixtureTest extends TestCase {

	public function testTheGateFixtureIsTheGrammar(): void {
		$fixture = json_decode(
			(string)file_get_contents(__DIR__ . '/../../../fixtures/notifications/scheduled_filter_grammar.json'),
			true,
			flags: JSON_THROW_ON_ERROR
		);

		$this->assertSame(ScheduledFilterGrammar::OPERATORS, $fixture['operators']);
		$this->assertSame(ScheduledFilterGrammar::MEMBERSHIP_OPERATORS, $fixture['membershipOperators']);
		$this->assertSame(ScheduledFilterGrammar::DURATION_OPERATORS, $fixture['durationOperators']);
		$this->assertSame(ScheduledFilterGrammar::INSTANT_OPERATORS, $fixture['instantOperators']);
		$this->assertSame(ScheduledFilterGrammar::SCALAR_OPERATORS, $fixture['scalarOperators']);
		$this->assertSame(ScheduledFilterGrammar::COMBINATORS, $fixture['combinators']);
		$this->assertSame(ScheduledFilterGrammar::MAX_DEPTH, $fixture['maxDepth']);
		$this->assertSame(ScheduledFilterGrammar::INSTANT_NOW, $fixture['instantNow']);
	}
}
