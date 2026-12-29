<?php

/**
 * ShapeGraph: attached slices as one graph, with a fingerprint.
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

use InvalidArgumentException;
use OCA\OpenRegister\Service\Shacl\ShapeGraph;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Two slices make one graph; the fingerprint follows every body.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
 */
#[CoversClass(ShapeGraph::class)]
final class ShapeGraphTest extends TestCase {

	private const ONE = '@prefix sh: <http://www.w3.org/ns/shacl#> . <http://example.org/a> sh:targetClass <http://example.org/A> .';

	private const TWO = '@prefix sh: <http://www.w3.org/ns/shacl#> . <http://example.org/b> sh:targetClass <http://example.org/B> .';

	/**
	 * Both slices' shapes are in the one graph.
	 *
	 * @return void
	 */
	public function testTheSlicesMakeOneGraph(): void {
		$shapes = ShapeGraph::fromSlices([['format' => 'turtle', 'body' => self::ONE], ['format' => 'turtle', 'body' => self::TWO]]);

		$this->assertCount(2, $shapes->graph->resourcesMatching('http://www.w3.org/ns/shacl#targetClass'));
		$this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $shapes->fingerprint);
	}//end testTheSlicesMakeOneGraph()

	/**
	 * The fingerprint changes with a body and stays with the same bodies.
	 *
	 * @return void
	 */
	public function testTheFingerprintFollowsTheBodies(): void {
		$first = ShapeGraph::fromSlices([['format' => 'turtle', 'body' => self::ONE]])->fingerprint;

		$this->assertSame($first, ShapeGraph::fromSlices([['format' => 'turtle', 'body' => self::ONE]])->fingerprint);
		$this->assertNotSame($first, ShapeGraph::fromSlices([['format' => 'turtle', 'body' => self::TWO]])->fingerprint);
		$this->assertNotSame($first, ShapeGraph::fromSlices([['format' => 'turtle', 'body' => self::ONE], ['format' => 'turtle', 'body' => self::TWO]])->fingerprint);
	}//end testTheFingerprintFollowsTheBodies()

	/**
	 * A slice that does not parse, or of an unknown format, is refused.
	 *
	 * @return void
	 */
	public function testABrokenSliceIsRefused(): void {
		try {
			ShapeGraph::fromSlices([['format' => 'turtle', 'body' => '<a> <b> .']]);
			$this->fail('A broken slice must be refused.');
		} catch (InvalidArgumentException $refusal) {
			$this->assertStringStartsWith('Shapes slice 0 does not parse', $refusal->getMessage());
		}

		$this->expectExceptionMessage('Shapes slice 0 has an unknown format.');
		ShapeGraph::fromSlices([['format' => 'rdfxml-ish', 'body' => self::ONE]]);
	}//end testABrokenSliceIsRefused()
	/**
	 * A JSON-LD slice with an inline context parses; one whose context is a URL
	 * is refused naming that context, and nothing is fetched.
	 *
	 * @return void
	 */
	public function testARemoteJsonLdContextIsNeverFetched(): void {
		$inline = '{"@context": {"sh": "http://www.w3.org/ns/shacl#"}, "@id": "http://example.org/S", "@type": "sh:NodeShape",'
			.' "sh:targetClass": {"@id": "http://example.org/Person"}}';
		$graph  = ShapeGraph::fromSlices([['format' => 'jsonld', 'body' => $inline], ['format' => 'turtle', 'body' => self::ONE]])->graph;
		$this->assertSame(
			'http://example.org/Person',
			$graph->resource('http://example.org/S')->get('<http://www.w3.org/ns/shacl#targetClass>')?->getUri()
		);

		// Port 9 (discard) on loopback: a fetch would fail with a connection
		// error, not with the loader's refusal asserted below.
		$remote = '{"@context": "http://127.0.0.1:9/context.jsonld", "@id": "http://example.org/S", "@type": "sh:NodeShape"}';
		try {
			ShapeGraph::fromSlices([['format' => 'jsonld', 'body' => $remote]]);
			$this->fail('A slice with a remote context was parsed.');
		} catch (InvalidArgumentException $refusal) {
			$this->assertStringStartsWith('Shapes slice 0 does not parse: Loading http://127.0.0.1:9/context.jsonld', $refusal->getMessage());
			$messages = [];
			for ($cause = $refusal; $cause !== null; $cause = $cause->getPrevious()) {
				$messages[] = $cause->getMessage();
			}

			$this->assertContains(
				'The remote JSON-LD context "http://127.0.0.1:9/context.jsonld" is not loaded; put the context in the document.',
				$messages,
				'the local-only loader refused the context, so nothing was fetched'
			);
		}
	}//end testARemoteJsonLdContextIsNeverFetched()
}//end class
