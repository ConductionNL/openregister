<?php

/**
 * OpenRegister Schema Import — parses Turtle and JSON-LD into an RDF graph.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Rdf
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

namespace OCA\OpenRegister\Service\SchemaImport\Rdf;

use EasyRdf\Exception as RdfException;
use EasyRdf\Graph;
use EasyRdf\Parser\Exception as RdfParserException;
use EasyRdf\Parser\Turtle;
use ML\JsonLD\Exception\JsonLdException;
use ML\JsonLD\JsonLD;
use ML\JsonLD\NQuads;
use ML\JsonLD\Quad;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;

/**
 * Turns a Turtle or JSON-LD document into an EasyRdf graph, or fails with rdf_parse_failed.
 *
 * JSON-LD is expanded here with InlineJsonLdLoader and handed to EasyRdf as N-Triples,
 * because EasyRdf's own JSON-LD parser lets the library fetch remote contexts.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
class RdfDocumentParser {

	/**
	 * The formats a caller may ask for.
	 *
	 * @var array<int, string>
	 */
	public const FORMATS = ['turtle', 'jsonld', 'auto'];

	/**
	 * Parses a document.
	 *
	 * @param string                $body    The document text.
	 * @param array<string, string> $options `format` (turtle, jsonld or auto, the default: JSON-LD when the text
	 *                                       starts with { or [), and where it came from: `url` (also the base IRI) or `file`.
	 *
	 * @return Graph The graph.
	 *
	 * @throws SchemaFetchException rdf_parse_failed (422) with line, column and the parser message.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	public function parse(string $body, array $options=[]): Graph {
		$base  = $options['url'] ?? null;
		$graph = new Graph(uri: $base);
		try {
			if ($this->resolveFormat(body: $body, format: $options['format'] ?? 'auto') === 'jsonld') {
				$graph->parse(data: $this->jsonLdToNTriples(body: $body, base: $base), format: 'ntriples', uri: $base);
				return $graph;
			}

			(new Turtle())->parse($graph, $body, 'turtle', $base);
		} catch (RdfException | JsonLdException $exception) {
			throw $this->failure(exception: $exception, origin: $options);
		}

		return $graph;
	}//end parse()

	/**
	 * The concrete format of a document.
	 *
	 * @param string $body   The document text.
	 * @param string $format turtle, jsonld or auto.
	 *
	 * @return string turtle or jsonld.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	public function resolveFormat(string $body, string $format): string {
		if ($format !== 'auto') {
			return $format;
		}

		$first = substr(ltrim($body, "\xEF\xBB\xBF \t\r\n"), 0, 1);
		if ($first === '{' || $first === '[') {
			return 'jsonld';
		}

		return 'turtle';
	}//end resolveFormat()

	/**
	 * Expands JSON-LD without loading anything remote and writes its default graph as N-Triples.
	 *
	 * @param string      $body The JSON-LD text.
	 * @param string|null $base The base IRI.
	 *
	 * @return string The N-Triples text.
	 *
	 * @throws JsonLdException When the text is not JSON or names a remote context.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ml/json-ld exposes its processor only through the static JsonLD facade; there is nothing to inject.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function jsonLdToNTriples(string $body, ?string $base): string {
		$document = json_decode($body);
		if (is_object($document) === false && is_array($document) === false) {
			throw new JsonLdException(JsonLdException::LOADING_DOCUMENT_FAILED, 'The document is not valid JSON: '.json_last_error_msg().'.');
		}

		$options = ['documentLoader' => new InlineJsonLdLoader()];
		if ($base !== null) {
			$options['base'] = $base;
		}

		$quads = array_filter(
			JsonLD::toRdf($document, (object) $options),
			static fn (Quad $quad): bool => $quad->getGraph() === null
		);
		return (new NQuads())->serialize(array_values($quads));
	}//end jsonLdToNTriples()

	/**
	 * The rdf_parse_failed error for a parser exception.
	 *
	 * @param RdfException|JsonLdException $exception The parser's exception.
	 * @param array<string, string>        $origin    Where the document came from.
	 *
	 * @return SchemaFetchException The error.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function failure(RdfException|JsonLdException $exception, array $origin): SchemaFetchException {
		$where = $this->parserPosition(exception: $exception);
		return new SchemaFetchException(
			record: [
				'errorCode' => 'rdf_parse_failed',
				'httpStatus' => 422,
				'message' => $this->position(line: $where['line'], column: $where['column']).$where['message'],
				'detail' => $where + array_intersect_key($origin, ['url' => true, 'file' => true]),
				'previous' => $exception,
			]
		);
	}//end failure()

	/**
	 * The line, column and message of a parser exception (the message without EasyRdf's "on line" suffix).
	 *
	 * @param RdfException|JsonLdException $exception The parser's exception.
	 *
	 * @return array{line: int|null, column: int|null, message: string} The position and message.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function parserPosition(RdfException|JsonLdException $exception): array {
		if ($exception instanceof RdfParserException === false) {
			return ['line' => null, 'column' => null, 'message' => $exception->getMessage()];
		}

		return [
			'line' => $exception->getParserLine(),
			'column' => $exception->getParserColumn(),
			'message' => (string) preg_replace('/ on line \d+(, column \d+)?$/', '', $exception->getMessage()),
		];
	}//end parserPosition()

	/**
	 * The "line 42, column 7: " prefix, or an empty string.
	 *
	 * @param int|null $line   The line.
	 * @param int|null $column The column.
	 *
	 * @return string The prefix.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function position(?int $line, ?int $column): string {
		if ($line === null) {
			return '';
		}

		if ($column === null) {
			return 'line '.$line.': ';
		}

		return 'line '.$line.', column '.$column.': ';
	}//end position()

}//end class
