<?php

/**
 * What an anonymised EML attachment carries: redacted bytes, nothing (unsupported), or a nested message.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/eml-anonymisation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

/**
 * The content of one redacted attachment. A supported attachment carries its
 * decoded, redacted bytes; an unsupported one carries none and is flagged; a
 * `message/rfc822` attachment within the depth cap carries its recursively
 * redacted message.
 *
 * @spec openspec/specs/eml-anonymisation/spec.md
 */
final class AnonymisedEmlContent {
	/**
	 * Constructor.
	 *
	 * @param string|null                 $redactedContent Decoded redacted bytes, or null when unsupported or a nested EML.
	 * @param bool                        $unsupported     True when no redactor handled the MIME; content omitted.
	 * @param AnonymisedEmlStructure|null $nestedEml       Recursively-redacted nested message, or null otherwise.
	 *
	 * @spec openspec/specs/eml-anonymisation/spec.md
	 */
	public function __construct(
		public readonly ?string $redactedContent = null,
		public readonly bool $unsupported = false,
		public readonly ?AnonymisedEmlStructure $nestedEml = null,
	) {
	}//end __construct()
}//end class
