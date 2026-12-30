<?php

/**
 * ArchiveOnDisk
 *
 * A zip archive on local disk and the MIME type it was stored under, which
 * the extraction reports as its archive type.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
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
 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs/text-extraction/spec.md#requirement-each-member-is-extracted-and-searchable-on-its-own-req-ams-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\TextExtraction;

/**
 * An archive path and its MIME type.
 *
 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs/text-extraction/spec.md#requirement-each-member-is-extracted-and-searchable-on-its-own-req-ams-002
 */
final readonly class ArchiveOnDisk {
	/**
	 * Constructor.
	 *
	 * @param string $path        The archive path.
	 * @param string $archiveType The archive MIME type.
	 */
	public function __construct(
		public string $path,
		public string $archiveType='application/zip'
	) {
	}//end __construct()
}//end class
