<?php

/**
 * ObjectFilesZip
 *
 * Builds the ZIP archive of an object's files.
 *
 * This file is part of the OpenRegister app for Nextcloud.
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
use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\FileReadRestrictionInterface;
use OCA\OpenRegister\Service\FileHandlerSupportInterface;
use OCP\Files\File;
use OCP\IServerContainer;
use Psr\Log\LoggerInterface;
use ZipArchive;

/**
 * Builds the ZIP archive of an object's files in the system temporary directory.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
class ObjectFilesZip {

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
	 * Constructor for ObjectFilesZip.
	 *
	 * @param MagicObjectFinderInterface  $objectEntityMapper Object entity mapper for fetching objects.
	 * @param IServerContainer            $container          Container, for the lazily resolved read restriction.
	 * @param LoggerInterface             $logger             Logger for logging operations.
	 * @param FileHandlerSupportInterface $fileService        The file service listing the object's files.
	 */
	public function __construct(
		private readonly MagicObjectFinderInterface $objectEntityMapper,
		private readonly IServerContainer $container,
		private readonly LoggerInterface $logger,
		private readonly FileHandlerSupportInterface $fileService,
	) {
	}//end __construct()

	/**
	 * Build the object's ZIP in the system temporary directory.
	 *
	 * @param ObjectEntity|string $object        The object entity or ID.
	 * @param string|null         $zipName       Optional custom name for the ZIP file.
	 * @param bool                $publishedOnly Only the object's published (shared) files.
	 *
	 * @return (int|string)[]
	 *
	 * @throws Exception If ZIP creation fails.
	 *
	 * @phpstan-return array{path: string, filename: string, size: int, mimeType: string}
	 *
	 * @psalm-return array{path: string, filename: string, size: int, mimeType: 'application/zip'}
	 */
	public function build(ObjectEntity|string $object, ?string $zipName, bool $publishedOnly): array {
		$object = $this->zipSubject(object: $object);
		$this->debug(message: '[FilePublishingHandler] Creating ZIP archive for object: ' . $object->getId());

		if (class_exists('ZipArchive') === false) {
			throw new Exception('PHP ZipArchive extension is not available');
		}

		$files = $this->zipFiles(object: $object, publishedOnly: $publishedOnly);
		$zipName = $this->zipNameFor(object: $object, zipName: $zipName);
		$tempZipPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $zipName;
		$addedFiles = $this->writeZip(path: $tempZipPath, files: $files);

		$skippedFiles = count($files) - $addedFiles;
		$this->debug(message: "[FilePublishingHandler] ZIP creation completed. Added: $addedFiles files, Skipped: $skippedFiles files");

		return $this->zipResult(path: $tempZipPath, zipName: $zipName);
	}//end build()

	/**
	 * The object's files the caller is admitted to; restricted ones are left out.
	 *
	 * @param ObjectEntity $object        The object.
	 * @param bool         $publishedOnly Only the object's published (shared) files.
	 *
	 * @return array<int, mixed> The nodes.
	 *
	 * @throws Exception When none are left.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function zipFiles(ObjectEntity $object, bool $publishedOnly): array {
		// Unpublished or withdrawn attachments stay out unless the caller may see them.
		$files = $this->container->get(FileReadRestrictionInterface::class)->readableNodes(
			nodes: $this->fileService->getFiles($object, sharedFilesOnly: $publishedOnly)
		);
		if (empty($files) === true) {
			throw new Exception('No files found for this object');
		}

		$this->debug(message: '[FilePublishingHandler] Found ' . count($files) . ' files for object ' . $object->getId());
		return $files;
	}//end zipFiles()

	/**
	 * Write the nodes into a new archive.
	 *
	 * @param string            $path  Where to write it.
	 * @param array<int, mixed> $files The nodes.
	 *
	 * @return int How many files were added.
	 *
	 * @throws Exception When the archive cannot be opened or finalised.
	 */
	private function writeZip(string $path, array $files): int {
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
	}//end writeZip()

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
	private function zipResult(string $path, string $zipName): array {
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
	}//end zipResult()

	/**
	 * The object to zip, looked up when given by id.
	 *
	 * @param ObjectEntity|string $object The object entity or ID.
	 *
	 * @return ObjectEntity The object.
	 *
	 * @throws Exception When no object has that id.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function zipSubject(ObjectEntity|string $object): ObjectEntity {
		if (is_string($object) === false) {
			return $object;
		}

		try {
			return $this->objectEntityMapper->find($object);
		} catch (Exception $e) {
			throw new Exception('Object not found: ' . $e->getMessage());
		}
	}//end zipSubject()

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
	private function zipNameFor(ObjectEntity $object, ?string $zipName): string {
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
	}//end zipNameFor()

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
	public function getZipErrorMessage(int $errorCode): string {
		return (self::ZIP_ERRORS[$errorCode] ?? "Unknown error code: $errorCode");
	}//end getZipErrorMessage()

	/**
	 * Log a debug line of this builder.
	 *
	 * @param string $message The message.
	 *
	 * @return void
	 */
	private function debug(string $message): void {
		$this->logger->debug(message: $message, context: ['file' => __FILE__, 'line' => __LINE__]);
	}//end debug()

	/**
	 * Log an error line of this builder.
	 *
	 * @param string $message The message.
	 *
	 * @return void
	 */
	private function error(string $message): void {
		$this->logger->error(message: $message, context: ['file' => __FILE__, 'line' => __LINE__]);
	}//end error()
}//end class
