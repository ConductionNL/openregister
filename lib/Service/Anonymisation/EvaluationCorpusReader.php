<?php

/**
 * OpenRegister Anonymisation Evaluation Corpus Reader
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Anonymisation
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-precision-and-recall-are-measured-over-a-named-corpus-and-published-with-the-detector-version-req-adi-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Anonymisation;

use InvalidArgumentException;

/**
 * Reads an evaluation corpus from the `corpus.json` of a corpus directory, or
 * from its decoded contents, and refuses a file that is not a corpus.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Anonymisation
 *
 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-precision-and-recall-are-measured-over-a-named-corpus-and-published-with-the-detector-version-req-adi-002
 */
final class EvaluationCorpusReader {

	/**
	 * Read a corpus directory.
	 *
	 * @param string $directory The directory holding corpus.json.
	 *
	 * @return EvaluationCorpus
	 *
	 * @throws InvalidArgumentException When the file is missing or not a corpus.
	 *
	 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-precision-and-recall-are-measured-over-a-named-corpus-and-published-with-the-detector-version-req-adi-002
	 */
	public function read(string $directory): EvaluationCorpus {
		$path = rtrim($directory, '/') . '/' . EvaluationCorpus::FILE;
		if (is_file($path) === false) {
			throw new InvalidArgumentException('No corpus at ' . $path . '.');
		}

		$decoded = json_decode((string) file_get_contents($path), true);
		if (is_array($decoded) === false) {
			throw new InvalidArgumentException($path . ' is not JSON.');
		}

		return $this->fromArray(data: $decoded);
	}//end read()

	/**
	 * Build a corpus from its decoded file.
	 *
	 * @param array<string, mixed> $data The decoded corpus.json.
	 *
	 * @return EvaluationCorpus
	 *
	 * @throws InvalidArgumentException When a field is missing or an annotation is malformed.
	 *
	 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-precision-and-recall-are-measured-over-a-named-corpus-and-published-with-the-detector-version-req-adi-002
	 */
	public function fromArray(array $data): EvaluationCorpus {
		$name    = (string) ($data['name'] ?? '');
		$version = (string) ($data['version'] ?? '');
		$types   = array_values(array_filter((array) ($data['types'] ?? []), 'is_string'));
		if ($name === '' || $version === '' || $types === []) {
			throw new InvalidArgumentException('A corpus needs a name, a version and its entity types.');
		}

		$documents = [];
		foreach ((array) ($data['documents'] ?? []) as $document) {
			$documents[] = $this->document(document: $document, types: $types);
		}

		return new EvaluationCorpus(name: $name, version: $version, types: $types, documents: $documents);
	}//end fromArray()

	/**
	 * One document, its annotations checked against the corpus types.
	 *
	 * @param mixed $document The decoded document.
	 * @param array<int, string> $types    The corpus types.
	 *
	 * @return array{id: string, text: string, gold: array<int, array{type: string, value: string, start: int, end: int}>}
	 *
	 * @throws InvalidArgumentException When the document or an annotation is malformed.
	 */
	private function document(mixed $document, array $types): array {
		if (is_array($document) === false || is_string($document['text'] ?? null) === false) {
			throw new InvalidArgumentException('A corpus document needs a text.');
		}

		$gold = [];
		foreach ((array) ($document['gold'] ?? []) as $span) {
			$gold[] = $this->goldSpan(span: $span, types: $types);
		}

		return ['id' => (string) ($document['id'] ?? ''), 'text' => $document['text'], 'gold' => $gold];
	}//end document()

	/**
	 * One gold annotation, checked against the corpus types.
	 *
	 * @param mixed              $span  The decoded annotation.
	 * @param array<int, string> $types The corpus types.
	 *
	 * @return array{type: string, value: string, start: int, end: int}
	 *
	 * @throws InvalidArgumentException When the annotation is malformed.
	 */
	private function goldSpan(mixed $span, array $types): array {
		if (is_array($span) === false || in_array($span['type'] ?? null, $types, true) === false
			|| is_int($span['start'] ?? null) === false || is_int($span['end'] ?? null) === false
		) {
			throw new InvalidArgumentException('A gold annotation needs a corpus type and integer offsets.');
		}

		return ['type' => $span['type'], 'value' => (string) ($span['value'] ?? ''), 'start' => $span['start'], 'end' => $span['end']];
	}//end goldSpan()
}//end class
