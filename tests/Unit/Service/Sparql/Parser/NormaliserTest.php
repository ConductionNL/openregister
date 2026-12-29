<?php

/**
 * OpenRegister NormaliserTest.
 *
 * Normalisation of a parsed SPARQL request before planning.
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
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.3
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sparql\Parser;

use OCA\OpenRegister\Service\Sparql\Parser\Normaliser;
use OCA\OpenRegister\Service\Sparql\Parser\QueryParser;
use OCA\OpenRegister\Service\Sparql\Parser\UnsupportedFeatureException;
use PHPUnit\Framework\TestCase;

/**
 * Scenarios of normalisation (REQ-SPQ-004, task A.3).
 */
final class NormaliserTest extends TestCase {
	private const PREFIX = 'PREFIX ex: <http://ex.org/> ';

	/**
	 * A fixed-length path counts as patterns: two triples joined on a fresh variable.
	 *
	 * @return void
	 */
	public function testAFixedLengthPathCountsAsPatterns(): void {
		$query = (new Normaliser())->normalise(parsed: (new QueryParser())->parse(text: self::PREFIX.'SELECT ?x WHERE { ?s ex:a/ex:b ?x }'));
		$fresh = ['type' => 'var', 'value' => 'path:1'];

		$this->assertSame(expected: 2, actual: $query['patternCount']);
		$this->assertSame(
			expected: [
				[['type' => 'var', 'value' => 's'], ['type' => 'iri', 'value' => 'http://ex.org/a'], $fresh],
				[$fresh, ['type' => 'iri', 'value' => 'http://ex.org/b'], ['type' => 'var', 'value' => 'x']],
			],
			actual: $query['algebra']['pattern']['triples']
		);
	}//end testAFixedLengthPathCountsAsPatterns()

	/**
	 * A query's own `?_path1` is never the variable a path is joined on.
	 *
	 * @return void
	 */
	public function testAFreshPathVariableNeverJoinsAWrittenOne(): void {
		$text    = self::PREFIX.'SELECT ?x WHERE { ?s ex:a/ex:b ?x . ?_path1 ex:c ?x }';
		$query   = (new Normaliser())->normalise(parsed: (new QueryParser())->parse(text: $text));
		$join    = $query['algebra']['pattern'];
		$path    = $join['args'][0]['triples'];

		$this->assertCount(expectedCount: 2, haystack: $path);
		$fresh   = $path[0][2]['value'];
		$written = $join['args'][1]['triples'][0][0]['value'];
		$this->assertSame(expected: '_path1', actual: $written);
		$this->assertNotSame(expected: $written, actual: $fresh);
		$this->assertSame(expected: $fresh, actual: $path[1][0]['value']);
	}//end testAFreshPathVariableNeverJoinsAWrittenOne()

	/**
	 * An inverse step swaps subject and object; a variable-length path stays a path and counts once.
	 *
	 * @return void
	 */
	public function testInverseStepsAndVariableLengthPaths(): void {
		$query = (new Normaliser())->normalise(parsed: (new QueryParser())->parse(text: self::PREFIX.'SELECT ?x WHERE { ?s ^ex:a ?x . ?x ex:b+ ?y }'));
		$join  = $query['algebra']['pattern'];

		$this->assertSame(expected: 'x', actual: $join['args'][0]['triples'][0][0]['value']);
		$this->assertSame(expected: 'path', actual: $join['args'][1]['op']);
		$this->assertSame(expected: 2, actual: $query['patternCount']);
	}//end testInverseStepsAndVariableLengthPaths()

	/**
	 * Unsupported feature is detected before planning, naming LOAD.
	 *
	 * @return void
	 */
	public function testLoadIsAnUnsupportedFeature(): void {
		try {
			(new Normaliser())->normalise(parsed: (new QueryParser())->parseUpdate(text: 'LOAD <https://example.org/data.ttl>'));
			$this->fail(message: 'LOAD was normalised.');
		} catch (UnsupportedFeatureException $e) {
			$this->assertSame(expected: 'LOAD', actual: $e->feature);
			$this->assertStringStartsWith(prefix: 'unsupported_feature', string: $e->getMessage());
		}
	}//end testLoadIsAnUnsupportedFeature()

	/**
	 * REGEX is refused only where the database has none; a custom function always.
	 *
	 * @return void
	 */
	public function testRegexAndCustomFunctions(): void {
		$parser = new QueryParser();
		$regex  = $parser->parse(text: 'SELECT * { ?s ?p ?o FILTER REGEX(?o, "x") }');

		$this->assertArrayHasKey(key: 'patternCount', array: (new Normaliser())->normalise(parsed: $regex));
		$this->expectException(exception: UnsupportedFeatureException::class);
		(new Normaliser(unsupportedCalls: ['REGEX']))->normalise(parsed: $regex);
	}//end testRegexAndCustomFunctions()

	/**
	 * A custom function is refused.
	 *
	 * @return void
	 */
	public function testACustomFunctionIsRefused(): void {
		$this->expectException(exception: UnsupportedFeatureException::class);
		$this->expectExceptionMessage(message: 'http://ex.org/f');

		(new Normaliser())->normalise(parsed: (new QueryParser())->parse(text: self::PREFIX.'SELECT * { ?s ?p ?o FILTER(ex:f(?o)) }'));
	}//end testACustomFunctionIsRefused()

	/**
	 * Filter placement: a part moves onto the BGP that binds its variables, the rest stays.
	 *
	 * @return void
	 */
	public function testAFilterPartMovesOntoTheBgpThatBindsIt(): void {
		$query = (new Normaliser())->normalise(
			parsed: (new QueryParser())->parse(
				text: self::PREFIX.'SELECT * { ?s ex:a ?x { ?s ex:b ?y } UNION { ?s ex:c ?y } FILTER(?x > 1 && ?y < 2) }'
			)
		);
		$filter = $query['algebra']['pattern'];

		$this->assertSame(expected: 'filter', actual: $filter['op']);
		$this->assertSame(expected: '<', actual: $filter['expr']['op']);
		$this->assertSame(expected: 'filter', actual: $filter['pattern']['args'][0]['op']);
		$this->assertSame(expected: '>', actual: $filter['pattern']['args'][0]['expr']['op']);
	}//end testAFilterPartMovesOntoTheBgpThatBindsIt()
}//end class
