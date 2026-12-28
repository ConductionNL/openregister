<?php

/**
 * OpenRegister RDF serialiser registry
 *
 * Writes quads in one RDF syntax: hardf for N-Triples, N-Quads and TriG, EasyRdf for grouped Turtle and RDF/XML.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rdf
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

namespace OCA\OpenRegister\Service\Rdf;


use EasyRdf\Graph;
use InvalidArgumentException;
use pietercolpaert\hardf\TriGWriter;

/**
 * The non-streaming path (single objects and pages) of design section 4.2.
 *
 * Quads are hardf arrays: `subject`, `predicate`, `object` and optional `graph`, literals written as
 * `"value"@lang` or `"value"^^datatype`. N-Triples, N-Quads and TriG are written by hardf; Turtle and RDF/XML
 * by EasyRdf from a graph loaded from hardf's N-Triples, because EasyRdf groups subjects and quotes XML names.
 * JSON-LD is not written here: JsonLdSerializer is the source every other syntax is converted from.
 *
 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-object-reads-must-serve-six-rdf-syntaxes-by-content-negotiation-and-by-format
 */
class RdfSerialiserRegistry {

	/**
	 * The prefixes declared in Turtle and TriG output.
	 */
	public const PREFIXES = [
		'rdf' => 'http://www.w3.org/1999/02/22-rdf-syntax-ns#',
		'xsd' => 'http://www.w3.org/2001/XMLSchema#',
		'schema' => 'https://schema.org/',
		'foaf' => 'http://xmlns.com/foaf/0.1/',
		'or' => 'https://openregister.app/ns#',
	];

	/**
	 * Write quads in one syntax.
	 *
	 * @param array<int, array<string, string>> $quads  The quads.
	 * @param RdfFormat                         $format The syntax.
	 *
	 * @return string The document.
	 *
	 * @throws InvalidArgumentException For JSON-LD, which JsonLdSerializer writes.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-object-reads-must-serve-six-rdf-syntaxes-by-content-negotiation-and-by-format
	 */
	public function serialise(array $quads, RdfFormat $format): string {
		return match ($format) {
			RdfFormat::NTriples => $this->hardf(quads: $this->withoutGraph(quads: $quads), options: ['format' => 'n-triples']),
			RdfFormat::NQuads => $this->hardf(quads: $quads, options: ['format' => 'n-quads']),
			RdfFormat::TriG => $this->hardf(quads: $quads, options: ['format' => 'trig', 'prefixes' => self::PREFIXES]),
			RdfFormat::Turtle => $this->easyRdf(quads: $quads, format: 'turtle'),
			RdfFormat::RdfXml => $this->easyRdf(quads: $quads, format: 'rdfxml'),
			RdfFormat::JsonLd => throw new InvalidArgumentException(message: 'JSON-LD is written by JsonLdSerializer, not from quads.'),
		};
	}//end serialise()

	/**
	 * Write quads with a hardf writer.
	 *
	 * @param array<int, array<string, string>> $quads   The quads.
	 * @param array<string, mixed>              $options The writer options.
	 *
	 * @return string The document.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-object-reads-must-serve-six-rdf-syntaxes-by-content-negotiation-and-by-format
	 */
	private function hardf(array $quads, array $options): string {
		$writer = new TriGWriter($options);
		$writer->addTriples($quads);
		return (string) $writer->end();
	}//end hardf()

	/**
	 * Write quads with EasyRdf, which has no named graphs, so the graph is dropped.
	 *
	 * @param array<int, array<string, string>> $quads  The quads.
	 * @param string                            $format The EasyRdf format name.
	 *
	 * @return string The document.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-object-reads-must-serve-six-rdf-syntaxes-by-content-negotiation-and-by-format
	 */
	private function easyRdf(array $quads, string $format): string {
		$graph = new Graph();
		$graph->parse($this->serialise(quads: $quads, format: RdfFormat::NTriples), 'ntriples');
		return (string) $graph->serialise($format);
	}//end easyRdf()

	/**
	 * The quads with their graph removed, as triples.
	 *
	 * @param array<int, array<string, string>> $quads The quads.
	 *
	 * @return array<int, array<string, string>> The triples.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-object-reads-must-serve-six-rdf-syntaxes-by-content-negotiation-and-by-format
	 */
	private function withoutGraph(array $quads): array {
		return array_map(static fn (array $quad): array => array_diff_key($quad, ['graph' => true]), $quads);
	}//end withoutGraph()
}//end class
