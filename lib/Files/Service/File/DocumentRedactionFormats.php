<?php

/**
 * OpenRegister document redaction formats
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

use OCA\OpenRegister\Files\Service\TextExtraction\EmlParser;
use OCA\OpenRegister\Kernel\Contracts\Files\RedactionSettingsInterface;
use OCA\OpenRegister\Service\File\ImageRedactionService;

/**
 * The format-specific redaction helpers: the image seam, the e-mail parser and the per-entity mask forms; each is null when absent.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class DocumentRedactionFormats {
	/**
	 * Bundle the collaborators.
	 *
	 * @param RedactionSettingsInterface|null $fileSettings The file settings, for the mask form per entity type; null masks nothing.
	 * @param ImageRedactionService|null      $images       The image seam that burns decided regions; without it an image
	 *                                                      is refused, never sent down the text path.
	 * @param EmlParser|null                  $emlParser    Parses an e-mail message for the decoded-content redaction;
	 *                                                      null refuses e-mail messages.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-every-redaction-path-reaches-the-seam-req-ais-004
	 */
	public function __construct(
		public readonly ?RedactionSettingsInterface $fileSettings = null,
		public readonly ?ImageRedactionService $images = null,
		public readonly ?EmlParser $emlParser = null,
	) {
	}//end __construct()
}//end class
