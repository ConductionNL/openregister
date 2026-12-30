<?php

/**
 * OpenRegister TokenStreamTest.
 *
 * The parser's token cursor: look-ahead, taking, matching and errors.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sparql\Parser
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sparql\Parser;

use OCA\OpenRegister\Service\Sparql\Parser\SparqlSyntaxException;
use OCA\OpenRegister\Service\Sparql\Parser\Token;
use OCA\OpenRegister\Service\Sparql\Parser\TokenStream;
use OCA\OpenRegister\Service\Sparql\Parser\TokenType;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for TokenStream.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.2
 */
class TokenStreamTest extends TestCase {
	/**
	 * A stream of `SELECT ?s {` followed by EOF.
	 *
	 * @return TokenStream
	 */
	private function stream(): TokenStream {
		return new TokenStream(
			tokens: [
				new Token(type: TokenType::KEYWORD, value: 'SELECT', line: 1, column: 1),
				new Token(type: TokenType::VARIABLE, value: 's', line: 1, column: 8),
				new Token(type: TokenType::PUNCT, value: '{', line: 1, column: 11),
				new Token(type: TokenType::EOF, value: '', line: 1, column: 12),
			]
		);
	}//end stream()

	/**
	 * Peek looks ahead without moving and stays on EOF past the end.
	 *
	 * @return void
	 */
	public function testPeekLooksAheadAndStopsAtEof(): void {
		$tokens = $this->stream();

		$this->assertSame(expected: 'SELECT', actual: $tokens->peek()->value);
		$this->assertSame(expected: 's', actual: $tokens->peek(ahead: 1)->value);
		$this->assertSame(expected: TokenType::EOF, actual: $tokens->peek(ahead: 10)->type);
		$this->assertSame(expected: 'SELECT', actual: $tokens->peek()->value);
	}//end testPeekLooksAheadAndStopsAtEof()

	/**
	 * Next takes tokens in order and never moves past EOF.
	 *
	 * @return void
	 */
	public function testNextTakesInOrderAndHoldsAtEof(): void {
		$tokens = $this->stream();

		$this->assertSame(expected: 'SELECT', actual: $tokens->next()->value);
		$this->assertSame(expected: 's', actual: $tokens->next()->value);
		$this->assertSame(expected: '{', actual: $tokens->next()->value);
		$this->assertSame(expected: TokenType::EOF, actual: $tokens->next()->type);
		$this->assertSame(expected: TokenType::EOF, actual: $tokens->next()->type);
		$this->assertSame(expected: TokenType::EOF, actual: $tokens->peek()->type);
	}//end testNextTakesInOrderAndHoldsAtEof()

	/**
	 * Sees and accept match only keyword or punctuation tokens of that value.
	 *
	 * @return void
	 */
	public function testAcceptMatchesOnlyKeywordsAndPunctuation(): void {
		$tokens = $this->stream();

		$this->assertFalse(condition: $tokens->accept(value: 'WHERE'));
		$this->assertTrue(condition: $tokens->sees(value: 'SELECT'));
		$this->assertTrue(condition: $tokens->accept(value: 'SELECT'));

		// A variable named `s` is not the keyword or punctuation `s`.
		$this->assertFalse(condition: $tokens->sees(value: 's'));
		$this->assertFalse(condition: $tokens->accept(value: 's'));
		$this->assertSame(expected: TokenType::VARIABLE, actual: $tokens->next()->type);

		$this->assertTrue(condition: $tokens->accept(value: '{'));
		$this->assertSame(expected: TokenType::EOF, actual: $tokens->peek()->type);
	}//end testAcceptMatchesOnlyKeywordsAndPunctuation()

	/**
	 * Expect takes a match and otherwise fails at the spot, naming what it wanted.
	 *
	 * @return void
	 */
	public function testExpectFailsAtTheSpotNamingTheToken(): void {
		$tokens = $this->stream();
		$tokens->expect(value: 'SELECT');

		try {
			$tokens->expect(value: 'WHERE');
			$this->fail(message: 'expect() took a token that does not match.');
		} catch (SparqlSyntaxException $e) {
			$this->assertSame(expected: [1, 8, 'WHERE'], actual: [$e->sparqlLine, $e->sparqlColumn, $e->expected]);
			$this->assertSame(expected: "Expected WHERE but found 's' at line 1, column 8", actual: $e->getMessage());
		}

		// The failed expect did not move the cursor.
		$this->assertSame(expected: 's', actual: $tokens->peek()->value);
	}//end testExpectFailsAtTheSpotNamingTheToken()

	/**
	 * An error at EOF says "end of input" instead of an empty value.
	 *
	 * @return void
	 */
	public function testErrorAtEofSaysEndOfInput(): void {
		$tokens = $this->stream();
		$tokens->next();
		$tokens->next();
		$tokens->next();

		$error = $tokens->error(expected: '}');

		$this->assertSame(expected: "Expected } but found 'end of input' at line 1, column 12", actual: $error->getMessage());
		$this->assertSame(expected: '}', actual: $error->expected);
	}//end testErrorAtEofSaysEndOfInput()
}//end class
