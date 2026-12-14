<?php

/**
 * Unit tests for SearchGrammar::historyPredicate(), the entry point other
 * components read a history filter through.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Search;

use OCA\OpenRegister\Service\Search\HistoryPredicate;
use OCA\OpenRegister\Service\Search\SearchGrammar;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SearchGrammar::class)]
#[UsesClass(HistoryPredicate::class)]
final class SearchGrammarHistoryPredicateTest extends TestCase {

	public function testAWasEverFilterIsReadAsANarrowingPredicate(): void {
		$predicate = SearchGrammar::historyPredicate(['_was_ever' => ['status' => 'bezwaar']]);

		$this->assertInstanceOf(HistoryPredicate::class, $predicate);
		$this->assertTrue($predicate->narrows());
		$this->assertSame(['status'], $predicate->properties());
	}//end testAWasEverFilterIsReadAsANarrowingPredicate()

	public function testAQueryWithoutAHistoryFilterNarrowsNothing(): void {
		$this->assertFalse(SearchGrammar::historyPredicate(['_search' => 'x'])->narrows());
	}//end testAQueryWithoutAHistoryFilterNarrowsNothing()
}//end class
