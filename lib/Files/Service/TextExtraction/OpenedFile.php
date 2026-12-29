<?php

/**
 * OpenedFile: a file due for extraction and the modification time it is indexed at.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Files
 * @package  OCA\OpenRegister\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/text-extraction/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\TextExtraction;

use OCA\OpenRegister\Files\Service\ExtractionSource;

/**
 * A file TextExtractionService is about to open, with the mtime its chunks are stamped with.
 *
 * @spec openspec/specs/text-extraction/spec.md
 */
final class OpenedFile {
	/**
	 * Bundle the file and its timestamp.
	 *
	 * @param ExtractionSource $source    The file and its row.
	 * @param int              $timestamp The file's modification time.
	 *
	 * @spec openspec/specs/text-extraction/spec.md
	 */
	public function __construct(
		public readonly ExtractionSource $source,
		public readonly int $timestamp,
	) {
	}//end __construct()

	/**
	 * The text payload of this file, stamped with its modification time.
	 *
	 * @param array<string, mixed> $payload The text payload.
	 *
	 * @return SourceText
	 *
	 * @spec openspec/specs/text-extraction/spec.md
	 */
	public function text(array $payload): SourceText {
		return new SourceText(payload: $payload, sourceTimestamp: $this->timestamp);
	}//end text()
}//end class
