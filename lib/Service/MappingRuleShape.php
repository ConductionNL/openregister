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
 * @spec openspec/specs/flow-mapping/spec.md#requirement-a-single-expression-rule-keeps-its-native-type
 */
final class MappingRuleShape {

	/**
	 * Classified templates: hash => the expression, or null when the template renders as text.
	 *
	 * @var array<string, string|null>
	 */
	private array $expressions = [];

	/**
	 * Reads whether the tokens inside `{{ }}` are one variable path or one function call.
	 *
	 * @var MappingExpressionTokens
	 */
	private readonly MappingExpressionTokens $expression;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->expression = new MappingExpressionTokens();
	}//end __construct()

	/**
	 * The expression of a rule that is one variable or one function call, or null.
	 *
	 * @param Environment $twig     The mapping environment, whose lexer reads the template.
	 * @param string      $template The rule's template.
	 *
	 * @return string|null The expression source, or null when the rule renders as text.
	 *
	 * @spec openspec/specs/flow-mapping/spec.md#requirement-a-single-expression-rule-keeps-its-native-type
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
		if (preg_match('/^\{\{[-~]?(.*?)[-~]?\}\}$/s', $template, $matches) !== 1) {
			return null;
		}

		try {
			$tokens = $this->tokens(twig: $twig, template: $template);
		} catch (SyntaxError $e) {
			return null;
		}

		if ($this->isSingleOutputExpression(tokens: $tokens) === false) {
			return null;
		}

		return trim($matches[1]);
	}//end classify()

	/**
	 * Whether the tokens are one output tag that holds one variable path or function call.
	 *
	 * @param array<int, Token> $tokens The template's tokens.
	 *
	 * @return bool True for one output tag around a single expression.
	 */
	private function isSingleOutputExpression(array $tokens): bool {
		return self::isOneOutputTag(tokens: $tokens) === true
			&& $this->expression->isSingleExpression(tokens: array_slice($tokens, 1, count($tokens) - 2)) === true;
	}//end isSingleOutputExpression()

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
}//end class
