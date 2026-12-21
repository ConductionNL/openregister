<?php

/**
 * OpenRegister Anonymisation Evaluation Corpus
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

/**
 * A named, versioned set of texts with gold annotations, read from the
 * `corpus.json` of a corpus directory.
 *
 * An annotation is `{ type, value, start, end }`, with `start` and `end` byte
 * offsets into the UTF-8 text, `end` exclusive: the unit the detectors
 * report. EvaluationCorpusReader refuses a file that does not have that
 * shape, so a run never scores against half a corpus.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Anonymisation
 *
 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-precision-and-recall-are-measured-over-a-named-corpus-and-published-with-the-detector-version-req-adi-002
 */
final class EvaluationCorpus {

	/**
	 * The file a corpus directory holds.
	 */
	public const FILE = 'corpus.json';

	/**
	 * Constructor.
	 *
	 * @param string $name      The corpus name.
	 * @param string $version   The corpus version.
	 * @param array<int, string> $types     The entity types the corpus annotates.
	 * @param array<int, array<string, mixed>> $documents The documents: id, text and gold (type, value, start, end).
	 *
	 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-precision-and-recall-are-measured-over-a-named-corpus-and-published-with-the-detector-version-req-adi-002
	 */
	public function __construct(
		public readonly string $name,
		public readonly string $version,
		public readonly array $types,
		public readonly array $documents,
	) {
	}//end __construct()
}//end class
