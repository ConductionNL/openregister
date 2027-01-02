<?php

/**
 * OpenRegister RDF format
 *
 * One RDF syntax an object read can be served in: its key, aliases, media type, and whether it streams and carries a named graph.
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

/**
 * The six RDF syntaxes of design section 4.2, in table order (the order breaks ties in negotiation).
 *
 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-object-reads-must-serve-six-rdf-syntaxes-by-content-negotiation-and-by-format
 */
enum RdfFormat: string {
	case JsonLd   = 'jsonld';
	case Turtle   = 'turtle';
	case NTriples = 'ntriples';
	case NQuads   = 'nquads';
	case TriG     = 'trig';
	case RdfXml   = 'rdfxml';

	/**
	 * The media type served in `Content-Type` and matched in `Accept`.
	 *
	 * @return string The media type.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-object-reads-must-serve-six-rdf-syntaxes-by-content-negotiation-and-by-format
	 */
	public function mediaType(): string {
		return match ($this) {
			self::JsonLd => 'application/ld+json',
			self::Turtle => 'text/turtle',
			self::NTriples => 'application/n-triples',
			self::NQuads => 'application/n-quads',
			self::TriG => 'application/trig',
			self::RdfXml => 'application/rdf+xml',
		};
	}//end mediaType()

	/**
	 * The short alternative keys `_format` also accepts.
	 *
	 * @return array<int, string> The aliases.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-object-reads-must-serve-six-rdf-syntaxes-by-content-negotiation-and-by-format
	 */
	public function aliases(): array {
		return match ($this) {
			self::Turtle => ['ttl'],
			self::NTriples => ['nt'],
			self::NQuads => ['nq'],
			self::RdfXml => ['rdf'],
			default => [],
		};
	}//end aliases()

	/**
	 * Whether the syntax can be written quad by quad, so a register dump can stream it.
	 *
	 * @return bool True for Turtle, N-Triples, N-Quads and TriG.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-object-reads-must-serve-six-rdf-syntaxes-by-content-negotiation-and-by-format
	 */
	public function streams(): bool {
		return $this !== self::JsonLd && $this !== self::RdfXml;
	}//end streams()

	/**
	 * Whether the syntax carries a named graph (the register IRI).
	 *
	 * @return bool True for N-Quads and TriG.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-object-reads-must-serve-six-rdf-syntaxes-by-content-negotiation-and-by-format
	 */
	public function hasNamedGraph(): bool {
		return $this === self::NQuads || $this === self::TriG;
	}//end hasNamedGraph()
}//end enum
