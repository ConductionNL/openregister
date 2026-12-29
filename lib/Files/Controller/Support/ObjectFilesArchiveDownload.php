<?php

/**
 * OpenRegister object files archive download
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Files\ObjectFilesArchiveInterface;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The ZIP of one object's files, answered as a download and audited once.
 *
 * Moved unchanged from ObjectFilesArchiveController: a caller without a user gets the published
 * files only, a signed-in reader every file; the temporary ZIP is removed after it is read; and
 * one audit entry records the download without ever breaking it.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class ObjectFilesArchiveDownload {
	/**
	 * Build the download.
	 *
	 * @param ObjectFilesArchiveInterface $archive     Builds the archive and records the download.
	 * @param LoggerInterface             $logger      Logs an audit entry that could not be written.
	 * @param IUserSession                $userSession The session: a caller without a user gets published files only.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		private readonly ObjectFilesArchiveInterface $archive,
		private readonly LoggerInterface $logger,
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * Build the archive of the object's files, audit it, and answer it as a download.
	 *
	 * @param ObjectEntity $object  The object, already found and read-checked.
	 * @param string|null  $zipName The requested file name, or null for the default.
	 *
	 * @return DataDownloadResponse The ZIP file.
	 *
	 * @throws RuntimeException When the ZIP file cannot be read.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function respond(ObjectEntity $object, ?string $zipName): DataDownloadResponse {
		$zipInfo    = $this->buildZip(object: $object, zipName: $zipName);
		$zipContent = self::takeZipContent(path: $zipInfo['path']);
		$this->auditBulkDownload(object: $object, zipInfo: $zipInfo);

		return new DataDownloadResponse($zipContent, $zipInfo['filename'], $zipInfo['mimeType']);
	}//end respond()

	/**
	 * Build the ZIP this caller may download: published files only without a user, every file for a signed-in reader.
	 *
	 * The same file set as GET .../files (FilesController: sharedFilesOnly for anonymous callers).
	 * A signed-in caller already passed the object read check and may list and download each file
	 * one by one, so the ZIP holds them too.
	 *
	 * @param ObjectEntity $object  The object whose files are archived.
	 * @param string|null  $zipName The requested file name, or null for the default.
	 *
	 * @return array The temporary file (`path`), its `filename` and `mimeType`.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function buildZip(ObjectEntity $object, ?string $zipName): array {
		if ($this->userSession->getUser() === null) {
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
