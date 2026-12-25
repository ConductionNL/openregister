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
	 * The checks a file passes before it is published.
	 *
	 * @var PublicationGuards
	 */
	private readonly PublicationGuards $guards;

	/**
	 * Writes and removes the public shares and publication windows.
	 *
	 * @var PublicShareWriter
	 */
	private readonly PublicShareWriter $shares;

	/**
	 * Finds the files to publish and zips an object's files.
	 *
	 * @var PublishedFileAccess
	 */
	private readonly PublishedFileAccess $files;

	/**
	 * Constructor for FilePublishingHandler.
	 *
	 * @param MagicObjectFinderInterface $objectEntityMapper Object entity mapper for fetching objects.
	 * @param FileMapperInterface $fileMapper File mapper for share operations.
	 * @param LoggerInterface $logger Logger for logging operations.
	 * @param IServerContainer $container Container, for the lazily resolved party indicator guard.
	 * @param PublishedDigestService $publishedDigests Records and seals the digest of a file made public.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		private readonly MagicObjectFinderInterface $objectEntityMapper,
		private readonly FileMapperInterface $fileMapper,
		private readonly LoggerInterface $logger,
		private readonly IServerContainer $container,
		private readonly PublishedDigestService $publishedDigests,
	) {
		$this->guards = new PublicationGuards(container: $container, logger: $logger);
		$this->shares = new PublicShareWriter(fileMapper: $fileMapper, logger: $logger);
		$this->files  = new PublishedFileAccess(logger: $logger, container: $container);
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
	 * Fails with an Exception: if publishing fails, or the depublication date is not in the future.
	 *
	 * @phpstan-return File
	 * @psalm-return   File
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-files-digest-is-recorded-and-sealed-when-it-becomes-public-req-pfd-001
	 * @spec openspec/specs/file-publication-window/spec.md#requirement-publishing-records-the-window-req-fpw-104
	 */
	public function publishFile(ObjectEntity|string $object, string|int $file, ?DateTime $depublished=null): File {
		$now = new DateTime();
		$depublished = $this->shares->futureDepublicationInUtc(depublished: $depublished, now: $now);
		$object      = $this->objectOf(object: $object);

		$fileNode = $this->publishableFileNode(object: $object, file: $file);

		$window = ['published' => $now, 'depublished' => $depublished];
		$this->sealAndShare(request: ['object' => $object, 'fileNode' => $fileNode, 'window' => $window]);
		$this->debug(message: '[FilePublishingHandler] publishFile: Successfully published file: ' . $fileNode->getName());
		$this->guards->scheduleOriginalCustody(fileNode: $fileNode, object: $object);
		return $fileNode;
	}//end publishFile()

	/**
	 * Record the digest and the audit row, then write the window and create the share.
	 *
	 * @param array<string, mixed> $request The `object`, the `fileNode` to publish and the `window` (`published`, `depublished`).
	 *
	 * @return void
	 */
	private function sealAndShare(array $request): void {
		$request['fileService'] = $this->fileService;
		$this->shares->publishSealedWithWindow(digests: $this->publishedDigests, request: $request);
	}//end sealAndShare()

	/**
	 * Find the file to publish and refuse it when a party indicator, a restriction or the redaction verdict forbids publication.
	 *
	 * @param ObjectEntity $object The object the file belongs to.
	 * @param string|int   $file   The file ID or path.
	 *
	 * @return File The file node that may be published.
	 *
	 * Fails with an Exception: when the file is not found or may not be published.
	 */
	private function publishableFileNode(ObjectEntity $object, string|int $file): File {
		// AN INDICATOR ON A PARTY IS EVALUATED WHERE THE ACT HAPPENS.
		//
		// Making a file on an object publicly readable IS the publication a
		// protected address refuses. Checking it in the component that draws
		// the chip would leave the refusal to whoever remembered to read a
		// banner; checking it here means the share is never created. The
		// guard is resolved lazily because FileService already sits in this
		// handler's graph through a setter for exactly the same reason: a
		// constructor dependency on the party model would close that cycle.
		$this->guards->assertPublicationAllowed(
			objectUuid: (string)($object->getUuid() ?? '')
		);

		$this->debug(message: "[FilePublishingHandler] publishFile: Original file parameter received: '$file'");
		$fileNode = $this->files->find(fileService: $this->fileService, request: ['operation' => 'publishFile', 'object' => $object, 'file' => $file]);
		$this->debug(message: '[FilePublishingHandler] publishFile: Creating share link for file: ' . $fileNode->getPath());

		$this->guards->assertNotRestricted(fileNode: $fileNode);
		$this->guards->assertRedactionVerdictPermits(fileNode: $fileNode);

		return $fileNode;
	}//end publishableFileNode()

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
	 * Fails with an Exception: if unpublishing fails.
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
		$file = $this->files->find(fileService: $this->fileService, request: ['operation' => 'unpublishFile', 'object' => $object, 'file' => $filePath]);

		$this->debug(message: '[FilePublishingHandler] unpublishFile: Removing share links for file: ' . $file->getPath());
		$this->shares->removePublicShares(file: $file);
		$this->publishedDigests->closePublication(fileId: (int)$file->getId());
		$this->shares->closeWindow(fileId: (int)$file->getId());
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
	 * Fails with an Exception: if ZIP creation fails.
	 *
	 * @phpstan-return array{path: string, filename: string, size: int, mimeType: string}
	 *
	 * @psalm-return array{path: string, filename: string, size: int, mimeType: 'application/zip'}
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function createObjectFilesZip(ObjectEntity|string $object, ?string $zipName = null): array {
		$request = ['mapper' => $this->objectEntityMapper, 'object' => $object, 'zipName' => $zipName, 'publishedOnly' => true];
		return $this->files->zip(fileService: $this->fileService, request: $request);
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
	 * Fails with an Exception: if ZIP creation fails.
	 *
	 * @phpstan-return array{path: string, filename: string, size: int, mimeType: string}
	 *
	 * @psalm-return array{path: string, filename: string, size: int, mimeType: 'application/zip'}
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function createObjectAllFilesZip(ObjectEntity|string $object, ?string $zipName = null): array {
		$request = ['mapper' => $this->objectEntityMapper, 'object' => $object, 'zipName' => $zipName, 'publishedOnly' => false];
		return $this->files->zip(fileService: $this->fileService, request: $request);
	}//end createObjectAllFilesZip()
}//end class
