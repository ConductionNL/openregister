<?php

/**
 * OpenRegister PathAndUpdateParserTest.
 *
 * Property paths and the SPARQL Update form in the parser.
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
 * Scenarios of property paths and the Update form (REQ-SPQ-002, REQ-SPU-001, task A.2b).
 */
final class PathAndUpdateParserTest extends TestCase {
	private const PREFIX = 'PREFIX ex: <http://ex.org/> ';

	/**
	 * A property path becomes a Path node.
	 *
	 * @return void
	 */
	public function testAPropertyPathBecomesAPathNode(): void {
		$query = (new QueryParser())->parse(text: self::PREFIX.'SELECT ?x WHERE { ?s ex:a/ex:b* ?x }');

		$this->assertSame(
			expected: [
				'op'      => 'path',
				'subject' => ['type' => 'var', 'value' => 's'],
				'path'    => [
					'op'   => 'seq',
					'args' => [
						['op' => 'link', 'iri' => 'http://ex.org/a'],
						['op' => 'zeroOrMore', 'args' => [['op' => 'link', 'iri' => 'http://ex.org/b']]],
					],
				],
				'object'  => ['type' => 'var', 'value' => 'x'],
			],
			actual: $query['algebra']['pattern']
		);
	}//end testAPropertyPathBecomesAPathNode()

	/**
	 * Inverse, alternative, negated sets and groups parse; a one-IRI path stays a plain triple.
	 *
	 * @return void
	 */
	public function testEveryPathOperatorParses(): void {
		$query = (new QueryParser())->parse(text: self::PREFIX.'SELECT ?x WHERE { ?s ex:c ?y ; ^ex:a|!(ex:b|^a) ?x . ?x (ex:d/ex:e)+ ?z }');
		$join  = $query['algebra']['pattern'];

		$this->assertSame(expected: 'join', actual: $join['op']);
		$this->assertSame(expected: 'bgp', actual: $join['args'][0]['args'][0]['op']);
		$this->assertSame(expected: 'alt', actual: $join['args'][0]['args'][1]['path']['op']);
		$this->assertSame(expected: 'oneOrMore', actual: $join['args'][1]['path']['op']);
	}//end testEveryPathOperatorParses()

	/**
	 * Each update operation becomes its own node, in order.
	 *
	 * @return void
	 */
	public function testEachUpdateOperationBecomesItsOwnNode(): void {
		$update = (new QueryParser())->parseUpdate(
			text: self::PREFIX.'INSERT DATA { ex:s ex:p "o" GRAPH ex:g { ex:s ex:p 1 } } ; DELETE DATA { ex:s ex:p "o" } ; '
				.'DELETE { ?s ex:p ?o } INSERT { ?s ex:q ?o } WHERE { ?s ex:p ?o } ; LOAD <https://example.org/data.ttl> ; CLEAR GRAPH ex:g'
		);

		$this->assertSame(
			expected: ['insertdata', 'deletedata', 'modify', 'load', 'clear'],
			actual: array_column($update['operations'], 'op')
		);
		$this->assertSame(expected: 'http://ex.org/g', actual: $update['operations'][0]['quads'][1]['graph']['value']);
		$this->assertSame(expected: 'https://example.org/data.ttl', actual: $update['operations'][3]['source']);
	}//end testEachUpdateOperationBecomesItsOwnNode()

	/**
	 * DELETE WHERE, WITH and USING, and the graph management operations parse.
	 *
	 * @return void
	 */
	public function testTheOtherUpdateFormsParse(): void {
		$update = (new QueryParser())->parseUpdate(
			text: self::PREFIX.'DELETE WHERE { ?s ex:x ?o } ; WITH ex:g INSERT { ?s ex:z 1 } USING ex:h WHERE { ?s ?p ?o } ; '
				.'DROP SILENT ALL ; CREATE GRAPH ex:n ; COPY DEFAULT TO GRAPH ex:n'
		);

		$this->assertSame(expected: ['modify', 'modify', 'drop', 'create', 'copy'], actual: array_column($update['operations'], 'op'));
		$this->assertSame(expected: 'http://ex.org/g', actual: $update['operations'][1]['with']);
		$this->assertSame(expected: [null, 'http://ex.org/n'], actual: [$update['operations'][4]['from'], $update['operations'][4]['to']]);
	}//end testTheOtherUpdateFormsParse()

	/**
	 * Broken update text names the spot.
	 *
	 * @return void
	 */
	public function testABrokenUpdateNamesTheSpot(): void {
		try {
			(new QueryParser())->parseUpdate(text: 'INSERT DATA { <a> <b> }');
			$this->fail(message: 'The parser accepted a quad without an object.');
		} catch (SparqlSyntaxException $e) {
			$this->assertSame(expected: [1, 23, 'object'], actual: [$e->sparqlLine, $e->sparqlColumn, $e->expected]);
		}
	}//end testABrokenUpdateNamesTheSpot()

	/**
	 * Only DELETE has a WHERE short form, and a Modify needs a DELETE or INSERT clause.
	 *
	 * @return void
	 */
	public function testAModifyWithoutItsClauseIsRefused(): void {
		$cases = [
			'INSERT WHERE { ?s ?p ?o }'          => [1, 8, '{'],
			'WITH <http://g> WHERE { ?s ?p ?o }' => [1, 17, 'DELETE or INSERT'],
		];
		foreach ($cases as $update => $spot) {
			try {
				(new QueryParser())->parseUpdate(text: $update);
				$this->fail(message: 'The parser accepted '.$update);
			} catch (SparqlSyntaxException $e) {
				$this->assertSame(expected: $spot, actual: [$e->sparqlLine, $e->sparqlColumn, $e->expected], message: $update);
			}
		}

		$empty = (new QueryParser())->parseUpdate(text: 'DELETE {} WHERE { ?s ?p ?o }')['operations'][0];
		$this->assertSame(expected: ['modify', [], []], actual: [$empty['op'], $empty['delete'], $empty['insert']]);
	}//end testAModifyWithoutItsClauseIsRefused()
}//end class
