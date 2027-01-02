<?php

/**
 * MappingExpressionTokens: which tokens inside one `{{ }}` are one variable path or one function call.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\MappingExpressionTokens;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Source;
use Twig\Token;

/**
 * @spec openspec/specs/flow-mapping/spec.md#requirement-a-single-expression-rule-keeps-its-native-type
 */
class MappingExpressionTokensTest extends TestCase {

	/**
	 * @return array<string, array{string, bool}>
	 */
	public static function expressions(): array {
		return [
			'a name'                 => ['items', true],
			'a dotted path'          => ['order.lines.0.price', true],
			'a string bracket key'   => ["order['total']", true],
			'a number bracket key'   => ['lines[0]', true],
			'a mixed path'           => ["a.b['c'].d[1]", true],
			'a whole function call'  => ['json_decode(raw)', true],
			'a nested call'          => ['f(g(x), y)', true],
			'a call then more'       => ['f(x) ~ "s"', false],
			'a filter'               => ['name|upper', false],
			'a literal'              => ['"text"', false],
			'a number'               => ['3', false],
			'an operator'            => ['a + b', false],
			'a path ending on a dot' => ['a.', false],
			'a name in brackets'     => ['a[b]', false],
			'a dot and a string'     => ["a.'b'", false],
		];
	}

	#[DataProvider('expressions')]
	public function testIsSingleExpression(string $expression, bool $expected): void {
		$this->assertSame($expected, (new MappingExpressionTokens())->isSingleExpression($this->inner($expression)));
	}

	public function testACallNeverClosedIsNotAnExpression(): void {
		$tokens = [
			new Token(Token::NAME_TYPE, 'f', 1),
			new Token(Token::PUNCTUATION_TYPE, '(', 1),
			new Token(Token::NAME_TYPE, 'x', 1),
		];

		$this->assertFalse((new MappingExpressionTokens())->isSingleExpression($tokens));
	}

	public function testABracketNeverClosedIsNotAnExpression(): void {
		$tokens = [
			new Token(Token::NAME_TYPE, 'a', 1),
			new Token(Token::PUNCTUATION_TYPE, '[', 1),
			new Token(Token::STRING_TYPE, 'b', 1),
		];

		$this->assertFalse((new MappingExpressionTokens())->isSingleExpression($tokens));
	}

	public function testNoTokensIsNotAnExpression(): void {
		$this->assertFalse((new MappingExpressionTokens())->isSingleExpression([]));
	}

	public function testATagTokenInsideIsNotAnExpression(): void {
		$tokens   = $this->inner('a');
		$tokens[] = new Token(Token::VAR_START_TYPE, '', 1);

		$this->assertFalse((new MappingExpressionTokens())->isSingleExpression($tokens));

		$tokens[count($tokens) - 1] = new Token(Token::BLOCK_START_TYPE, '', 1);
		$this->assertFalse((new MappingExpressionTokens())->isSingleExpression($tokens));
	}

	/**
	 * The tokens between the outer `{{` and `}}` of one output tag around the expression.
	 *
	 * @param string $expression The expression.
	 *
	 * @return array<int, Token>
	 */
	private function inner(string $expression): array {
		$stream = (new Environment(new ArrayLoader([])))->tokenize(new Source('{{ '.$expression.' }}', 'test'));
		$tokens = [];
		while ($stream->isEOF() === false) {
			$tokens[] = $stream->next();
		}

		return array_slice($tokens, 1, count($tokens) - 2);
	}
}
