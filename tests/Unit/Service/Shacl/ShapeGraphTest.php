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
}//end class
