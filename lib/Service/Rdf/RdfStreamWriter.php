<?php

/**
 * OpenRegister RDF stream writer
 *
 * Writes quads page by page in a streamable syntax, so a dump holds one page in memory.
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


use InvalidArgumentException;
use LogicException;
use pietercolpaert\hardf\TriGWriter;

/**
 * The streaming path of design section 4.5: one hardf writer opened once, fed page by page.
 *
 * `open()` declares the prefixes and the graph, `write()` returns the text for one page of quads and
 * `close()` returns what is left (closing dots and braces). Only syntaxes whose RdfFormat::streams() is true
 * can be streamed; the graph is kept for N-Quads and TriG and dropped for Turtle and N-Triples.
 *
 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-a-register-dump-must-stream-in-bounded-memory-and-be-closed-to-anonymous-callers-by-default
 */
class RdfStreamWriter {

	/**
	 * The hardf writer, set by open().
	 *
	 * @var TriGWriter|null
	 */
	private ?TriGWriter $writer = null;

	/**
	 * The graph every quad is written in, or null.
	 *
	 * @var string|null
	 */
	private ?string $graph = null;

	/**
	 * Constructor.
	 *
	 * @param RdfFormat $format The streamable syntax.
	 *
	 * @throws InvalidArgumentException When the syntax cannot stream (JSON-LD, RDF/XML).
	 */
	public function __construct(private readonly RdfFormat $format) {
		if ($format->streams() === false) {
			throw new InvalidArgumentException(message: 'Format "'.$format->value.'" cannot be streamed.');
		}
	}//end __construct()

	/**
	 * Start the document.
	 *
	 * @param array<string, string> $prefixes Prefix to namespace IRI, used by Turtle and TriG.
	 * @param string|null           $graph    The graph name (the register IRI) for N-Quads and TriG.
	 *
	 * @return string The text written so far (the prefix block).
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-a-register-dump-must-stream-in-bounded-memory-and-be-closed-to-anonymous-callers-by-default
	 */
	public function open(array $prefixes, ?string $graph): string {
		$this->graph = null;
		if ($this->format->hasNamedGraph() === true) {
			$this->graph = $graph;
		}

		$this->writer = new TriGWriter(['format' => $this->hardfFormat(), 'prefixes' => $prefixes]);
		return $this->pending();
	}//end open()

	/**
	 * Write one page of quads.
	 *
	 * @param array<int, array<string, string>> $quads The quads; their own graph is replaced by the stream's.
	 *
	 * @return string The text for this page.
	 *
	 * @throws LogicException When open() was not called.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-a-register-dump-must-stream-in-bounded-memory-and-be-closed-to-anonymous-callers-by-default
	 */
	public function write(array $quads): string {
		$writer = $this->opened();
		foreach ($quads as $quad) {
			$writer->addTriple($quad['subject'], $quad['predicate'], $quad['object'], $this->graph);
		}

		return $this->pending();
	}//end write()

	/**
	 * Finish the document.
	 *
	 * @return string The remaining text.
	 *
	 * @throws LogicException When open() was not called.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-a-register-dump-must-stream-in-bounded-memory-and-be-closed-to-anonymous-callers-by-default
	 */
	public function close(): string {
		$rest = (string) $this->opened()->end();
		$this->writer = null;
		return $rest;
	}//end close()

	/**
	 * The open writer.
	 *
	 * @return TriGWriter The writer.
	 *
	 * @throws LogicException When open() was not called.
	 */
	private function opened(): TriGWriter {
		if ($this->writer === null) {
			throw new LogicException(message: 'Call open() before writing.');
		}

		return $this->writer;
	}//end opened()

	/**
	 * The text the writer holds and clears it; hardf's line mode returns null instead of an empty string
	 * (with a string return type), so an empty buffer is read only in the prefixed syntaxes.
	 *
	 * @return string The text.
	 */
	private function pending(): string {
		try {
			return $this->opened()->read();
		} catch (\TypeError) {
			return '';
		}
	}//end pending()

	/**
	 * The hardf format name.
	 *
	 * @return string The name.
	 */
	private function hardfFormat(): string {
		return match ($this->format) {
			RdfFormat::NTriples => 'n-triples',
			RdfFormat::NQuads => 'n-quads',
			RdfFormat::TriG => 'trig',
			default => 'turtle',
		};
	}//end hardfFormat()
}//end class
