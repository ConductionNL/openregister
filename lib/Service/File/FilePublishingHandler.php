<?php

/**
 * FilePublishingHandler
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

use DateTime;
use Exception;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Files\Db\FileMapperInterface;
use OCA\OpenRegister\Service\FileHandlerSupportInterface;
use OCP\Files\File;
use OCP\IServerContainer;
use Psr\Log\LoggerInterface;

/**
 * Handles file publishing and archiving operations.
 *
 * This handler is responsible for:
 * - Publishing files (creating public shares)
 * - Unpublishing files (removing public shares)
 * - Creating ZIP archives of object files
 *
 * @category Service
 * @package  OCA\OpenRegister
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 * @version  1.0.0
 *
 * @spec openspec/specs/file-actions/spec.md
 */
class FilePublishingHandler {

	/**
	 * Reference to FileService for cross-handler coordination (circular dependency break).
	 *
	 * @var FileHandlerSupportInterface|null
	 */
	private ?FileHandlerSupportInterface $fileService = null;

	/**
	 * Constructor for FilePublishingHandler.
	 *
	 * @param MagicObjectFinderInterface $objectEntityMapper Object entity mapper for fetching objects.
	 * @param FileMapperInterface $fileMapper File mapper for share operations.
	 * @param LoggerInterface $logger Logger for logging operations.
	 * @param IServerContainer $container Container, for the checks resolved at the act and the ZIP builder.
	 * @param PublishedDigestService $publishedDigests Records and seals the digest of a file made public.
	 */
	public function __construct(
		private readonly MagicObjectFinderInterface $objectEntityMapper,
		private readonly FileMapperInterface $fileMapper,
		private readonly LoggerInterface $logger,
		private readonly IServerContainer $container,
		private readonly PublishedDigestService $publishedDigests,
	) {
	}//end __construct()

	/**
	 * Set the FileService instance for cross-handler coordination.
	 *
	 * @param FileHandlerSupportInterface $fileService The file service instance.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function setFileService(FileHandlerSupportInterface $fileService): void {
		$this->fileService = $fileService;
	}//end setFileService()

	/**
	 * Publish a file by creating a public share link.
	 *
	 * This method makes a file publicly accessible by creating a public share link.
	 * It handles both file IDs and file paths, creating appropriate shares and tags.
	 *
	 * @param ObjectEntity|string $object The object entity or ID.
	 * @param string|int $file The file ID or path.
	 * @param DateTime|null $depublished When the publication ends (the public share expires then), or null for no end.
	 *
	 * @return File The published file node.
	 *
	 * @throws Exception If publishing fails, or the depublication date is not in the future.
	 *
	 * @phpstan-return File
	 * @psalm-return   File
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-files-digest-is-recorded-and-sealed-when-it-becomes-public-req-pfd-001
	 * @spec openspec/specs/file-publication-window/spec.md#requirement-publishing-records-the-window-req-fpw-104
	 */
	public function publishFile(ObjectEntity|string $object, string|int $file, ?DateTime $depublished=null): File {
		$parts    = $this->parts();
		$shares   = $parts->shares();
		$window   = $shares->window(depublished: $depublished);
		$object   = $this->objectOf(object: $object);
		$fileNode = $parts->guard()->publishableFileNode(object: $object, file: $file);

		$open     = static fn () => $shares->open(fileNode: $fileNode, window: $window);
		$this->publishSealed(object: $object, publication: ['file' => $fileNode, 'open' => $open]);
		$this->debug(message: '[FilePublishingHandler] publishFile: Successfully published file: ' . $fileNode->getName());
		$parts->custody()->scheduleOnPublication(fileNode: $fileNode, object: $object);
		return $fileNode;
	}//end publishFile()

	/**
	 * Record the file's digest and audit row, then open the share as the last step of that unit of work.
	 *
	 * @param ObjectEntity         $object      The object the file belongs to.
	 * @param array<string, mixed> $publication The file to publish (`file`) and what creates its public share (`open`).
	 *
	 * @psalm-param array{file: File, open: callable} $publication
	 *
	 * @return void
	 */
	private function publishSealed(ObjectEntity $object, array $publication): void {
		$open = $publication['open'];
		// NO SEAL, NO PUBLICATION. The window and the share are written inside the
		// unit of work that records the file's digest and the `file.published`
		// audit row, as its last step: when the digest or the audit row cannot be
		// written the share is never created, and when the share cannot be
		// created the digest and the audit row are rolled back with it.
		$this->publishedDigests->publishSealed(
			object: $object,
			file: $publication['file'],
			makePublic: static function () use ($open): void {
				$open();
			}
		);
	}//end publishSealed()

	/**
	 * The object, looked up when given by id.
	 *
	 * @param ObjectEntity|string $object The object entity or ID.
	 *
	 * @return ObjectEntity The object.
	 */
	private function objectOf(ObjectEntity|string $object): ObjectEntity {
		if (is_string($object) === true) {
			return $this->objectEntityMapper->find($object);
		}

		return $object;
	}//end objectOf()

	/**
	 * Log a debug line of this handler.
	 *
	 * @param string $message The message.
	 *
	 * @return void
	 */
	private function debug(string $message): void {
		$this->logger->debug(message: $message, context: ['file' => __FILE__, 'line' => __LINE__]);
	}//end debug()

	/**
	 * Unpublish a file by removing public share links.
	 *
	 * This method removes public accessibility from a file by deleting its public
	 * share links and associated tags.
	 *
	 * @param ObjectEntity|string $object The object entity or ID.
	 * @param string|int $filePath The file ID or path.
	 *
	 * @return File The unpublished file node.
	 *
	 * @throws Exception If unpublishing fails.
	 *
	 * @phpstan-return File
	 * @psalm-return   File
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-files-digest-is-recorded-and-sealed-when-it-becomes-public-req-pfd-001
	 */
	public function unpublishFile(ObjectEntity|string $object, string|int $filePath): File {
		$object = $this->objectOf(object: $object);

		$this->debug(message: "[FilePublishingHandler] unpublishFile: Original file path received: '$filePath'");
		$parts = $this->parts();
		$file  = $parts->guard()->find(object: $object, file: $filePath, operation: 'unpublishFile');

		$this->debug(message: '[FilePublishingHandler] unpublishFile: Removing share links for file: ' . $file->getPath());
		$shares = $parts->shares();
		$shares->removePublicShares(file: $file);
		$this->publishedDigests->closePublication(fileId: (int)$file->getId());
		$shares->closeWindow(fileId: (int)$file->getId());
		$this->debug(message: '[FilePublishingHandler] unpublishFile: Successfully unpublished file: ' . $file->getName());
		return $file;
	}//end unpublishFile()
	/**
	 * Create a ZIP archive of the object's published (shared) files.
	 *
	 * The archive is stored in the system temporary directory.
	 *
	 * @param ObjectEntity|string $object  The object entity or ID.
	 * @param string|null         $zipName Optional custom name for the ZIP file.
	 *
	 * @return (int|string)[]
	 *
	 * @throws Exception If ZIP creation fails.
	 *
	 * @phpstan-return array{path: string, filename: string, size: int, mimeType: string}
	 *
	 * @psalm-return array{path: string, filename: string, size: int, mimeType: 'application/zip'}
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function createObjectFilesZip(ObjectEntity|string $object, ?string $zipName = null): array {
		return $this->parts()->zip()->build(object: $object, zipName: $zipName, publishedOnly: true);
	}//end createObjectFilesZip()

	/**
	 * Create a ZIP archive of every file of the object the caller is admitted to, published or not,
	 * for a signed-in reader of the object, as in the file listing.
	 *
	 * @param ObjectEntity|string $object  The object entity or ID.
	 * @param string|null         $zipName Optional custom name for the ZIP file.
	 *
	 * @return (int|string)[]
	 *
	 * @throws Exception If ZIP creation fails.
	 *
	 * @phpstan-return array{path: string, filename: string, size: int, mimeType: string}
	 *
	 * @psalm-return array{path: string, filename: string, size: int, mimeType: 'application/zip'}
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function createObjectAllFilesZip(ObjectEntity|string $object, ?string $zipName = null): array {
		return $this->parts()->zip()->build(object: $object, zipName: $zipName, publishedOnly: false);
	}//end createObjectAllFilesZip()

	/**
	 * The collaborators this handler hands its work to.
	 *
	 * @return FilePublishingParts The parts.
	 */
	private function parts(): FilePublishingParts {
		return new FilePublishingParts(
			objectEntityMapper: $this->objectEntityMapper,
			fileMapper: $this->fileMapper,
			logger: $this->logger,
			container: $this->container,
			fileService: $this->fileService
		);
	}//end parts()
}//end class
