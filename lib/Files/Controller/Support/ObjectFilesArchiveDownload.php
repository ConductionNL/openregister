<?php

/**
 * ObjectFilesArchiveDownload
 *
 * The work behind the bulk download of an object's files: the purpose check,
 * the archive this caller may see, and the audit entry.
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
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Controller\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFilesArchiveInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ReadPurposeCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\ReadPurposeRefusalReaderInterface;
use OCA\OpenRegister\Service\LinkSessionRuntime;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use RuntimeException;

/**
 * Builds the ZIP of an object's files for ObjectFilesArchiveController.
 *
 * Moved out of the controller unchanged: published files only for a caller
 * without a user, every file for a signed-in reader, one best-effort audit
 * entry per download.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
class ObjectFilesArchiveDownload {
	/**
	 * Build the download.
	 *
	 * @param ObjectFilesArchiveInterface $archive Builds the archive and records the download.
	 * @param LinkSessionRuntime          $runtime The session (a caller without a user gets published files only)
	 *                                             and the logger for an audit entry that could not be written.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		private readonly ObjectFilesArchiveInterface $archive,
		private readonly LinkSessionRuntime $runtime,
	) {
	}//end __construct()

	/**
	 * The refusal of a download whose schema asks for a purpose the request does not carry, or null.
	 *
	 * @param ObjectOperationsInterface      $objectService The object service, register and schema set.
	 * @param ReadPurposeCheckInterface|null $purposeGuard  The doelbinding guard the object GET runs; null reads as before.
	 *
	 * @return JSONResponse|null The refusal, or null when the download may proceed.
	 *
	 * @spec openspec/specs/verwerkingsregister-api/spec.md
	 */
	public function purposeRefusal(ObjectOperationsInterface $objectService, ?ReadPurposeCheckInterface $purposeGuard): ?JSONResponse {
		if ($purposeGuard === null) {
			return null;
		}

		try {
			$purposeGuard->enforce(
				register: $objectService->getCurrentRegisterEntity(),
				schema: $objectService->getCurrentSchemaEntity()
			);
		} catch (ReadPurposeRefusalReaderInterface $refusal) {
			return new JSONResponse(data: $refusal->toResponseBody(), statusCode: $refusal->getStatusCode());
		}

		return null;
	}//end purposeRefusal()

	/**
	 * Build the archive of the object's files, audit it, and answer it as a download.
	 *
	 * @param ObjectEntity $object  The object, already found and read-checked.
	 * @param string|null  $zipName The requested file name, or null for the default.
	 *
	 * @return DataDownloadResponse The ZIP file.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function respond(ObjectEntity $object, ?string $zipName): DataDownloadResponse {
		// The same file set as GET .../files (FilesController: sharedFilesOnly for
		// anonymous callers): published files only without a user. A signed-in caller
		// already passed the object read check and may list and download each file one
		// by one, so the ZIP holds them too.
		$zipInfo = $this->buildZip(object: $object, zipName: $zipName);

		$zipContent = self::takeZipContent(path: $zipInfo['path']);
		$this->auditBulkDownload(object: $object, zipInfo: $zipInfo);

		return new DataDownloadResponse($zipContent, $zipInfo['filename'], $zipInfo['mimeType']);
	}//end respond()

	/**
	 * Build the ZIP this caller may download: published files only without a user, every file for a signed-in reader.
	 *
	 * @param ObjectEntity $object  The object whose files are archived.
	 * @param string|null  $zipName The requested file name, or null for the default.
	 *
	 * @return array The temporary file (`path`), its `filename` and `mimeType`.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function buildZip(ObjectEntity $object, ?string $zipName): array {
		if ($this->runtime->userSession->getUser() === null) {
			return $this->archive->createPublishedFilesZip(object: $object, zipName: $zipName);
		}

		return $this->archive->createAllFilesZip(object: $object, zipName: $zipName);
	}//end buildZip()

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
			$this->runtime->logger->warning(
				message: '[ObjectFilesArchiveController] Bulk download audit entry not written',
				context: [
					'zipName' => $zipInfo['filename'],
					'exception' => $auditError->getMessage(),
				]
			);
		}
	}//end auditBulkDownload()
}//end class
