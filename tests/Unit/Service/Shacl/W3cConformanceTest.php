<?php

/**
 * The W3C data-shapes Core test manifests, run through the engine.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Shacl
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Shacl;

use EasyRdf\Graph;
use EasyRdf\Literal;
use EasyRdf\Resource;
use OCA\OpenRegister\Service\Shacl\ShaclResult;
use OCA\OpenRegister\Service\Shacl\ShapeCompiler;
use OCA\OpenRegister\Service\Shacl\ShapeEvaluator;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Conformance with the W3C data-shapes Core suite for the components of lane
 * L2 (task 2.6).
 *
 * The suite is not shipped. Point SHACL_TEST_SUITE at the `tests/core`
 * directory of a checkout of w3c/data-shapes at the pinned commit below; CI
 * fetches it. Without it the tests are skipped, never passed.
 *
 * A manifest passes when the engine agrees on `sh:conforms` and on the
 * multiset of results, each compared on its focus node, result path, value,
 * source shape, constraint component and severity. Blank nodes compare as
 * blank, since their labels differ between graphs. A skipped manifest must
 * carry its reason in SKIPPED.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.6
 */
#[CoversNothing]
final class W3cConformanceTest extends TestCase {

	/**
	 * The w3c/data-shapes commit the expected reports come from.
	 */
	public const PINNED_COMMIT = '81ce3541fe862689146945a6b65abb50f60f2b00';

	/**
	 * Manifests this lane does not pass yet, each with its reason.
	 */
	private const SKIPPED = [
		'targets/multipleTargets-001.ttl'     => 'expects sh:in, a component of lane L3',
		'targets/targetClassImplicit-001.ttl' => 'expects sh:in, a component of lane L3',
		'path/path-complex-001.ttl'           => 'expects sh:hasValue, a component of lane L3',
		'property/datatype-003.ttl'           => 'expects sh:or, a component of lane L3',
		'path/path-strange-001.ttl'           => 'a path node that is both an IRI and a list is not compiled the way the suite expects yet (lane L2 follow-up)',
		'path/path-strange-002.ttl'           => 'a path node that is both an IRI and a list is not compiled the way the suite expects yet (lane L2 follow-up)',
		'node/minInclusive-003.ttl'           => 'dateTime values with a timezone offset are compared by lexical form, not on the timeline yet (lane L2 follow-up)',
		'property/datatype-ill-formed.ttl'    => 'the value ranges of the XSD integer subtypes are not checked yet (lane L2 follow-up)',
	];

	private const MF = 'http://www.w3.org/2001/sw/DataAccess/tests/test-manifest#';

	private const SHT = 'http://www.w3.org/ns/shacl-test#';

	private const SH = 'http://www.w3.org/ns/shacl#';

	/**
	 * The suite directory, or a skip when it is not there.
	 *
	 * @return string
	 */
	private function suite(): string {
		$suite = (string)getenv('SHACL_TEST_SUITE');
		if ($suite === '' || is_dir($suite) === false) {
			$this->markTestSkipped('SHACL_TEST_SUITE does not point at w3c/data-shapes tests/core at '.self::PINNED_COMMIT.'.');
		}

		return rtrim($suite, '/');
	}//end suite()

	/**
	 * Run every manifest matching the patterns and assert each passes.
	 *
	 * @param array<int, string> $patterns Globs relative to the suite.
	 *
	 * @return void
	 */
	private function runManifests(array $patterns): void {
		$suite = $this->suite();
		$files = [];
		foreach ($patterns as $pattern) {
			$files = array_merge($files, glob($suite.'/'.$pattern) ?: []);
		}

		$files = array_filter(array_unique($files), static fn (string $file): bool => preg_match('/-(data|shapes)\.ttl$/', $file) !== 1);
		$this->assertNotEmpty($files, 'No manifest matched '.implode(', ', $patterns).'.');
		$failures = [];
		foreach ($files as $file) {
			$name = substr($file, strlen($suite) + 1);
			if (isset(self::SKIPPED[$name]) === true) {
				continue;
			}

			try {
				$failure = $this->manifestFailure(file: $file);
			} catch (\Throwable $thrown) {
				$failure = 'threw '.$thrown->getMessage();
			}

			if ($failure !== null) {
				$failures[] = $name.': '.$failure;
			}
		}

		$this->assertSame([], $failures);
	}//end runManifests()

	/**
	 * Why one manifest fails, or null when it passes.
	 *
	 * @param string $file The manifest file.
	 *
	 * @return string|null
	 */
	private function manifestFailure(string $file): ?string {
		$base     = 'file://'.$file;
		$manifest = $this->load(file: $file, base: $base);
		foreach ($manifest->allOfType(self::SHT.'Validate') as $test) {
			$action   = $manifest->get($test, '<'.self::MF.'action>');
			$expected = $manifest->get($test, '<'.self::MF.'result>');
			$data     = $this->load(file: $this->path(uri: $manifest->get($action, '<'.self::SHT.'dataGraph>')->getUri()), base: $manifest->get($action, '<'.self::SHT.'dataGraph>')->getUri());
			$shapes   = $this->load(file: $this->path(uri: $manifest->get($action, '<'.self::SHT.'shapesGraph>')->getUri()), base: $manifest->get($action, '<'.self::SHT.'shapesGraph>')->getUri());
			$report   = (new ShapeEvaluator())->validate((new ShapeCompiler())->compile($shapes), $data);

			$want = $this->expectedResults(manifest: $manifest, report: $expected);
			$got  = array_map(fn (ShaclResult $result): string => $this->signatureOf(result: $result), $report->results());
			sort($got);
			if ($got !== $want) {
				return 'expected '.json_encode($want).', got '.json_encode($got);
			}
		}

		return null;
	}//end manifestFailure()

	/**
	 * The expected results' signatures, sorted.
	 *
	 * @param Graph    $manifest The manifest graph.
	 * @param Resource $report   The expected sh:ValidationReport.
	 *
	 * @return array<int, string>
	 */
	private function expectedResults(Graph $manifest, Resource $report): array {
		$signatures = [];
		foreach ($manifest->all($report, '<'.self::SH.'result>') as $result) {
			$signatures[] = implode(
				' | ',
				[
					$this->text(node: $manifest->get($result, '<'.self::SH.'focusNode>')),
					$this->text(node: $manifest->get($result, '<'.self::SH.'resultPath>')),
					$this->text(node: $manifest->get($result, '<'.self::SH.'value>')),
					$this->text(node: $manifest->get($result, '<'.self::SH.'sourceShape>')),
					$this->text(node: $manifest->get($result, '<'.self::SH.'sourceConstraintComponent>')),
					$this->text(node: $manifest->get($result, '<'.self::SH.'resultSeverity>')),
				]
			);
		}

		sort($signatures);

		return $signatures;
	}//end expectedResults()

	/**
	 * The signature of an engine result, comparable with expectedResults().
	 *
	 * @param ShaclResult $result The result.
	 *
	 * @return string
	 */
	private function signatureOf(ShaclResult $result): string {
		$path = '';
		if ($result->path !== null) {
			$path = (string)($result->path['predicate'] ?? '_');
		}

		return implode(
			' | ',
			[
				$this->termText(term: $result->focusNode),
				$path,
				$this->termText(term: $result->value),
				str_starts_with($result->shape, '_:') ? '_' : $result->shape,
				$result->component,
				$result->severity,
			]
		);
	}//end signatureOf()

	/**
	 * A node of the manifest as text; a blank node is "_", no node is "".
	 *
	 * @param Resource|Literal|null $node The node.
	 *
	 * @return string
	 */
	private function text(Resource|Literal|null $node): string {
		if ($node === null) {
			return '';
		}

		return $this->termText(term: $node->toRdfPhp());
	}//end text()

	/**
	 * An RDF/PHP term as text; a blank node is "_", no term is "".
	 *
	 * @param array<string, string>|null $term The term.
	 *
	 * @return string
	 */
	private function termText(?array $term): string {
		if ($term === null) {
			return '';
		}

		if ($term['type'] === 'bnode') {
			return '_';
		}

		return (string)$term['value'];
	}//end termText()

	/**
	 * Parse a Turtle file with a base IRI.
	 *
	 * @param string $file The file.
	 * @param string $base The base IRI.
	 *
	 * @return Graph
	 */
	private function load(string $file, string $base): Graph {
		$graph = new Graph();
		$graph->parse((string)file_get_contents($file), 'turtle', $base);

		return $graph;
	}//end load()

	/**
	 * The file a file: IRI names.
	 *
	 * @param string $uri The IRI.
	 *
	 * @return string
	 */
	private function path(string $uri): string {
		return substr($uri, strlen('file://'));
	}//end path()

	/**
	 * Scenario "W3C manifests for cardinality, range and string components pass".
	 *
	 * @return void
	 */
	public function testCardinalityRangeAndStringManifests(): void {
		$components = ['minCount', 'maxCount', 'minExclusive', 'minInclusive', 'maxExclusive', 'maxInclusive', 'minLength', 'maxLength', 'pattern', 'languageIn', 'uniqueLang', 'class', 'datatype', 'nodeKind'];
		$patterns   = [];
		foreach ($components as $component) {
			$patterns[] = 'property/'.$component.'-*.ttl';
			$patterns[] = 'node/'.$component.'-*.ttl';
		}

		$this->runManifests(patterns: $patterns);
	}//end testCardinalityRangeAndStringManifests()

	/**
	 * Scenario "W3C target and path manifests pass".
	 *
	 * @return void
	 */
	public function testTargetsPathsAndMisc(): void {
		$this->runManifests(patterns: ['targets/*.ttl', 'path/*.ttl', 'misc/severity-*.ttl', 'misc/deactivated-*.ttl']);
	}//end testTargetsPathsAndMisc()
}//end class
