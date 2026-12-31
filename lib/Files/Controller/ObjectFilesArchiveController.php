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

use OCA\OpenRegister\Files\Controller\Support\ObjectDownloadFailure;
use OCA\OpenRegister\Files\Controller\Support\ObjectFilesArchiveDownload;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\ReadPurposeCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\ReadPurposeRefusalReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\WriteCause;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * The bulk download of an object's files: `GET /api/objects/{register}/{schema}/{id}/files/download`.
 *
 * Moved from ObjectsController::downloadFiles() unchanged: the object is looked up and its
 * access checked first, then ObjectFilesArchiveDownload has file storage build the archive and
 * records one audit entry without ever breaking the download.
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
	 * @param ObjectFilesArchiveDownload     $download     Builds, answers and audits the ZIP of the object's files.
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
			return $this->purposeRefusal(objectService: $objectService) ?? $this->archiveDownload(id: $id, objectService: $objectService);
		} catch (\Exception $exception) {
			return (new ObjectDownloadFailure())->answer(exception: $exception, id: $id);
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
		// Get the object to ensure it exists and we have access.
		$object = (new WriteCause())->asLookup(fn () => $objectService->find(id: $id));

		// The optional custom filename comes from the query parameters.
		return $this->download->respond(object: $object, zipName: $this->request->getParam(key: 'filename'));
	}//end archiveDownload()

	/**
	 * The refusal of a download whose schema asks for a purpose the request does not carry, or null.
	 *
	 * @param ObjectOperationsInterface $objectService The object service, register and schema set.
	 *
	 * @return JSONResponse|null The refusal, or null when the download may proceed.
	 *
	 * @spec openspec/specs/verwerkingsregister-api/spec.md
	 */
	private function purposeRefusal(ObjectOperationsInterface $objectService): ?JSONResponse {
		if ($this->purposeGuard === null) {
			return null;
		}

		try {
			$this->purposeGuard->enforce(
				register: $objectService->getCurrentRegisterEntity(),
				schema: $objectService->getCurrentSchemaEntity()
			);
		} catch (ReadPurposeRefusalReaderInterface $refusal) {
			return new JSONResponse(data: $refusal->toResponseBody(), statusCode: $refusal->getStatusCode());
		}

		return null;
	}//end purposeRefusal()
}//end class
