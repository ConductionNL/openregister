<?php

/**
 * One part of an upload: its number and its bytes.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-large-file-uploads-in-parts-with-stated-boundaries-req-lfh-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

/**
 * A part as the caller sent it; ChunkedUploadService checks its number and length against the plan.
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-large-file-uploads-in-parts-with-stated-boundaries-req-lfh-002
 */
final class UploadPart {

	/**
	 * Constructor.
	 *
	 * @param int    $n     The part number, from 1.
	 * @param string $bytes The part's bytes.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-large-file-uploads-in-parts-with-stated-boundaries-req-lfh-002
	 */
	public function __construct(
		public readonly int $n,
		public readonly string $bytes,
	) {
	}//end __construct()
}//end class
