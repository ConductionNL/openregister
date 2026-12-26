<?php

/**
 * ArchiveRequest
 *
 * Serves the download of all files of one object as one ZIP archive.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Files\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Controller\Support;

/**
 * An archive request: the object and who asks.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class ArchiveRequest {
	/**
	 * Name the request.
	 *
	 * @param string        $id     The identifier of the object.
	 * @param ArchiveCaller $caller The requested file name and whether the caller has a user.
	 */
	public function __construct(
		public readonly string $id,
		public readonly ArchiveCaller $caller,
	) {
	}//end __construct()
}//end class
