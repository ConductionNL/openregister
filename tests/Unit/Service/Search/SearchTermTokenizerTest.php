<?php

/**
 * SearchTermTokenizerTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Search
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Search;

use OCA\OpenRegister\Exception\SearchTermSyntaxException;
use OCA\OpenRegister\Service\Search\SearchTermTokenizer;
use PHPUnit\Framework\TestCase;

/**
 * Tests the tokenizer split out of SearchTermParser.
 */
class SearchTermTokenizerTest extends TestCase {

	/**
	 * Words, keywords, brackets, phrases and wildcards each become one token at their 1-based position.
	 *
	 * @return void
	 */
	public function testTokensCarryTypeValuePositionAndWildcards(): void {
		$tokens = (new SearchTermTokenizer())->tokens(term: '(dak* OR "rode pan") AND NOT *kapel');

		$this->assertSame(
			[
				['open', '(', 1, false, false],
				['term', 'dak', 2, false, true],
				['OR', 'OR', 7, false, false],
				['term', 'rode pan', 10, false, false],
				['close', ')', 20, false, false],
				['AND', 'AND', 22, false, false],
				['NOT', 'NOT', 26, false, false],
				['term', 'kapel', 30, true, false],
			],
			array_map(
				static fn (array $token): array => [$token['type'], $token['value'], $token['position'], $token['leading'], $token['trailing']],
				$tokens
			)
		);
	}//end testTokensCarryTypeValuePositionAndWildcards()

	/**
	 * Lower-case keywords are plain words, and whitespace alone gives no tokens.
	 *
	 * @return void
	 */
	public function testLowerCaseKeywordsAreWordsAndBlankIsEmpty(): void {
		$tokenizer = new SearchTermTokenizer();

		$this->assertSame(['term', 'term'], array_column($tokenizer->tokens(term: 'and not'), 'type'));
		$this->assertSame([], $tokenizer->tokens(term: "  \t "));
	}//end testLowerCaseKeywordsAreWordsAndBlankIsEmpty()

	/**
	 * An unterminated phrase is refused.
	 *
	 * @return void
	 */
	public function testUnterminatedPhraseIsRefused(): void {
		$this->expectException(SearchTermSyntaxException::class);

		(new SearchTermTokenizer())->tokens(term: 'dak "rode pan');
	}//end testUnterminatedPhraseIsRefused()

	/**
	 * A wildcard with no term beside it is refused.
	 *
	 * @return void
	 */
	public function testBareWildcardIsRefused(): void {
		$this->expectException(SearchTermSyntaxException::class);

		(new SearchTermTokenizer())->tokens(term: 'dak *');
	}//end testBareWildcardIsRefused()
}//end class
