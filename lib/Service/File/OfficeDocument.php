<?php

/**
 * The bytes of an office file and the type they are read as.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

/**
 * An office file (DOCX or ODT) as bytes, with the MIME type that decides where its media live.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */
final class OfficeDocument {

	/**
	 * Constructor.
	 *
	 * @param string $bytes    The office file.
	 * @param string $mimeType Its type.
	 */
	public function __construct(
		public readonly string $bytes,
		public readonly string $mimeType
	) {
	}//end __construct()
}//end class
