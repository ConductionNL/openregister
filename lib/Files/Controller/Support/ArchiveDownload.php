<?php

/**
 * ArchiveDownload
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ReadPurposeCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\ReadPurposeRefusalReaderInterface;
use OCA\OpenRegister\Service\WriteCause;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The bulk download of an object's files: purpose check, archive, audit and error answers.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class ArchiveDownload {
	/**
	 * Take the zipper and the purpose guard.
	 *
	 * @param ArchiveZipper                  $zipper       Builds, reads and audits the ZIP.
	 * @param ReadPurposeCheckInterface|null $purposeGuard The doelbinding guard the object GET runs; null reads as before.
	 */
	public function __construct(
		private readonly ArchiveZipper $zipper,
		private readonly ?ReadPurposeCheckInterface $purposeGuard = null,
	) {
	}//end __construct()

	/**
	 * The archive of an object's files as a download, or the refusal or error answer.
	 *
	 * @param string                    $id            The identifier of the object.
	 * @param ObjectOperationsInterface $objectService The object service, register and schema set.
	 * @param string|null               $zipName       The requested file name, or null for the default.
	 * @param bool                      $signedIn      Whether the caller has a user.
	 *
	 * @return JSONResponse|DataDownloadResponse Download response or error.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function respond(string $id, ObjectOperationsInterface $objectService, ?string $zipName, bool $signedIn): JSONResponse|DataDownloadResponse {
		try {
			// DOELBINDING (#3976), before any file is read: the archive answers the
			// object's content in bulk, so it needs the purpose the object GET needs.
			return $this->purposeRefusal(objectService: $objectService)
				?? $this->archiveDownload(id: $id, objectService: $objectService, zipName: $zipName, signedIn: $signedIn);
		} catch (\Exception $exception) {
			return self::failure(exception: $exception, id: $id);
		}//end try
	}//end respond()


	/**
	 * Build the archive of the object's files, audit it, and answer it as a download.
	 *
	 * @param string                    $id            The identifier of the object.
	 * @param ObjectOperationsInterface $objectService The object service, register and schema set.
	 * @param string|null               $zipName       The requested file name, or null for the default.
	 * @param bool                      $signedIn      Whether the caller has a user.
	 *
	 * @return DataDownloadResponse The ZIP file.
	 *
	 * @throws \Exception When the object cannot be found or the archive cannot be built.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function archiveDownload(string $id, ObjectOperationsInterface $objectService, ?string $zipName, bool $signedIn): DataDownloadResponse {
		// Get the object to ensure it exists and we have access.
		$object = (new WriteCause())->asLookup(fn () => $objectService->find(id: $id));

		// Create the ZIP archive, with the same file set as GET .../files
		// (FilesController: sharedFilesOnly for anonymous callers): published
		// files only without a user. A signed-in caller already passed the
		// object read check above and may list and download each file one by
		// one, so the ZIP holds them too. The optional custom filename comes
		// from the query parameters.
		$zipInfo = $this->zipper->build(object: $object, zipName: $zipName, signedIn: $signedIn);

		$zipContent = $this->zipper->take(path: $zipInfo['path']);
		$this->zipper->audit(object: $object, zipInfo: $zipInfo);

		return new DataDownloadResponse($zipContent, $zipInfo['filename'], $zipInfo['mimeType']);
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
}//end class
