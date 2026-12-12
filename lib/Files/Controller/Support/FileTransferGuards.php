<?php

/**
 * OpenRegister file transfer guards
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Files\Controller\Support;

use OCA\OpenRegister\Service\File\DocumentStoreMoveGuard;
use OCA\OpenRegister\Service\File\PublishedDigestReader;
use OCA\OpenRegister\Service\File\PublishedDownloadGuard;
use OCA\OpenRegister\Service\File\UploadMalwareCheck;

/**
 * The checks on bytes moving in and out: the store move hold, the published seal and the malware scan; each is null when absent.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class FileTransferGuards {
	/**
	 * Bundle the services.
	 *
	 * @param ?DocumentStoreMoveGuard $moveGuard          Holds uploads off a register being moved.
	 * @param ?PublishedDigestReader  $publishedDigests   The seal of a published file, for its verify endpoint.
	 * @param ?PublishedDownloadGuard $publishedDownloads Checks a published file against its seal before it is served.
	 * @param ?UploadMalwareCheck     $malwareCheck       Scans every upload before it is written; an upload is refused without it.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		public readonly ?DocumentStoreMoveGuard $moveGuard = null,
		public readonly ?PublishedDigestReader $publishedDigests = null,
		public readonly ?PublishedDownloadGuard $publishedDownloads = null,
		public readonly ?UploadMalwareCheck $malwareCheck = null,
	) {
	}//end __construct()
}//end class
