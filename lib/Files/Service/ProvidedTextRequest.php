<?php

/**
 * OpenRegister ProvidedTextRequest.
 *
 * A request to index text a caller already extracted (for example by OCR) as the content of a file.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service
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

namespace OCA\OpenRegister\Files\Service;

/**
 * A request to index text a caller already extracted (for example by OCR) as the content of a file.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class ProvidedTextRequest {
	/**
	 * The provided text.
	 *
	 * @var string
	 */
	public readonly string $text;

	/**
	 * The extraction method recorded with the chunks.
	 *
	 * @var string
	 */
	public readonly string $method;

	/**
	 * OCR words with positions, `[{text, page, box: {x, y, w, h}}]`; null when the provider has none.
	 *
	 * @var array<mixed>|null
	 */
	public readonly ?array $words;

	/**
	 * Constructor.
	 *
	 * @param int                     $fileId        The Nextcloud file id the text belongs to.
	 * @param ProvidedText            $provided      The text, its extraction method and its OCR words.
	 * @param array<int, string>|null $entityTypes   Entity types to detect; null for all.
	 * @param array<string, mixed>    $policyContext The redaction policy context (`requestRef` scopes request rules).
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-images-and-image-content-are-detected-through-one-seam-req-ais-001
	 */
	public function __construct(
		public readonly int $fileId,
		ProvidedText $provided,
		public readonly ?array $entityTypes = null,
		public readonly array $policyContext = [],
	) {
		$this->text   = $provided->text;
		$this->method = $provided->method;
		$this->words  = $provided->words;
	}//end __construct()

	/**
	 * The extraction options this request asks for: its entity types and its redaction policy context.
	 *
	 * @return FileExtractionOptions The options, with no forced re-extraction.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function extractionOptions(): FileExtractionOptions {
		return new FileExtractionOptions(entityTypes: $this->entityTypes, policyContext: $this->policyContext);
	}//end extractionOptions()
}//end class
