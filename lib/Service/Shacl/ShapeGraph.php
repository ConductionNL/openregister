<?php

/**
 * OpenRegister ShapeGraph
 *
 * The shapes graph of a schema: its attached slices parsed into one graph.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Shacl
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);
namespace OCA\OpenRegister\Service\Shacl;

use EasyRdf\Graph;
use InvalidArgumentException;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDocumentParser;
use Throwable;

/**
 * The union of a schema's attached shapes slices (`configuration.shacl.shapes`)
 * as one EasyRdf graph, with a fingerprint of the slice bodies.
 *
 * The fingerprint is part of the CompiledShapes cache key, so any change to a
 * slice body compiles again. A slice that does not parse is refused here;
 * the save-time rules should already have refused it.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
 */
final class ShapeGraph {

	/**
	 * Slice formats and the EasyRdf parser of each.
	 */
	private const FORMATS = ['turtle' => 'turtle', 'jsonld' => 'jsonld', 'json-ld' => 'jsonld'];

	/**
	 * Constructor.
	 *
	 * @param Graph  $graph       The union of the slices.
	 * @param string $fingerprint The sha256 over the slice bodies, in order.
	 */
	private function __construct(
		public readonly Graph $graph,
		public readonly string $fingerprint,
	) {
	}//end __construct()

	/**
	 * Parse the attached slices.
	 *
	 * @param array<int, array<string, mixed>> $slices The `shapes` entries: `format` and `body` are read.
	 *
	 * @return self
	 *
	 * @throws InvalidArgumentException When a slice has an unknown format or does not parse.
	 */
	public static function fromSlices(array $slices): self {
		$graph = new Graph();
		foreach (array_values($slices) as $index => $slice) {
			$body   = (string)($slice['body'] ?? '');
			$format = (self::FORMATS[strtolower((string)($slice['format'] ?? 'turtle'))] ?? null);
			if ($format === null) {
				throw new InvalidArgumentException(message: 'Shapes slice '.$index.' has an unknown format.');
			}

			try {
				self::parseInto(graph: $graph, body: $body, format: $format);
			} catch (Throwable $failure) {
				throw new InvalidArgumentException(message: 'Shapes slice '.$index.' does not parse: '.$failure->getMessage(), previous: $failure);
			}

		}

		return new self(graph: $graph, fingerprint: self::fingerprintOf(slices: $slices));
	}//end fromSlices()

	/**
	 * Parse one slice into the union graph.
	 *
	 * A JSON-LD slice goes through the schema import's RdfDocumentParser, whose
	 * document loader refuses every remote `@context`: EasyRdf's own JSON-LD
	 * parser would fetch it, so a slice body could make the server request a
	 * URL. The triples are added as N-Triples, whose blank nodes EasyRdf renames
	 * per parse, so two slices never share a blank node.
	 *
	 * @param Graph  $graph  The union graph.
	 * @param string $body   The slice body.
	 * @param string $format turtle or jsonld.
	 *
	 * @return void
	 *
	 * @throws \Throwable When the slice does not parse or names a remote context.
	 */
	private static function parseInto(Graph $graph, string $body, string $format): void {
		if ($format !== 'jsonld') {
			$graph->parse($body, $format);
			return;
		}

		$parsed = (new RdfDocumentParser())->parse(body: $body, options: ['format' => 'jsonld']);
		$graph->parse($parsed->serialise('ntriples'), 'ntriples');
	}//end parseInto()

	/**
	 * The sha256 over the slice bodies, in order, without parsing them.
	 *
	 * @param array<int, array<string, mixed>> $slices The `shapes` entries.
	 *
	 * @return string
	 */
	public static function fingerprintOf(array $slices): string {
		$hashes = array_map(static fn (array $slice): string => hash('sha256', (string)($slice['body'] ?? '')), array_values($slices));

		return hash('sha256', implode("\n", $hashes));
	}//end fingerprintOf()
}//end class
