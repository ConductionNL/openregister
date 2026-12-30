<?php

/**
 * OpenRegister dsar case domain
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

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Gdpr\Export\SignedBundle;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The error and download responses of the dsar case API.
 *
 * @spec openspec/specs/dsar-case-api/spec.md
 */
final class DsarCaseResponses {
	/**
	 * A 400 carrying the reason.
	 *
	 * @param string $message Why the request was refused
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/dsar-case-api/spec.md
	 */
	public function badRequest(string $message): JSONResponse {
		return new JSONResponse(
			data: ['error' => $message],
			statusCode: Http::STATUS_BAD_REQUEST
		);
	}//end badRequest()

	/**
	 * The answer to an outcome that was decided but could not be saved.
	 *
	 * @param string $message Why the save failed
	 * @param string $status  The decided outcome
	 *
	 * @return JSONResponse 400 with the message and the decided status
	 *
	 * @spec openspec/specs/dsar-case-api/spec.md
	 */
	public function unsavedOutcome(string $message, string $status): JSONResponse {
		return new JSONResponse(
			data: ['error' => $message, 'status' => $status],
			statusCode: Http::STATUS_BAD_REQUEST
		);
	}//end unsavedOutcome()

	/**
	 * The 404 for a case that is absent or that the caller may not see — indistinguishable (no oracle).
	 *
	 * @return JSONResponse 404
	 *
	 * @spec openspec/specs/dsar-case-api/spec.md
	 */
	public function notFoundOrDenied(): JSONResponse {
		return new JSONResponse(
			data: ['error' => 'Not found or not authorised.'],
			statusCode: Http::STATUS_NOT_FOUND
		);
	}//end notFoundOrDenied()

	/**
	 * The bundle as a download, or a 403 when the token gave none.
	 *
	 * @param string            $id     The case uuid.
	 * @param SignedBundle|null $bundle The bundle the token gave.
	 *
	 * @return DataDownloadResponse|JSONResponse The download, or the 403.
	 *
	 * @spec openspec/specs/dsar-case-api/spec.md
	 */
	public function bundleDownload(string $id, ?SignedBundle $bundle): DataDownloadResponse|JSONResponse {
		if ($bundle === null) {
			return new JSONResponse(
				data: ['error' => 'Invalid, expired, or already-used download token.'],
				statusCode: Http::STATUS_FORBIDDEN
			);
		}

		return new DataDownloadResponse(
			$bundle->getBytes(),
			'dsar-case-' . $id . '.pdf',
			$bundle->getMimeType()
		);
	}//end bundleDownload()
}//end class
