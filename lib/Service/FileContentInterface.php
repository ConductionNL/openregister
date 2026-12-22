<?php

/**
 * FileContentInterface: saving, streaming and zipping files of FileService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\File\FileUpload;
use OCP\Files\File;
use OCP\Files\Node;

/**
 * Saving an uploaded file to an object, streaming one, zipping an object's files and formatting file lists.
 *
 * A role of {@see FileServiceInterface}, which extends it.
 */
interface FileContentInterface {

	/**
	 * Create a ZIP archive containing the published (shared) files of a specific object.
	 *
	 * This method retrieves the object's published files and creates a ZIP archive
	 * containing them. The ZIP file is created in the system's temporary directory
	 * and can be downloaded by the client.
	 *
	 * @param ObjectEntity|string $object The object entity or object UUID/ID
	 * @param string|null $zipName Optional custom name for the ZIP file
	 *
	 * @throws \Exception If ZIP creation fails or object not found
	 * @throws \OCP\Files\NotFoundException If the object folder is not found
	 * @throws \OCP\Files\NotPermittedException If file access is not permitted
	 *
	 * @return (int|string)[]
	 *
	 * @psalm-return   array{path: string, filename: string, size: int, mimeType: 'application/zip'}
	 * @phpstan-return array{path: string, filename: string, size: int, mimeType: string}
	 *
	 * @spec exclude Object-files ZIP build; deferred to the file-actions FilePublishingHandler follow-up pass (see file-actions tasks.md DROP list).
	 */
	public function createObjectFilesZip(ObjectEntity|string $object, ?string $zipName = null): array;

	/**
	 * Create a ZIP archive of every file of the object the caller is admitted to, published or not,
	 * for a signed-in reader of the object, as in the file listing.
	 *
	 * @param ObjectEntity|string $object  The object entity or object UUID/ID
	 * @param string|null         $zipName Optional custom name for the ZIP file
	 *
	 * @throws \Exception If ZIP creation fails or object not found
	 *
	 * @return (int|string)[]
	 *
	 * @psalm-return   array{path: string, filename: string, size: int, mimeType: 'application/zip'}
	 * @phpstan-return array{path: string, filename: string, size: int, mimeType: string}
	 *
	 * @spec exclude Object-files ZIP build; deferred to the file-actions FilePublishingHandler follow-up pass (see file-actions tasks.md DROP list).
	 */
	public function createObjectAllFilesZip(ObjectEntity|string $object, ?string $zipName = null): array;

	/**
	 * Formats an array of Node files into an array of metadata arrays (DELEGATED to FileFormattingHandler).
	 *
	 * @param Node[] $files Array of Node files to format.
	 * @param array $requestParams Optional request parameters including filters.
	 *
	 * @throws \OCP\Files\InvalidPathException If file paths are invalid.
	 * @throws \OCP\Files\NotFoundException If files are not found.
	 *
	 * @return array Formatted file data with pagination
	 *
	 * @spec exclude File JSON formatting + pagination; deferred to the file-actions FileFormattingHandler
	 *   follow-up pass (see file-actions tasks.md DROP list).
	 */
	public function formatFiles(array $files, ?array $requestParams = []): array;

	/**
	 * Save a file to an object's folder (create new or update existing).
	 *
	 * Delegates to CreateFileHandler for single-responsibility upsert operations.
	 *
	 * @param ObjectEntity $objectEntity The object entity to save the file to.
	 * @param FileUpload   $upload       The file name, content, share toggle (new files only) and tags.
	 *
	 * @return File The saved file.
	 *
	 * @throws \OCP\Files\NotPermittedException If file operations fail due to permissions.
	 * @throws \Exception If file operations fail for other reasons.
	 *
	 * @spec openspec/specs/file-actions/spec.md#file-creation-and-upsert-run-a-fixed-validate-write-own-tag-pipeline
	 *   (creates/writes a file into an object's folder with optional tags and share toggle)
	 */
	public function saveFile(ObjectEntity $objectEntity, FileUpload $upload): File;

	/**
	 * Stream a file for download.
	 *
	 * This method creates a StreamResponse that sends the file content
	 * directly to the client with appropriate headers.
	 *
	 * @param File $file The file to stream
	 *
	 * @return \OCP\AppFramework\Http\StreamResponse Stream response with file content
	 *
	 * @phpstan-param File $file
	 *
	 * @phpstan-return \OCP\AppFramework\Http\StreamResponse
	 *
	 * @psalm-return \OCP\AppFramework\Http\StreamResponse<200, array{}>
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function streamFile(File $file): \OCP\AppFramework\Http\StreamResponse;
}//end interface
