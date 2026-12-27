<?php

/**
 * ObjectFilesArchiveController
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

namespace OCA\OpenRegister\Files\Controller;

use OCA\OpenRegister\Files\Controller\Support\ObjectFilesArchiveDownload;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ReadPurposeCheckInterface;
use OCA\OpenRegister\Service\WriteCause;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * The bulk download of an object's files: `GET /api/objects/{register}/{schema}/{id}/files/download`.
 *
 * Moved from ObjectsController::downloadFiles() unchanged: the object is looked up and its
 * access checked first, file storage builds the archive, and one audit entry records the
 * download without ever breaking it.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/file-actions/spec.md
 */
class ObjectFilesArchiveController extends Controller {
	/**
	 * Build the controller.
	 *
	 * @param IRequest                       $request      The request.
	 * @param ObjectFilesArchiveDownload     $download     The purpose check, the archive and its audit entry.
	 * @param ReadPurposeCheckInterface|null $purposeGuard The doelbinding guard the object GET runs; null reads as before.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		IRequest $request,
		private readonly ObjectFilesArchiveDownload $download,
		private readonly ?ReadPurposeCheckInterface $purposeGuard = null,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Download all files of an object as a ZIP archive
	 *
	 * This method creates a ZIP file containing all files associated with a specific object
	 * and returns it as a downloadable file. The ZIP file includes all files stored in the
	 * object's folder with their original names.
	 *
	 * @param string                    $id            The identifier of the object to download files for
	 * @param string                    $register      The register (identifier or slug) to search within
	 * @param string                    $schema        The schema (identifier or slug) to search within
	 * @param ObjectOperationsInterface $objectService The object service for handling object operations
	 *
	 * @return DataDownloadResponse|JSONResponse Download response or error.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function downloadFiles(
		string $id,
		string $register,
		string $schema,
		ObjectOperationsInterface $objectService,
	): JSONResponse|DataDownloadResponse {
		try {
			// Set the context for the object service.
			$objectService->setRegister(register: $register);
			$objectService->setSchema(schema: $schema);

			// DOELBINDING (#3976), before any file is read: the archive answers the
			// object's content in bulk, so it needs the purpose the object GET needs.
			$refusal = $this->download->purposeRefusal(objectService: $objectService, purposeGuard: $this->purposeGuard);

			return $refusal ?? $this->archiveDownload(id: $id, objectService: $objectService);
		} catch (\Exception $exception) {
			return self::failure(exception: $exception, id: $id);
		}//end try
	}//end downloadFiles()

	/**
	 * Build the archive of the object's files, audit it, and answer it as a download.
	 *
	 * @param string                    $id            The identifier of the object.
	 * @param ObjectOperationsInterface $objectService The object service, register and schema set.
	 *
	 * @return DataDownloadResponse The ZIP file.
	 *
	 * @throws \Exception When the object cannot be found or the archive cannot be built.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function archiveDownload(string $id, ObjectOperationsInterface $objectService): DataDownloadResponse {
		// Get the object to ensure it exists and we have access. The optional custom
		// filename comes from the query parameters.
		$object = (new WriteCause())->asLookup(fn () => $objectService->find(id: $id));

		return $this->download->respond(object: $object, zipName: $this->request->getParam(key: 'filename'));
	}//end archiveDownload()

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
	private static function failure(\Exception $exception, string $id): JSONResponse {
		if ($exception instanceof DoesNotExistException) {
			return new JSONResponse(data: ['error' => 'Object not found'], statusCode: 404);
		}

		if ($exception instanceof MultipleObjectsReturnedException) {
			$message = sprintf('Identifier "%s" matches more than one object in this register and schema', $id);
			return new JSONResponse(data: ['message' => $message, 'error' => 'ambiguous-identifier'], statusCode: 409);
		}

		return new JSONResponse(data: ['error' => 'Internal server error'], statusCode: 500);
	}//end failure()
}//end class
