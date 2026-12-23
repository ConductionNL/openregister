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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFilesArchiveInterface;
use OCA\OpenRegister\Kernel\Contracts\ReadPurposeCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\ReadPurposeRefusalReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\WriteCause;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use RuntimeException;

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
	 * @param ObjectFilesArchiveInterface    $archive      Builds the archive and records the download.
	 * @param LoggerInterface                $logger       Logs an audit entry that could not be written.
	 * @param IUserSession                   $userSession  The session: a caller without a user gets published files only.
	 * @param ReadPurposeCheckInterface|null $purposeGuard The doelbinding guard the object GET runs; null reads as before.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		IRequest $request,
		private readonly ObjectFilesArchiveInterface $archive,
		private readonly LoggerInterface $logger,
		private readonly IUserSession $userSession,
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
		// Get the object to ensure it exists and we have access.
		$object = (new WriteCause())->asLookup(fn () => $objectService->find(id: $id));

		// Create the ZIP archive, with the same file set as GET .../files
		// (FilesController: sharedFilesOnly for anonymous callers): published
		// files only without a user. A signed-in caller already passed the
		// object read check above and may list and download each file one by
		// one, so the ZIP holds them too. The optional custom filename comes
		// from the query parameters.
		$zipInfo = $this->buildZip(object: $object, zipName: $this->request->getParam(key: 'filename'));

		$zipContent = self::takeZipContent(path: $zipInfo['path']);
		$this->auditBulkDownload(object: $object, zipInfo: $zipInfo);

		return new DataDownloadResponse($zipContent, $zipInfo['filename'], $zipInfo['mimeType']);
	}//end archiveDownload()

	/**
	 * Build the ZIP this caller may download: published files only without a user, every file for a signed-in reader.
	 *
	 * @param ObjectEntity $object  The object whose files are archived.
	 * @param string|null  $zipName The requested file name, or null for the default.
	 *
	 * @return array The temporary file (`path`), its `filename` and `mimeType`.
	 */
	private function buildZip(ObjectEntity $object, ?string $zipName): array {
		if ($this->userSession->getUser() === null) {
			return $this->archive->createPublishedFilesZip(object: $object, zipName: $zipName);
		}

		return $this->archive->createAllFilesZip(object: $object, zipName: $zipName);
	}//end buildZip()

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
			return new JSONResponse(data: ['message' => $message, 'error' => 'ambiguous-identifier'], statusCode: Http::STATUS_CONFLICT);
		}

		return new JSONResponse(data: ['error' => 'Internal server error'], statusCode: 500);
	}//end failure()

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

	/**
	 * Read a temporary ZIP file and remove it.
	 *
	 * @param string $path The file path.
	 *
	 * @return string The content.
	 *
	 * @throws RuntimeException When the file cannot be read.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private static function takeZipContent(string $path): string {
		$zipContent = file_get_contents($path);
		if (file_exists($path) === true) {
			// NOSEMGREP: php.lang.security.unlink-use.unlink-use -- The path is the temporary zip this endpoint built itself.
			unlink($path);
		}

		if ($zipContent === false) {
			throw new RuntimeException('Failed to read ZIP file content');
		}

		return $zipContent;
	}//end takeZipContent()

	/**
	 * Audit a bulk download as ONE entry tied to the parent object.
	 *
	 * Best-effort: an audit-trail failure must not break the download.
	 *
	 * @param ObjectEntity $object  The object whose files were downloaded.
	 * @param array        $zipInfo The ZIP file's name and size.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function auditBulkDownload(ObjectEntity $object, array $zipInfo): void {
		try {
			$this->archive->recordDownload(object: $object, zipInfo: $zipInfo);
		} catch (\Throwable $auditError) {
			// The audit trail must never break the download response.
			$this->logger->warning(
				message: '[ObjectFilesArchiveController] Bulk download audit entry not written',
				context: [
					'zipName' => $zipInfo['filename'],
					'exception' => $auditError->getMessage(),
				]
			);
		}
	}//end auditBulkDownload()
}//end class
