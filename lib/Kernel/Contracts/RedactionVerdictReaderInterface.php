<?php
/**
 * RedactionVerdictReaderInterface: the irreversibility verdict kept on an anonymised copy.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * Reads the verdict the redaction verifier stored on an anonymised copy:
 * `clean`, `leaking` or `unverifiable`.
 *
 * Search asks it before quoting a passage from a copy's text; file handling
 * answers it from the copy's file metadata and is bound to this contract in
 * its own registrar.
 *
 * @spec openspec/changes/search-dutch-language-quality/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
 */
interface RedactionVerdictReaderInterface {

	/**
	 * The verdict stored on a file, or null when it has none or it cannot be read.
	 *
	 * @param int $fileId The Nextcloud file id of the copy.
	 *
	 * @return string|null The verdict, or null.
	 *
	 * @spec openspec/changes/search-dutch-language-quality/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
	 */
	public function verdictOf(int $fileId): ?string;
}//end interface
