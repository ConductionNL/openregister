<?php

/**
 * ObjectFilesZip
 *
 * Writes an object's files into a ZIP archive in the temporary directory:
 * the archive's name, its entries (folders and unreadable files skipped) and
 * the description of the finished archive.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\FileHandlerSupportInterface;
use OCP\Files\File;
use Psr\Log\LoggerInterface;
use ZipArchive;

/**
 * Writes the ZIP archive of an object's files.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class ObjectFilesZip {
	/**
	 * Human-readable messages for the ZipArchive error codes.
	 *
	 * @var array<int, string>
	 */
	private const ZIP_ERRORS = [
		\ZipArchive::ER_OK => 'No error',
		\ZipArchive::ER_MULTIDISK => 'Multi-disk zip archives not supported',
		\ZipArchive::ER_RENAME => 'Renaming temporary file failed',
		\ZipArchive::ER_CLOSE => 'Closing zip archive failed',
		\ZipArchive::ER_SEEK => 'Seek error',
		\ZipArchive::ER_READ => 'Read error',
		\ZipArchive::ER_WRITE => 'Write error',
		\ZipArchive::ER_CRC => 'CRC error',
		\ZipArchive::ER_ZIPCLOSED => 'Containing zip archive was closed',
		\ZipArchive::ER_NOENT => 'No such file',
		\ZipArchive::ER_EXISTS => 'File already exists',
		\ZipArchive::ER_OPEN => 'Can\'t open file',
		\ZipArchive::ER_TMPOPEN => 'Failure to create temporary file',
		\ZipArchive::ER_ZLIB => 'Zlib error',
		\ZipArchive::ER_MEMORY => 'Memory allocation failure',
		\ZipArchive::ER_CHANGED => 'Entry has been changed',
		\ZipArchive::ER_COMPNOTSUPP => 'Compression method not supported',
		\ZipArchive::ER_EOF => 'Premature EOF',
		\ZipArchive::ER_INVAL => 'Invalid argument',
		\ZipArchive::ER_NOZIP => 'Not a zip archive',
		\ZipArchive::ER_INTERNAL => 'Internal error',
		\ZipArchive::ER_INCONS => 'Zip archive inconsistent',
		\ZipArchive::ER_REMOVE => 'Can\'t remove file',
		\ZipArchive::ER_DELETED => 'Entry has been deleted',
	];

	/**
	 * Wire the ownership check and the logger.
	 *
	 * @param FileHandlerSupportInterface|null $fileService The file service, for the ownership check of each file.
	 * @param LoggerInterface                  $logger      PSR logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ?FileHandlerSupportInterface $fileService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Write the nodes into a new archive.
	 *
	 * @param string            $path  Where to write it.
	 * @param array<int, mixed> $files The nodes.
	 *
	 * @return int How many files were added.
	 *
	 * @throws Exception When the archive cannot be opened or finalised.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function write(string $path, array $files): int {
		$zip = new ZipArchive();
		$result = $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
		if ($result !== true) {
			throw new Exception('Cannot create ZIP file: ' . $this->getZipErrorMessage(errorCode: $result));
		}

		$addedFiles = 0;
		foreach ($files as $file) {
			$addedFiles += $this->addToZip(zip: $zip, file: $file);
		}

		if ($zip->close() === false) {
			throw new Exception('Failed to finalize ZIP archive');
		}

		return $addedFiles;
	}//end write()

	/**
	 * Describe a finished archive.
	 *
	 * @param string $path    Where the archive was written.
	 * @param string $zipName Its file name.
	 *
	 * @return array{path: string, filename: string, size: int, mimeType: 'application/zip'} The description.
	 *
	 * @throws Exception When the archive is missing or its size cannot be read.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function describe(string $path, string $zipName): array {
		if (file_exists($path) === false) {
			throw new Exception('ZIP file was not created successfully');
		}

		$fileSize = filesize($path);
		if ($fileSize === false) {
			throw new Exception('Cannot determine ZIP file size');
		}

		return [
			'path' => $path,
			'filename' => $zipName,
			'size' => $fileSize,
			'mimeType' => 'application/zip',
		];
	}//end describe()

	/**
	 * The archive's file name: the given name with a `.zip` extension, or one
	 * made from the object's uuid (or id) and the current time.
	 *
	 * @param ObjectEntity $object  The object.
	 * @param string|null  $zipName The requested name, if any.
	 *
	 * @return string The file name.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function nameFor(ObjectEntity $object, ?string $zipName): string {
		if ($zipName === null) {
			$objectIdentifier = $object->getUuid() ?? (string)$object->getId();
			return 'object_' . $objectIdentifier . '_files_' . date('Y-m-d_H-i-s') . '.zip';
		}

		// A requested name is a file name in the temporary directory, never a path: keep its last part only.
		$zipName = basename(str_replace('\\', '/', $zipName));

		if (pathinfo($zipName, PATHINFO_EXTENSION) !== 'zip') {
			$zipName .= '.zip';
		}

		return $zipName;
	}//end nameFor()

	/**
	 * Add one node to the archive.
	 *
	 * @param ZipArchive $zip  The archive.
	 * @param mixed      $file The node.
	 *
	 * @return int 1 when the node was added, 0 when it was skipped.
	 */
	private function addToZip(ZipArchive $zip, mixed $file): int {
		$entry = $this->zipEntryOf(file: $file);
		if ($entry === null) {
			return 0;
		}

		if ($zip->addFromString($entry['name'], $entry['content']) === false) {
			$this->error(message: '[FilePublishingHandler] Failed to add file to ZIP: ' . $entry['name']);
			return 0;
		}

		$this->debug(message: '[FilePublishingHandler] Added file to ZIP: ' . $entry['name']);
		return 1;
	}//end addToZip()

	/**
	 * The name and content to archive for one node. A folder, or a file the
	 * caller cannot read, is logged and skipped.
	 *
	 * @param mixed $file The node, a file or a folder.
	 *
	 * @return array{name: string, content: string}|null The entry, or null to skip the node.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function zipEntryOf($file): ?array {
		if ($file instanceof File === false) {
			$skipped = '[FilePublishingHandler] Skipping non-file node: ' . $file->getName();
			$this->logger->warning(message: $skipped, context: ['file' => __FILE__, 'line' => __LINE__]);
			return null;
		}

		try {
			// @TODO: Check ownership to prevent "File not found" errors - hack for NextCloud rights issues.
			$this->fileService->checkOwnership($file);
			return ['name' => $file->getName(), 'content' => $file->getContent()];
		} catch (Exception $e) {
			$this->error(message: '[FilePublishingHandler] Error processing file ' . $file->getName() . ': ' . $e->getMessage());
			return null;
		}
	}//end zipEntryOf()

	/**
	 * Get a human-readable error message for ZipArchive error codes.
	 *
	 * @param int $errorCode The ZipArchive error code.
	 *
	 * @return string
	 *
	 * @psalm-return   string
	 * @phpstan-return string
	 */
	private function getZipErrorMessage(int $errorCode): string {
		return (self::ZIP_ERRORS[$errorCode] ?? "Unknown error code: $errorCode");
	}//end getZipErrorMessage()

	/**
	 * Log a debug line of the archive writer.
	 *
	 * @param string $message The message.
	 *
	 * @return void
	 */
	private function debug(string $message): void {
		$this->logger->debug(message: $message, context: ['file' => __FILE__, 'line' => __LINE__]);
	}//end debug()

	/**
	 * Log an error line of the archive writer.
	 *
	 * @param string $message The message.
	 *
	 * @return void
	 */
	private function error(string $message): void {
		$this->logger->error(message: $message, context: ['file' => __FILE__, 'line' => __LINE__]);
	}//end error()
}//end class
