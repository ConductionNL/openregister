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

use OCA\OpenRegister\Files\Controller\Support\ArchiveCaller;
use OCA\OpenRegister\Files\Controller\Support\ArchiveDownload;
use OCA\OpenRegister\Files\Controller\Support\ArchiveRequest;
use OCA\OpenRegister\Files\Controller\Support\ArchiveZipper;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFilesArchiveInterface;
use OCA\OpenRegister\Kernel\Contracts\ReadPurposeCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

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
	 * Runs the bulk download of the object's files.
	 *
	 * @var ArchiveDownload
	 */
	private readonly ArchiveDownload $download;

	/**
	 * Build the controller.
	 *
	 * @param IRequest                       $request      The request.
	 * @param ObjectFilesArchiveInterface    $archive      Builds the archive and records the download.
	 * @param LoggerInterface                $logger       Logs an audit entry that could not be written.
	 * @param IUserSession                   $userSession  The session: a caller without a user gets published files only.
	 * @param ReadPurposeCheckInterface|null $purposeGuard The doelbinding guard the object GET runs; null reads as before.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		IRequest $request,
		ObjectFilesArchiveInterface $archive,
		LoggerInterface $logger,
		private readonly IUserSession $userSession,
		?ReadPurposeCheckInterface $purposeGuard = null,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

		$this->download = new ArchiveDownload(
			zipper: new ArchiveZipper(archive: $archive, logger: $logger),
			purposeGuard: $purposeGuard
		);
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
		// Set the context for the object service.
		$objectService->setRegister(register: $register);
		$objectService->setSchema(schema: $schema);

		return $this->download->respond(objectService: $objectService, request: $this->archiveRequest(id: $id));
	}//end downloadFiles()

	/**
	 * The request: the object and who asks under which file name.
	 *
	 * @param string $id The identifier of the object.
	 *
	 * @return ArchiveRequest
	 */
	private function archiveRequest(string $id): ArchiveRequest {
		$caller = new ArchiveCaller(zipName: $this->request->getParam(key: 'filename'), signedIn: $this->userSession->getUser() !== null);

		return new ArchiveRequest(id: $id, caller: $caller);
	}//end archiveRequest()
}//end class
