<?php

/**
 * ArchiveZipper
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
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFilesArchiveInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Builds, reads and audits the ZIP of an object's files.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class ArchiveZipper {
	/**
	 * Take the archive builder and the logger.
	 *
	 * @param ObjectFilesArchiveInterface $archive Builds the archive and records the download.
	 * @param LoggerInterface             $logger  Logs an audit entry that could not be written.
	 */
	public function __construct(
		private readonly ObjectFilesArchiveInterface $archive,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Build the ZIP this caller may download: published files only without a user, every file for a signed-in reader.
	 *
	 * @param ObjectEntity $object  The object whose files are archived.
	 * @param string|null  $zipName  The requested file name, or null for the default.
	 * @param bool         $signedIn Whether the caller has a user.
	 *
	 * @return array The temporary file (`path`), its `filename` and `mimeType`.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function build(ObjectEntity $object, ?string $zipName, bool $signedIn): array {
		if ($signedIn === false) {
			return $this->archive->createPublishedFilesZip(object: $object, zipName: $zipName);
		}

		return $this->archive->createAllFilesZip(object: $object, zipName: $zipName);
	}//end build()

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
	public function take(string $path): string {
		$zipContent = file_get_contents($path);
		if (file_exists($path) === true) {
			// NOSEMGREP: php.lang.security.unlink-use.unlink-use -- The path is the temporary zip this endpoint built itself.
			unlink($path);
		}

		if ($zipContent === false) {
			throw new RuntimeException('Failed to read ZIP file content');
		}

		return $zipContent;
	}//end take()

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
	public function audit(ObjectEntity $object, array $zipInfo): void {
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
	}//end audit()
}//end class
