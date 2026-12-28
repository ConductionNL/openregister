<?php

/**
 * OpenRegister Mapping Rule Shape
 *
 * Reads from its tokens whether a mapping rule is one variable or one function call.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use Twig\Environment;
use Twig\Error\SyntaxError;
use Twig\Source;
use Twig\Token;

/**
 * Classifies mapping rules for {@see MappingNativeValue}.
 *
 * A rule is a single expression when, trimmed, it is one `{{ }}` holding a
 * variable path (`a`, `a.b`, `a['b']`) or a function call whose closing
 * parenthesis ends the expression. Anything else renders as text.
 *
 * @spec openspec/changes/archive/2026-12-24-mapping-structured-results/specs/flow-mapping/spec.md#requirement-a-single-expression-rule-keeps-its-native-type
 */
final class MappingRuleShape {

	/**
	 * Classified templates: hash => the expression, or null when the template renders as text.
	 *
	 * @var array<string, string|null>
	 */
	private array $expressions = [];

	/**
	 * The expression of a rule that is one variable or one function call, or null.
	 *
	 * @param Environment $twig     The mapping environment, whose lexer reads the template.
	 * @param string      $template The rule's template.
	 *
	 * @return string|null The expression source, or null when the rule renders as text.
	 *
	 * @spec openspec/changes/archive/2026-12-24-mapping-structured-results/specs/flow-mapping/spec.md#requirement-a-single-expression-rule-keeps-its-native-type
	 */
	public function expressionOf(Environment $twig, string $template): ?string {
		$key = hash('sha256', $template);
		if (array_key_exists($key, $this->expressions) === false) {
			$this->expressions[$key] = $this->classify(twig: $twig, template: trim($template));
		}

		return $this->expressions[$key];
	}//end expressionOf()

	/**
	 * Classify a trimmed template by its tokens.
	 *
	 * @param Environment $twig     The mapping environment.
	 * @param string      $template The trimmed template.
	 *
	 * @return string|null The expression source when the template is one `{{ }}`
	 *                     holding a variable path or a function call.
	 */
	private function classify(Environment $twig, string $template): string|null {
		if (preg_match('/^\{\{[-~]?(.*?)[-~]?\}\}$/s', $template, $matches) !== 1
			|| $this->holdsOneExpression(twig: $twig, template: $template) === false
		) {
			return null;
		}

		return trim($matches[1]);
		}//end classify()

	/**
	 * Whether the template lexes to one `{{ }}` tag holding a variable path or a function call.
	 *
	 * @param Environment $twig     The mapping environment.
	 * @param string      $template The trimmed template.
	 *
	 * @return bool True for one output tag holding one expression; false when it does not lex.
	 */
	private function holdsOneExpression(Environment $twig, string $template): bool {
		try {
			$tokens = $this->tokens(twig: $twig, template: $template);
		} catch (SyntaxError $e) {
			return false;
		}

		return self::isOneOutputTag(tokens: $tokens) === true
			&& $this->isSingleExpression(tokens: array_slice($tokens, 1, count($tokens) - 2)) === true;
	}//end holdsOneExpression()

	/**
	 * Whether the tokens are exactly one `{{ ... }}` output tag with something inside.
	 *
	 * @param array<int, Token> $tokens The template's tokens.
	 *
	 * @return bool True when the first token opens and the last closes one output tag.
	 */
	private static function isOneOutputTag(array $tokens): bool {
		$count = count($tokens);

		return $count >= 3
			&& $tokens[0]->test(Token::VAR_START_TYPE) === true
			&& $tokens[$count - 1]->test(Token::VAR_END_TYPE) === true;
	}//end isOneOutputTag()

	/**
	 * The template's tokens, without the end-of-file token.
	 *
	 * @param Environment $twig     The mapping environment.
	 * @param string      $template The template.
	 *
	 * @return array<int, Token> The tokens.
	 *
	 * @throws SyntaxError When the template does not lex.
	 */
	private function tokens(Environment $twig, string $template): array {
		$stream = $twig->tokenize(new Source($template, 'mapping-rule'));
		$tokens = [];
		while ($stream->isEOF() === false) {
			$tokens[] = $stream->next();
		}

		return $tokens;
	}//end tokens()

	/**
	 * Whether the tokens inside `{{ }}` are one variable path or one function call.
	 *
	 * @param array<int, Token> $tokens The tokens between the delimiters.
	 *
	 * @return bool True for a variable path or a function call.
	 */
	private function isSingleExpression(array $tokens): bool {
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
		foreach ($tokens as $index => $token) {
			$depth += $this->depthChange(token: $token);
			if ($depth === 0 && $this->isSymbol(token: $token, symbol: ')') === true) {
				return $index === count($tokens) - 1;
			}
		}

		return false;
		}//end closesAtEnd()

	/**
	 * How a token changes the parenthesis depth.
	 *
	 * @param Token $token The token.
	 *
	 * @return int 1 for `(`, -1 for `)`, 0 for anything else.
	 */
	private function depthChange(Token $token): int {
		if ($this->isSymbol(token: $token, symbol: '(') === true) {
			return 1;
		}

		if ($this->isSymbol(token: $token, symbol: ')') === true) {
			return -1;
		}

		return 0;
	}//end depthChange()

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
