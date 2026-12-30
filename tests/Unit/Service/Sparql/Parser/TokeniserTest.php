<?php

/**
 * OpenRegister TokeniserTest.
 *
 * The SPARQL tokeniser's terminals, values and positions.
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
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sparql\Parser;

use OCA\OpenRegister\Service\Sparql\Parser\SparqlSyntaxException;
use OCA\OpenRegister\Service\Sparql\Parser\Token;
use OCA\OpenRegister\Service\Sparql\Parser\Tokeniser;
use OCA\OpenRegister\Service\Sparql\Parser\TokenType;
use PHPUnit\Framework\TestCase;

/**
 * Scenarios of the tokeniser (sparql-query-protocol, task A.1).
 */
final class TokeniserTest extends TestCase {

	/**
	 * Every SPARQL 1.1 terminal is a token, a comment is none, each token is placed.
	 *
	 * @return void
	 */
	public function testEveryTerminalIsAPlacedToken(): void {
		$text   = "SELECT ?s WHERE { <http://ex.org/a> ex:n \"chat\"@fr, 'x\\ty'^^xsd:string, 42, 2.5, 1e3, \$v, _:b1 . # note\n}";
		$tokens = (new Tokeniser())->tokenise(text: $text);

		$this->assertSame(
			expected: [
				['keyword', 'SELECT', 1, 1], ['variable', 's', 1, 8], ['keyword', 'WHERE', 1, 11], ['punct', '{', 1, 17],
				['iri', 'http://ex.org/a', 1, 19], ['pname', 'ex:n', 1, 37], ['string', 'chat', 1, 42], ['langtag', 'fr', 1, 48],
				['punct', ',', 1, 51], ['string', "x\ty", 1, 53], ['punct', '^^', 1, 59], ['pname', 'xsd:string', 1, 61],
				['punct', ',', 1, 71], ['integer', '42', 1, 73], ['punct', ',', 1, 75], ['decimal', '2.5', 1, 77],
				['punct', ',', 1, 80], ['double', '1e3', 1, 82], ['punct', ',', 1, 85], ['variable', 'v', 1, 87],
				['punct', ',', 1, 89], ['bnode', 'b1', 1, 91], ['punct', '.', 1, 96], ['punct', '}', 2, 1], ['eof', '', 2, 2],
			],
			actual: array_map(fn (Token $t): array => [$t->type->value, $t->value, $t->line, $t->column], $tokens)
		);
	}//end testEveryTerminalIsAPlacedToken()

	/**
	 * Long strings keep their line breaks and move the line count; unicode escapes resolve.
	 *
	 * @return void
	 */
	public function testALongStringSpansLines(): void {
		$tokens = (new Tokeniser())->tokenise(text: "\"\"\"one\ntwo \\u00E9\"\"\" ?x");

		$this->assertSame(expected: "one\ntwo é", actual: $tokens[0]->value);
		$this->assertSame(expected: [TokenType::VARIABLE, 2, 15], actual: [$tokens[1]->type, $tokens[1]->line, $tokens[1]->column]);
	}//end testALongStringSpansLines()

	/**
	 * A `<` that opens no IRI is the less-than operator, and `a` stays lower case.
	 *
	 * @return void
	 */
	public function testLessThanAndTheKeywordA(): void {
		$tokens = (new Tokeniser())->tokenise(text: '?s a ?t FILTER(?n < 3)');

		$this->assertSame(expected: ['a', 'FILTER', '<'], actual: [$tokens[1]->value, $tokens[3]->value, $tokens[6]->value]);
	}//end testLessThanAndTheKeywordA()

	/**
	 * The hash functions whose names end in digits (MD5, SHA1, SHA256, SHA384, SHA512) are one keyword each.
	 *
	 * @return void
	 */
	public function testAKeywordMayEndInDigits(): void {
		$tokens = (new Tokeniser())->tokenise(text: 'md5(?a) SHA1(?a) sha256(?a) SHA384(?a) SHA512(?a)');

		$keywords = array_values(array_filter($tokens, static fn ($token): bool => $token->type === TokenType::KEYWORD));
		$this->assertSame(
			expected: ['MD5', 'SHA1', 'SHA256', 'SHA384', 'SHA512'],
			actual: array_map(static fn ($token): string => $token->value, $keywords)
		);
		$this->assertSame(expected: [], actual: array_filter($tokens, static fn ($token): bool => $token->type === TokenType::INTEGER));
	}//end testAKeywordMayEndInDigits()

	/**
	 * A character no terminal starts with is refused at its spot.
	 *
	 * @return void
	 */
	public function testAnUnknownCharacterIsRefusedAtItsSpot(): void {
		try {
			(new Tokeniser())->tokenise(text: 'SELECT ?s WHERE { ?s ?p § }');
			$this->fail(message: 'The tokeniser accepted §.');
		} catch (SparqlSyntaxException $e) {
			$this->assertSame(expected: [1, 25], actual: [$e->sparqlLine, $e->sparqlColumn]);
			$this->assertStringContainsString(needle: 'line 1, column 25', haystack: $e->getMessage());
		}
	}//end testAnUnknownCharacterIsRefusedAtItsSpot()

	/**
	 * A variable run straight into a colon is refused whole, whatever its length: `?xy:a` must not split into `?x` and `y:a`.
	 *
	 * @return void
	 */
	public function testAVariableRunIntoAColonIsNotSplit(): void {
		foreach (['SELECT * { ?x:a ?p ?o }', 'SELECT * { ?xy:a ?p ?o }'] as $text) {
			$tokens = [];
			try {
				$tokens = (new Tokeniser())->tokenise(text: $text);
			} catch (SparqlSyntaxException $e) {
				// Refusing the run outright is fine too.
			}

			$variables = array_values(array_filter($tokens, static fn ($token): bool => $token->type === TokenType::VARIABLE));
			$this->assertNotContains(needle: 'x', haystack: array_map(static fn ($token): string => $token->value, $variables), message: $text);
		}
	}//end testAVariableRunIntoAColonIsNotSplit()

	/**
	 * A surrogate escape is refused, but an escaped backslash followed by the text `uD800` is an ordinary string.
	 *
	 * @return void
	 */
	public function testOnlyARealSurrogateEscapeIsRefused(): void {
		$tokens = (new Tokeniser())->tokenise(text: 'SELECT * { ?s ?p "a\\\\uD800b" }');
		$this->assertNotSame(expected: [], actual: $tokens);

		$this->expectException(exception: SparqlSyntaxException::class);
		(new Tokeniser())->tokenise(text: 'SELECT * { ?s ?p "a\\uD800b" }');
	}//end testOnlyARealSurrogateEscapeIsRefused()
}//end class
