<?php

/**
 * Direct test of a search term node: how the tree is built and the LIKE pattern a term gives.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Search
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Search;

use OCA\OpenRegister\Service\Search\SearchTermLiteral;
use OCA\OpenRegister\Service\Search\SearchTermNode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins SearchTermNode's builders, likeEscape() and likePattern().
 */
class SearchTermNodeDirectTest extends TestCase {

	/**
	 * Literals and the LIKE pattern they give.
	 *
	 * @return array<string, array{string, bool, bool, string}>
	 */
	public static function patterns(): array {
		return [
			'no wildcard is a substring match' => ['jansen', false, false, '%jansen%'],
			'trailing wildcard is a prefix match' => ['jans', false, true, 'jans%'],
			'leading wildcard is a suffix match' => ['sen', true, false, '%sen'],
			'both' => ['ans', true, true, '%ans%'],
			'lower-cased' => ['JANSEN', false, true, 'jansen%'],
			'multibyte lower-cased' => ['ÉLODIE', false, false, '%élodie%'],
			'percent escaped' => ['50%', false, false, '%50\\%%'],
			'underscore escaped' => ['a_b', false, true, 'a\\_b%'],
			'backslash escaped first' => ['a\\%', false, false, '%a\\\\\\%%'],
			'empty value' => ['', false, false, '%%'],
		];
	}//end patterns()

	/**
	 * Wildcards place the `%`, the value is lower-cased and its LIKE characters escaped.
	 *
	 * @param string $value    The term.
	 * @param bool   $leading  Whether it had a leading wildcard.
	 * @param bool   $trailing Whether it had a trailing wildcard.
	 * @param string $pattern  The LIKE pattern.
	 *
	 * @return void
	 */
	#[DataProvider('patterns')]
	public function testLikePattern(string $value, bool $leading, bool $trailing, string $pattern): void {
		$node = SearchTermNode::literal(literal: new SearchTermLiteral(value: $value, leadingWildcard: $leading, trailingWildcard: $trailing));

		$this->assertSame(SearchTermNode::TYPE_TERM, $node->type);
		$this->assertSame($value, $node->value);
		$this->assertSame($pattern, $node->likePattern());
	}//end testLikePattern()

	/**
	 * term() is a literal without wildcards.
	 *
	 * @return void
	 */
	public function testTerm(): void {
		$node = SearchTermNode::term(value: 'zaak');
		$this->assertFalse($node->leadingWildcard);
		$this->assertFalse($node->trailingWildcard);
		$this->assertSame([], $node->children);
		$this->assertSame('%zaak%', $node->likePattern());
	}//end testTerm()

	/**
	 * all() and any() of one child are that child, whatever its key; of several, a node over them, reindexed.
	 *
	 * @return void
	 */
	public function testAllAndAny(): void {
		$a = SearchTermNode::term(value: 'a');
		$b = SearchTermNode::term(value: 'b');

		$this->assertSame($a, SearchTermNode::all(children: [$a]));
		$this->assertSame($a, SearchTermNode::all(children: [2 => $a]));
		$this->assertSame($a, SearchTermNode::any(children: [3 => $a]));

		$all = SearchTermNode::all(children: [5 => $a, 9 => $b]);
		$this->assertSame(SearchTermNode::TYPE_AND, $all->type);
		$this->assertSame([$a, $b], $all->children);
		$this->assertSame('', $all->value);

		$any = SearchTermNode::any(children: [$a, $b]);
		$this->assertSame(SearchTermNode::TYPE_OR, $any->type);
		$this->assertSame([$a, $b], $any->children);
	}//end testAllAndAny()

	/**
	 * not() wraps exactly its child, even a single term.
	 *
	 * @return void
	 */
	public function testNot(): void {
		$a = SearchTermNode::term(value: 'a');
		$not = SearchTermNode::not(child: $a);

		$this->assertSame(SearchTermNode::TYPE_NOT, $not->type);
		$this->assertSame([$a], $not->children);
		$this->assertFalse($not->leadingWildcard);
	}//end testNot()
}//end class
