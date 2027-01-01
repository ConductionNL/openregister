<?php

/**
 * Unit tests for SearchGrammar's parser, compiler and escape entry points.
 *
 * The history predicate entry point has its own test,
 * SearchGrammarHistoryPredicateTest.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Search;

use OCA\OpenRegister\Service\Search\SearchGrammar;
use OCA\OpenRegister\Service\Search\SearchTermNode;
use OCA\OpenRegister\Service\Search\SearchTermParser;
use OCA\OpenRegister\Service\Search\SearchTermSqlCompiler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SearchGrammar::class)]
#[UsesClass(SearchTermParser::class)]
#[UsesClass(SearchTermSqlCompiler::class)]
#[UsesClass(SearchTermNode::class)]
final class SearchGrammarTest extends TestCase {
	public function testTheTermParserIsTheBooleanParser(): void {
		$this->assertInstanceOf(SearchTermParser::class, SearchGrammar::termParser());
	}//end testTheTermParserIsTheBooleanParser()

	public function testEachCallGivesAFreshParser(): void {
		$this->assertNotSame(SearchGrammar::termParser(), SearchGrammar::termParser());
	}//end testEachCallGivesAFreshParser()

	public function testAPlainWordNeedsNoParsing(): void {
		$this->assertFalse(SearchGrammar::termParser()->needsParsing('bezwaar'));
	}//end testAPlainWordNeedsNoParsing()

	public function testAnOperatorNeedsParsing(): void {
		$this->assertTrue(SearchGrammar::termParser()->needsParsing('bezwaar OR beroep'));
	}//end testAnOperatorNeedsParsing()

	public function testTheTermCompilerIsTheSqlCompiler(): void {
		$this->assertInstanceOf(SearchTermSqlCompiler::class, SearchGrammar::termCompiler());
	}//end testTheTermCompilerIsTheSqlCompiler()

	public function testAParsedOrTermCompilesToAnOrGroupOfLeaves(): void {
		$node = SearchGrammar::termParser()->parse('bezwaar OR beroep');
		$sql  = SearchGrammar::termCompiler()->compile(
			$node,
			static fn (string $pattern, string $value): string => "x LIKE '$pattern'"
		);

		$this->assertSame("((x LIKE '%bezwaar%') OR (x LIKE '%beroep%'))", $sql);
	}//end testAParsedOrTermCompilesToAnOrGroupOfLeaves()

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function escapeCases(): array {
		return [
			'lowercases'           => ['Bezwaar', 'bezwaar'],
			'escapes percent'      => ['100%', '100\\%'],
			'escapes underscore'   => ['a_b', 'a\\_b'],
			'escapes backslash'    => ['a\\b', 'a\\\\b'],
			'lowercases multibyte' => ['ÉÉN', 'één'],
		];
	}//end escapeCases()

	#[DataProvider('escapeCases')]
	public function testLikeEscapeLowercasesAndEscapesWildcards(string $input, string $expected): void {
		$this->assertSame($expected, SearchGrammar::likeEscape($input));
	}//end testLikeEscapeLowercasesAndEscapesWildcards()
}//end class
