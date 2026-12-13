<?php

/**
 * OpenRegister file guard services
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

/**
 * Access, write, restriction, move, seal and malware checks plus the file audit, in two bundles.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class FileGuards {
	/**
	 * Bundle the services.
	 *
	 * @param FileAccessGuards   $access   Who may read or change an object's files, plus the file audit.
	 * @param FileTransferGuards $transfer The move hold, the published seal and the upload malware scan.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		public readonly FileAccessGuards $access = new FileAccessGuards(),
		public readonly FileTransferGuards $transfer = new FileTransferGuards(),
	) {
	}//end __construct()
}//end class
