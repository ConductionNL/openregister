<?php

/**
 * OpenRegister QueryParserTest.
 *
 * The SPARQL query parser's algebra and its syntax errors.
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
use PHPUnit\Framework\TestCase;
use OCA\OpenRegister\Service\Sparql\Parser\QueryParser;

/**
 * Scenarios of the query parser (sparql-query-protocol REQ-SPQ-002, task A.2a).
 */
final class QueryParserTest extends TestCase {

	/**
	 * A query with optional, union and filter becomes its algebra (SPARQL 1.1 section 18.2).
	 *
	 * @return void
	 */
	public function testOptionalUnionAndFilterBecomeTheirAlgebra(): void {
		$query = (new QueryParser())->parse(
			text: 'PREFIX ex: <http://ex.org/> SELECT DISTINCT ?s WHERE { ?s a ex:T . OPTIONAL { ?s ex:n ?n } '
				.'{ ?s ex:a 1 } UNION { ?s ex:b 2 } FILTER(?n > 3) } ORDER BY ?s LIMIT 10'
		);

		$this->assertSame(
			expected: 'slice(distinct(project(orderby(filter(join(leftjoin(bgp,bgp),union(bgp,bgp)))))))',
			actual: self::shape(node: $query['algebra'])
		);
		$bgp = $query['algebra']['pattern']['pattern']['pattern']['pattern']['pattern']['args'][0]['args'][0];
		$this->assertSame(
			expected: [
				['type' => 'var', 'value' => 's'],
				['type' => 'iri', 'value' => 'http://www.w3.org/1999/02/22-rdf-syntax-ns#type'],
				['type' => 'iri', 'value' => 'http://ex.org/T'],
			],
			actual: $bgp['triples'][0]
		);
	}//end testOptionalUnionAndFilterBecomeTheirAlgebra()

	/**
	 * Negative syntax names the spot and the expected token.
	 *
	 * @return void
	 */
	public function testAMissingObjectIsNamedAtItsSpot(): void {
		try {
			(new QueryParser())->parse(text: 'SELECT ?s WHERE { ?s ?p }');
			$this->fail(message: 'The parser accepted a triple without an object.');
		} catch (SparqlSyntaxException $e) {
			$this->assertSame(expected: [1, 25, 'object'], actual: [$e->sparqlLine, $e->sparqlColumn, $e->expected]);
		}
	}//end testAMissingObjectIsNamedAtItsSpot()

	/**
	 * A subject needs a predicate; only `[ p o ]` may stand alone.
	 *
	 * @return void
	 */
	public function testATripleWithoutAPredicateIsNamedAtItsSpot(): void {
		$cases = [
			'SELECT * { ?s }'    => [1, 15],
			'SELECT * { ?s . }'  => [1, 15],
			'SELECT * { [] }'    => [1, 15],
			'SELECT * { [ ; ] }' => [1, 14],
		];
		foreach ($cases as $query => [$line, $column]) {
			try {
				(new QueryParser())->parse(text: $query);
				$this->fail(message: 'The parser accepted a triple without a predicate: '.$query);
			} catch (SparqlSyntaxException $e) {
				$this->assertSame(expected: [$line, $column, 'predicate'], actual: [$e->sparqlLine, $e->sparqlColumn, $e->expected], message: $query);
			}
		}

		$parsed = (new QueryParser())->parse(text: 'SELECT * { [ <http://p> 1 ] }');
		$this->assertCount(expectedCount: 1, haystack: $parsed['algebra']['pattern']['triples']);
	}//end testATripleWithoutAPredicateIsNamedAtItsSpot()

	/**
	 * A generated blank node never shares its name with a blank node the query wrote.
	 *
	 * @return void
	 */
	public function testAGeneratedBlankNodeDiffersFromAWrittenOne(): void {
		$parsed  = (new QueryParser())->parse(text: 'SELECT * { [ <http://p> 1 ] <http://q> _:b1 }');
		$triples = $parsed['algebra']['pattern']['triples'];
		$this->assertCount(expectedCount: 2, haystack: $triples);

		// A triple is [subject, predicate, object].
		$generated = $triples[0][0];
		$written   = $triples[1][2];
		$this->assertSame(expected: ['bnode', 'bnode'], actual: [$generated['type'], $written['type']]);
		$this->assertSame(expected: 'b1', actual: $written['value']);
		$this->assertNotSame(expected: $written['value'], actual: $generated['value']);
		$this->assertSame(expected: $generated, actual: $triples[1][0]);
	}//end testAGeneratedBlankNodeDiffersFromAWrittenOne()

	/**
	 * Grouping, having, select expressions, VALUES, MINUS, GRAPH and the filter of a group nest in spec order.
	 *
	 * @return void
	 */
	public function testSolutionModifiersNestInSpecOrder(): void {
		$query = (new QueryParser())->parse(
			text: 'PREFIX ex: <http://ex.org/> SELECT (COUNT(DISTINCT ?x) AS ?c) WHERE { ?s ex:p ?x ; ex:q [ ex:r "a"@en ], -2 . '
				.'BIND(STR(?s) AS ?t) VALUES (?a ?b) { (1 UNDEF) } MINUS { ?s ex:z ?z } GRAPH ?g { ?s ?p ?o } '
				.'FILTER NOT EXISTS { ?s ex:y ?y } } GROUP BY ?s HAVING (COUNT(*) > 1) ORDER BY DESC(?c) OFFSET 5 LIMIT 3'
		);

		$this->assertSame(
			expected: 'slice(project(orderby(extend(filter(group(filter(join(minus(join(extend(bgp),values),bgp),graph(bgp)))))))))',
			actual: self::shape(node: $query['algebra'])
		);
		$this->assertSame(expected: [3, 5], actual: [$query['algebra']['limit'], $query['algebra']['offset']]);
	}//end testSolutionModifiersNestInSpecOrder()

	/**
	 * ASK, CONSTRUCT (both forms), DESCRIBE and a subquery parse.
	 *
	 * @return void
	 */
	public function testTheOtherFormsAndASubqueryParse(): void {
		$parser = new QueryParser();

		$this->assertSame(expected: 'ASK', actual: $parser->parse(text: 'ASK { ?s ?p ?o }')['form']);
		$this->assertCount(expectedCount: 1, haystack: $parser->parse(text: 'CONSTRUCT WHERE { ?s ?p ?o }')['template']);
		$this->assertCount(expectedCount: 1, haystack: $parser->parse(text: 'CONSTRUCT { ?s ?p ?o } WHERE { ?s ?p ?o }')['template']);
		$this->assertCount(expectedCount: 2, haystack: $parser->parse(text: 'DESCRIBE <http://x> ?y WHERE { ?y ?p <http://x> }')['resources']);
		$this->assertSame(
			expected: 'project(slice(project(bgp)))',
			actual: self::shape(node: $parser->parse(text: 'SELECT * { { SELECT ?s WHERE { ?s ?p ?o } LIMIT 1 } }')['algebra'])
		);
	}//end testTheOtherFormsAndASubqueryParse()

	/**
	 * An undeclared prefix is refused at its spot.
	 *
	 * @return void
	 */
	public function testAnUndeclaredPrefixIsRefused(): void {
		$this->expectException(exception: SparqlSyntaxException::class);
		$this->expectExceptionMessage(message: "'ex:' is not declared");

		(new QueryParser())->parse(text: 'SELECT ?s WHERE { ?s ex:p ?o }');
	}//end testAnUndeclaredPrefixIsRefused()

	/**
	 * A BIND that rebinds an in-scope variable is refused, naming it.
	 *
	 * @return void
	 */
	public function testABindThatRebindsAVariableIsRefused(): void {
		try {
			(new QueryParser())->parse(text: 'SELECT * { ?s ?p ?o BIND(1 AS ?o) }');
			$this->fail(message: 'The parser accepted a BIND of an in-scope variable.');
		} catch (SparqlSyntaxException $e) {
			$this->assertStringContainsString(needle: '?o is bound before this BIND', haystack: $e->getMessage());
			$this->assertSame(expected: 1, actual: $e->sparqlLine);
		}
	}//end testABindThatRebindsAVariableIsRefused()

	/**
	 * The algebra as nested operator names, children in order.
	 *
	 * @param array<string,mixed> $node An algebra node.
	 *
	 * @return string
	 */
	private static function shape(array $node): string {
		$children = [];
		foreach (($node['args'] ?? []) as $child) {
			$children[] = self::shape(node: $child);
		}

		if (isset($node['pattern']) === true) {
			$children[] = self::shape(node: $node['pattern']);
		}

		if ($children === []) {
			return $node['op'];
		}

		return $node['op'].'('.implode(',', $children).')';
	}//end shape()
}//end class
