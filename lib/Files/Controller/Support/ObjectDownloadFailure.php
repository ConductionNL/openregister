<?php

/**
 * OpenRegister object download failure
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Files\Controller\Support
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

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The error answer for an object files download that failed, moved unchanged from ObjectFilesArchiveController.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class ObjectDownloadFailure {
	/**
	 * The error answer for a download that failed.
	 *
	 * @param \Exception $exception What went wrong.
	 * @param string     $id        The identifier of the object, named in an ambiguity.
	 *
	 * @return JSONResponse 404 for an unknown object, 409 for an ambiguous identifier, 500 otherwise.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function answer(\Exception $exception, string $id): JSONResponse {
		if ($exception instanceof DoesNotExistException) {
			return new JSONResponse(data: ['error' => 'Object not found'], statusCode: 404);
		}

		if ($exception instanceof MultipleObjectsReturnedException) {
			$message = sprintf('Identifier "%s" matches more than one object in this register and schema', $id);
			return new JSONResponse(data: ['message' => $message, 'error' => 'ambiguous-identifier'], statusCode: Http::STATUS_CONFLICT);
		}

		return new JSONResponse(data: ['error' => 'Internal server error'], statusCode: 500);
	}//end answer()
}//end class
