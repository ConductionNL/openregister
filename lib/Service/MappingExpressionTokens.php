<?php

/**
 * OpenRegister Mapping Expression Tokens
 *
 * Reads from the tokens inside one `{{ }}` whether they are one variable path or one function call.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use Twig\Token;

/**
 * The token side of {@see MappingRuleShape}: given the tokens between the outer
 * `{{` and `}}`, whether they are one variable path (`a`, `a.b`, `a['b']`) or one
 * function call whose closing parenthesis ends the expression.
 *
 * @spec openspec/specs/flow-mapping/spec.md#requirement-a-single-expression-rule-keeps-its-native-type
 */
final class MappingExpressionTokens {

	/**
	 * Whether the tokens inside `{{ }}` are one variable path or one function call.
	 *
	 * @param array<int, Token> $tokens The tokens between the delimiters.
	 *
	 * @return bool True for a variable path or a function call.
	 *
	 * @spec openspec/specs/flow-mapping/spec.md#requirement-a-single-expression-rule-keeps-its-native-type
	 */
	public function isSingleExpression(array $tokens): bool {
		if (self::hasTagToken(tokens: $tokens) === true || self::startsWithName(tokens: $tokens) === false) {
			return false;
		}

		if (isset($tokens[1]) === true && $this->isSymbol(token: $tokens[1], symbol: '(') === true) {
			return $this->closesAtEnd(tokens: $tokens);
		}

		return $this->isVariablePath(tokens: $tokens);
	}//end isSingleExpression()

	/**
	 * Whether any token opens or closes an output tag or opens a block tag.
	 *
	 * @param array<int, Token> $tokens The tokens between the outer `{{` and `}}`.
	 *
	 * @return bool True when a second tag is inside.
	 */
	private static function hasTagToken(array $tokens): bool {
		foreach ($tokens as $token) {
			if ($token->test(Token::VAR_START_TYPE) === true
				|| $token->test(Token::VAR_END_TYPE) === true
				|| $token->test(Token::BLOCK_START_TYPE) === true
			) {
				return true;
			}
		}

		return false;
	}//end hasTagToken()

	/**
	 * Whether the expression starts with a name.
	 *
	 * @param array<int, Token> $tokens The tokens between the outer `{{` and `}}`.
	 *
	 * @return bool True when the first token is a name.
	 */
	private static function startsWithName(array $tokens): bool {
		return $tokens !== [] && $tokens[0]->test(Token::NAME_TYPE) === true;
	}//end startsWithName()

	/**
	 * Whether a token is the given punctuation; Twig lexes `(`, `.` and `[` as operators too.
	 *
	 * @param Token  $token  The token.
	 * @param string $symbol The punctuation.
	 *
	 * @return bool True when the token is that symbol.
	 */
	private function isSymbol(Token $token, string $symbol): bool {
		return $token->test(Token::PUNCTUATION_TYPE, $symbol) === true || $token->test(Token::OPERATOR_TYPE, $symbol) === true;
	}//end isSymbol()

	/**
	 * Whether the parenthesis opened by the second token closes on the last one.
	 *
	 * @param array<int, Token> $tokens The tokens, a name followed by `(`.
	 *
	 * @return bool True for one function call.
	 */
	private function closesAtEnd(array $tokens): bool {
		$depth = 0;
		$last  = count($tokens) - 1;
		foreach ($tokens as $index => $token) {
			$depth += $this->parenthesisChange(token: $token);
			if ($depth === 0 && $this->isSymbol(token: $token, symbol: ')') === true) {
				return $index === $last;
			}
		}

		return false;
	}//end closesAtEnd()

	/**
	 * How a token changes the parenthesis depth.
	 *
	 * @param Token $token The token.
	 *
	 * @return int 1 for an opening parenthesis, -1 for a closing one, 0 otherwise.
	 */
	private function parenthesisChange(Token $token): int {
		if ($this->isSymbol(token: $token, symbol: '(') === true) {
			return 1;
		}

		if ($this->isSymbol(token: $token, symbol: ')') === true) {
			return -1;
		}

		return 0;
	}//end parenthesisChange()

	/**
	 * Whether the tokens are a name followed by `.key` and `[key]` steps.
	 *
	 * @param array<int, Token> $tokens The tokens, starting with a name.
	 *
	 * @return bool True for a variable path.
	 */
	private function isVariablePath(array $tokens): bool {
		$count = count($tokens);
		$index = 1;
		while ($index < $count) {
			$step = $this->pathStepLength(tokens: $tokens, index: $index);
			if ($step === 0) {
				return false;
			}

			$index += $step;
		}

		return true;
	}//end isVariablePath()

	/**
	 * The length of the path step at an index: 2 for `.key`, 3 for `[key]`, 0 for anything else.
	 *
	 * @param array<int, Token> $tokens The tokens.
	 * @param int               $index  Where the step starts.
	 *
	 * @return int The number of tokens the step takes.
	 */
	private function pathStepLength(array $tokens, int $index): int {
		$key = $tokens[$index + 1] ?? null;
		if ($key === null) {
			return 0;
		}

		if ($this->isDotStep(dot: $tokens[$index], key: $key) === true) {
			return 2;
		}

		if ($this->isSymbol(token: $tokens[$index], symbol: '[') === true && $this->isBracketKey(tokens: $tokens, index: $index) === true) {
			return 3;
		}

		return 0;
	}//end pathStepLength()

	/**
	 * Whether a token pair is a `.name` or `.0` step.
	 *
	 * @param Token $dot The token that should be the dot.
	 * @param Token $key The token after it.
	 *
	 * @return bool True for a dot followed by a name or a number.
	 */
	private function isDotStep(Token $dot, Token $key): bool {
		return $this->isSymbol(token: $dot, symbol: '.') === true
			&& ($key->test(Token::NAME_TYPE) === true || $key->test(Token::NUMBER_TYPE) === true);
	}//end isDotStep()

	/**
	 * Whether `[`, at an index, is followed by a string or number key and `]`.
	 *
	 * @param array<int, Token> $tokens The tokens.
	 * @param int               $index  Where the `[` is.
	 *
	 * @return bool True for a literal bracket key.
	 */
	private function isBracketKey(array $tokens, int $index): bool {
		$key   = $tokens[$index + 1] ?? null;
		$close = $tokens[$index + 2] ?? null;
		if ($key === null || $close === null) {
			return false;
		}

		return ($key->test(Token::STRING_TYPE) === true || $key->test(Token::NUMBER_TYPE) === true)
			&& $this->isSymbol(token: $close, symbol: ']') === true;
	}//end isBracketKey()
}//end class
