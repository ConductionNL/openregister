<?php

/**
 * OpenRegister: text a caller already extracted, with how and where.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service;

/**
 * Text a caller already extracted (for example by OCR): the text itself, the
 * extraction method recorded with its chunks, and the OCR words with their
 * positions when the provider has them.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class ProvidedText {
	/**
	 * Constructor.
	 *
	 * @param string            $text   The provided text.
	 * @param string            $method The extraction method recorded with the chunks.
	 * @param array<mixed>|null $words  OCR words with positions, `[{text, page, box: {x, y, w, h}}]`; null when the provider has none.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-images-and-image-content-are-detected-through-one-seam-req-ais-001
	 */
	public function __construct(
		public readonly string $text,
		public readonly string $method = 'ocr',
		public readonly ?array $words = null,
	) {
	}//end __construct()
}//end class
