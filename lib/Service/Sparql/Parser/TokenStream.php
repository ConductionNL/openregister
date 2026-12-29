<?php

/**
 * OpenRegister TokenStream.
 *
 * A cursor over the tokens of SPARQL text, for the recursive-descent parser.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Parser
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

namespace OCA\OpenRegister\Service\Sparql\Parser;

/**
 * Reads tokens one at a time; `expect` fails with the spot and the expected token. `peek`, `sees`
 * and `accept` are marked impure: their answer depends on the cursor, which `next` moves.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.2
 */
final class TokenStream {
	/**
	 * The index of the current token.
	 *
	 * @var int
	 */
	private int $index = 0;

	/**
	 * Hold the tokens; the last is EOF.
	 *
	 * @param list<Token> $tokens The tokens of the text.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.2
	 */
	public function __construct(private readonly array $tokens) {
	}//end __construct()

	/**
	 * The current token, or one further ahead.
	 *
	 * @param int $ahead How many tokens past the current one.
	 *
	 * @return Token
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.2
	 *
	 * @phpstan-impure
	 */
	public function peek(int $ahead=0): Token {
		$last = (count($this->tokens) - 1);

		return $this->tokens[min($this->index + $ahead, $last)];
	}//end peek()

	/**
	 * Take the current token.
	 *
	 * @return Token
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.2
	 */
	public function next(): Token {
		$token = $this->peek();
		if ($token->type !== TokenType::EOF) {
			$this->index++;
		}

		return $token;
	}//end next()

	/**
	 * Whether the current token is this keyword or punctuation.
	 *
	 * @param string $value The keyword (upper case) or punctuation.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.2
	 *
	 * @phpstan-impure
	 */
	public function sees(string $value): bool {
		$token = $this->peek();

		return (($token->type === TokenType::KEYWORD || $token->type === TokenType::PUNCT) && $token->value === $value);
	}//end sees()

	/**
	 * Take the current token when it is this keyword or punctuation.
	 *
	 * @param string $value The keyword or punctuation.
	 *
	 * @return bool Whether it was taken.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.2
	 *
	 * @phpstan-impure
	 */
	public function accept(string $value): bool {
		if ($this->sees(value: $value) === false) {
			return false;
		}

		$this->next();
		return true;
	}//end accept()

	/**
	 * Take this keyword or punctuation, or fail naming it.
	 *
	 * @param string $value The keyword or punctuation the grammar requires.
	 *
	 * @return void
	 *
	 * @throws SparqlSyntaxException When the current token is something else.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.2
	 */
	public function expect(string $value): void {
		if ($this->accept(value: $value) === false) {
			throw $this->error(expected: $value);
		}
	}//end expect()

	/**
	 * A syntax error at the current token, naming what was expected.
	 *
	 * @param string $expected What the grammar expected here.
	 *
	 * @return SparqlSyntaxException
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.2
	 */
	public function error(string $expected): SparqlSyntaxException {
		$token = $this->peek();
		$found = $token->value;
		if ($token->type === TokenType::EOF) {
			$found = 'end of input';
		}

		return new SparqlSyntaxException(
			problem: sprintf("Expected %s but found '%s'", $expected, $found),
			sparqlLine: $token->line,
			sparqlColumn: $token->column,
			expected: $expected
		);
	}//end error()
}//end class
