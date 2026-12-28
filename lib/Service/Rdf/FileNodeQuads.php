<?php

/**
 * OpenRegister file node quads
 *
 * Describes the files attached to an object as schema:MediaObject nodes, never their bytes.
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
 * File nodes of design section 3.4.
 *
 * Each formatted file (FileFormattingHandler's shape) with a download URL becomes a node whose IRI is that
 * URL, typed `schema:MediaObject`, with `schema:name`, `schema:encodingFormat`, `schema:contentSize` and
 * `schema:dateModified`, linked from the thing by `schema:associatedMedia`. A file without a download URL
 * (not shared) gets no node: it has no IRI to name it by.
 *
 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-every-syntax-must-carry-the-same-triples-as-the-json-ld
 */
class FileNodeQuads {

	private const SCHEMA = 'https://schema.org/';
	private const XSD    = 'http://www.w3.org/2001/XMLSchema#';

	/**
	 * The graph the quads are written in, or null.
	 *
	 * @var string|null
	 */
	private ?string $graph = null;

	/**
	 * A builder that writes its quads in this graph.
	 *
	 * @param string|null $graph The graph name (the register IRI), or null.
	 *
	 * @return self The builder.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-every-syntax-must-carry-the-same-triples-as-the-json-ld
	 */
	public function withGraph(?string $graph): self {
		$copy        = clone $this;
		$copy->graph = $graph;
		return $copy;
	}//end withGraph()

	/**
	 * The quads describing an object's files.
	 *
	 * @param array<int, array<string, mixed>> $files The formatted files.
	 * @param string                           $thing The object's thing IRI.
	 *
	 * @return array<int, array<string, string>> The quads.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-every-syntax-must-carry-the-same-triples-as-the-json-ld
	 */
	public function quads(array $files, string $thing): array {
		$quads = [];
		foreach ($files as $file) {
			$url = $file['downloadUrl'] ?? null;
			if (is_string($url) === true && $url !== '') {
				$quads = array_merge($quads, [$this->quad(triple: [$thing, self::SCHEMA.'associatedMedia', $url])], $this->describe(file: $file, url: $url));
			}
		}

		return $quads;
	}//end quads()

	/**
	 * The node's own quads: its type and the properties the file has.
	 *
	 * @param array<string, mixed> $file The formatted file.
	 * @param string               $url  The download URL, the node's IRI.
	 *
	 * @return array<int, array<string, string>> The quads.
	 */
	private function describe(array $file, string $url): array {
		$values = [
			'http://www.w3.org/1999/02/22-rdf-syntax-ns#type' => self::SCHEMA.'MediaObject',
			self::SCHEMA.'name' => $this->literal(value: $file['title'] ?? null, type: null),
			self::SCHEMA.'encodingFormat' => $this->literal(value: $file['type'] ?? null, type: null),
			self::SCHEMA.'contentSize' => $this->literal(value: $file['size'] ?? null, type: self::XSD.'integer'),
			self::SCHEMA.'dateModified' => $this->literal(value: $file['modified'] ?? null, type: self::XSD.'dateTime'),
		];
		$quads = [];
		foreach (array_filter($values, static fn (?string $object): bool => $object !== null) as $predicate => $object) {
			$quads[] = $this->quad(triple: [$url, $predicate, $object]);
		}

		return $quads;
	}//end describe()

	/**
	 * A literal in hardf's encoding, or null for an empty value.
	 *
	 * @param mixed       $value The value.
	 * @param string|null $type  The datatype IRI, or null for a plain string.
	 *
	 * @return string|null The literal.
	 */
	private function literal(mixed $value, ?string $type): ?string {
		$text = $this->text(value: $value);
		if ($text === null) {
			return null;
		}

		if ($type === null) {
			return '"'.$text.'"';
		}

		return '"'.$text.'"^^'.$type;
	}//end literal()

	/**
	 * A scalar value as text, or null for an empty or non-scalar value.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null The text.
	 */
	private function text(mixed $value): ?string {
		if (is_scalar($value) === false) {
			return null;
		}

		$text = (string) $value;
		if ($text === '') {
			return null;
		}

		return $text;
	}//end text()

	/**
	 * One quad in this builder's graph.
	 *
	 * @param array{0: string, 1: string, 2: string} $triple Subject, predicate, object.
	 *
	 * @return array<string, string> The quad.
	 */
	private function quad(array $triple): array {
		$quad = ['subject' => $triple[0], 'predicate' => $triple[1], 'object' => $triple[2]];
		if ($this->graph !== null) {
			$quad['graph'] = $this->graph;
		}

		return $quad;
	}//end quad()
}//end class
