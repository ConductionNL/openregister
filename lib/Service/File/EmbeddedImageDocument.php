<?php

/**
 * A document whose embedded images get regions burned into them: its bytes, its type and its name.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-every-redaction-path-reaches-the-seam-req-ais-004
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

/**
 * The bytes of a DOCX, ODT or PDF, the type they are read as, and the source name a refusal names.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-every-redaction-path-reaches-the-seam-req-ais-004
 */
final class EmbeddedImageDocument {

	/**
	 * Constructor.
	 *
	 * @param string $bytes    The document.
	 * @param string $mimeType Its type.
	 * @param string $fileName The source name, for the refusal.
	 */
	public function __construct(
		public readonly string $bytes,
		public readonly string $mimeType,
		public readonly string $fileName
	) {
	}//end __construct()
}//end class
