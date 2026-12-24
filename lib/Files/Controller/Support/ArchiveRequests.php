<?php

/**
 * ArchiveRequests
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

use OCP\IRequest;
use OCP\IUserSession;

/**
 * Reads an archive request off the HTTP request and the session.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class ArchiveRequests {
	/**
	 * Take the request and the session.
	 *
	 * @param IRequest     $request     The HTTP request.
	 * @param IUserSession $userSession The session: a caller without a user gets published files only.
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * The request for an object.
	 *
	 * @param string $id The identifier of the object.
	 *
	 * @return ArchiveRequest
	 */
	public function forObject(string $id): ArchiveRequest {
		$caller = new ArchiveCaller(zipName: $this->request->getParam(key: 'filename'), signedIn: $this->userSession->getUser() !== null);

		return new ArchiveRequest(id: $id, caller: $caller);
	}//end forObject()
}//end class
