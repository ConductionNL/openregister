<?php

/**
 * SanitizationPaths
 *
 * Where one sanitisation run reads its document and where it writes the
 * sanitised copy. The two may be the same path.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File\Sanitizer
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-a-value-inside-a-metadata-field-is-masked-and-unmaskable-fields-are-named-req-rrs-004
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File\Sanitizer;

/**
 * The source and destination path of one sanitisation run.
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-a-value-inside-a-metadata-field-is-masked-and-unmaskable-fields-are-named-req-rrs-004
 */
final readonly class SanitizationPaths {
	/**
	 * Constructor.
	 *
	 * @param string $sourcePath Path to the source document.
	 * @param string $destPath   Path to write the sanitised output.
	 */
	public function __construct(
		public string $sourcePath,
		public string $destPath
	) {
	}//end __construct()

	/**
	 * A run that overwrites its source with the sanitised copy.
	 *
	 * @param string $path The document's path.
	 *
	 * @return self
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-a-value-inside-a-metadata-field-is-masked-and-unmaskable-fields-are-named-req-rrs-004
	 */
	public static function inPlace(string $path): self {
		return new self(sourcePath: $path, destPath: $path);
	}//end inPlace()
}//end class
