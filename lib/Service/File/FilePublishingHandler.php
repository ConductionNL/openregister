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
use DateTimeInterface;
use DateTimeZone;
use Exception;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Files\Db\FileMapperInterface;
use OCA\OpenRegister\Files\Db\PublicationWindow;
use OCA\OpenRegister\Files\Db\PublicShareRequest;
use OCA\OpenRegister\Kernel\Contracts\Core\FileReadRestrictionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PublicationRefusalInterface;
use OCA\OpenRegister\Service\FileHandlerSupportInterface;
use OCA\OpenRegister\Service\Anonymisation\OriginalCustodyService;
use OCA\OpenRegister\Service\Anonymisation\AnonymisedCopyName;
use OCA\OpenRegister\Service\Anonymisation\RedactionVerdictStore;
use OCP\Files\File;
use OCP\IServerContainer;
use Psr\Log\LoggerInterface;
use Throwable;
use ZipArchive;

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
 */
class FilePublishingHandler {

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
	 * @param IServerContainer $container Container, for the lazily resolved party indicator guard.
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
	 * The publication refusal (the party indicators), resolved at the act rather than injected.
	 *
	 * Deliberately NOT wrapped in a try/catch that degrades to "no guard". A
	 * control that cannot run must stop the act, not wave it through: an
	 * indicator whose effect is refuse publication exists precisely for the
	 * case where publishing is the harm.
	 *
	 * @return PublicationRefusalInterface The refusal.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-an-indicator-on-a-party-declares-its-effect-and-is-honoured-req-prm-003
	 */
	private function partyIndicatorGuard(): PublicationRefusalInterface {
		return $this->container->get(PublicationRefusalInterface::class);
	}//end partyIndicatorGuard()

	/**
	 * Set the FileService instance for cross-handler coordination.
	 *
	 * @param FileHandlerSupportInterface $fileService The file service instance.
	 *
	 * @return void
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
		$now = new DateTime();
		$depublished = $this->futureDepublicationInUtc(depublished: $depublished, now: $now);
		$object      = $this->objectOf(object: $object);

		$fileNode = $this->publishableFileNode(object: $object, file: $file);

		$this->publishSealedWithWindow(
			object: $object,
			fileNode: $fileNode,
			window: new PublicationWindow(published: $now, depublished: $depublished)
		);
		$this->debug(message: '[FilePublishingHandler] publishFile: Successfully published file: ' . $fileNode->getName());
		$this->scheduleOriginalCustody(fileNode: $fileNode, object: $object);
		return $fileNode;
	}//end publishFile()

	/**
	 * Find the file to publish and refuse it when a party indicator, a restriction or the redaction verdict forbids publication.
	 *
	 * @param ObjectEntity $object The object the file belongs to.
	 * @param string|int   $file   The file ID or path.
	 *
	 * @return File The file node that may be published.
	 *
	 * @throws Exception When the file is not found or may not be published.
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
		$this->partyIndicatorGuard()->assertPublicationAllowed(
			objectUuid: (string)($object->getUuid() ?? '')
		);

		$this->debug(message: "[FilePublishingHandler] publishFile: Original file parameter received: '$file'");
		$fileNode = $this->fileFinder(operation: 'publishFile')->find(object: $object, file: $file);
		$this->debug(message: '[FilePublishingHandler] publishFile: Creating share link for file: ' . $fileNode->getPath());

		$this->assertNotRestricted(fileNode: $fileNode);
		$this->assertRedactionVerdictPermits(fileNode: $fileNode);

		return $fileNode;
	}//end publishableFileNode()

	/**
	 * Refuse a depublication date that does not lie in the future, and return it in UTC.
	 *
	 * The column stores no offset: the instant is written in UTC, so +01:00
	 * midnight is not read back as UTC midnight.
	 *
	 * @param DateTime|null $depublished When the publication ends, or null for no end.
	 * @param DateTime      $now         The moment of publication.
	 *
	 * @return DateTime|null The depublication date in UTC, or null for no end.
	 *
	 * @throws Exception When the depublication date is not in the future.
	 */
	private function futureDepublicationInUtc(?DateTime $depublished, DateTime $now): ?DateTime {
		if ($depublished === null) {
			return null;
		}

		if ($depublished <= $now) {
			throw new Exception('A depublication date must lie in the future');
		}

		return (clone $depublished)->setTimezone(new DateTimeZone('UTC'));
	}//end futureDepublicationInUtc()

	/**
	 * Record the digest and the audit row, then write the window and create the share.
	 *
	 * NO SEAL, NO PUBLICATION. The share is created inside the unit of work
	 * that records the file's digest and writes the `file.published` audit
	 * row, as its last step: when the digest or the audit row cannot be
	 * written the share is never created, and when the share cannot be
	 * created the digest and the audit row are rolled back with it.
	 *
	 * @param ObjectEntity      $object   The object the file belongs to.
	 * @param File              $fileNode The file to publish.
	 * @param PublicationWindow $window   The publication window to record.
	 *
	 * @return void
	 *
	 * @throws Exception When sealing or sharing fails.
	 */
	private function publishSealedWithWindow(ObjectEntity $object, File $fileNode, PublicationWindow $window): void {
		$this->publishedDigests->publishSealed(
			object: $object,
			file: $fileNode,
			makePublic: function () use ($fileNode, $window): void {
				// The window is written first: the share reads its expiration from it (REQ-FPW-102).
				$this->fileMapper->setPublicationWindowForFile(fileId: (int)$fileNode->getId(), window: $window);
				$this->createPublicShare(fileNode: $fileNode);
			}
		);
	}//end publishSealedWithWindow()

	/**
	 * Schedule the deletion of a published redacted copy's original, when
	 * `anonymisation.originalRetention` holds a duration (REQ-RRS-005).
	 *
	 * Runs after the share exists. A failure is logged and the publication
	 * stands: an unscheduled original is kept, which deletes nothing.
	 *
	 * @param File         $fileNode The published file.
	 * @param ObjectEntity $object   The object it belongs to.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-the-unredacted-originals-custody-is-stated-and-its-deletion-scheduled-req-rrs-005
	 */
	private function scheduleOriginalCustody(File $fileNode, ObjectEntity $object): void {
		if (AnonymisedCopyName::isCopy(name: (string)$fileNode->getName()) === false) {
			return;
		}

		try {
			/*
			 * @var OriginalCustodyService $custody
			 */
			$custody = $this->container->get(OriginalCustodyService::class);
			$custody->scheduleOnPublication(copy: $fileNode, objectUuid: (string)($object->getUuid() ?? ''));
		} catch (Throwable $error) {
			$this->logger->error(
				message: '[FilePublishingHandler] Scheduling the original of a published redacted copy failed; the original is kept',
				context: ['fileId' => (int)$fileNode->getId(), 'error' => $error->getMessage()]
			);
		}
	}//end scheduleOriginalCustody()

	/**
	 * Refuse to publish a restricted file: a public link is served without
	 * asking the restriction.
	 *
	 * @param File $fileNode The file.
	 *
	 * @return void
	 *
	 * @throws Exception When the file is restricted.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function assertNotRestricted(File $fileNode): void {
		if ($this->container->get(FileReadRestrictionInterface::class)->isRestricted(fileId: (int)$fileNode->getId()) === true) {
			throw new Exception('A restricted file cannot be published');
		}
	}//end assertNotRestricted()

	/**
	 * Refuse to publish an anonymised copy whose irreversibility verdict is not clean.
	 *
	 * Resolved only for an `_anonymized` copy, so publishing any other file
	 * does not touch the verdict store.
	 *
	 * @param File $fileNode The file.
	 *
	 * @return void
	 *
	 * @throws \OCA\OpenRegister\Exception\RedactionNotPublishableException When the copy is leaking or unverifiable.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-release-safeguards/tasks.md#task-1.4
	 */
	private function assertRedactionVerdictPermits(File $fileNode): void {
		if (str_contains((string)$fileNode->getName(), '_anonymized') === false) {
			return;
		}

		/*
		 * @var RedactionVerdictStore $verdicts
		 */
		$verdicts = $this->container->get(RedactionVerdictStore::class);
		$verdicts->assertMayBePublished(file: $fileNode);
	}//end assertRedactionVerdictPermits()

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
	 * Log an error line of this handler.
	 *
	 * @param string $message The message.
	 *
	 * @return void
	 */
	private function error(string $message): void {
		$this->logger->error(message: $message, context: ['file' => __FILE__, 'line' => __LINE__]);
	}//end error()

	/**
	 * Create the read-only public share of a file directly in the database.
	 *
	 * @param File $fileNode The file.
	 *
	 * @return void
	 *
	 * @throws Exception When the share cannot be created.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function createPublicShare(File $fileNode): void {
		try {
			$shareInfo = $this->fileMapper->publishFile(request: $this->publicShareRequest(fileNode: $fileNode));
			$message = '[FilePublishingHandler] publishFile: Successfully created public share via FileMapper';
			$this->debug(message: $message . " - ID: {$shareInfo['id']}, Token: {$shareInfo['token']}, URL: {$shareInfo['accessUrl']}");
		} catch (Exception $e) {
			$this->error(message: '[FilePublishingHandler] publishFile: Failed to create share via FileMapper: ' . $e->getMessage());
			throw new Exception('Failed to create share link: ' . $e->getMessage());
		}
	}//end createPublicShare()

	/**
	 * The request for a file's public share, owned by the OpenRegister user.
	 *
	 * @param File $fileNode The file.
	 *
	 * @return PublicShareRequest The share request.
	 */
	private function publicShareRequest(File $fileNode): PublicShareRequest {
		$openRegisterUser = $this->fileService->getUser();
		return new PublicShareRequest(
			fileId: $fileNode->getId(),
			sharedBy: $openRegisterUser->getUID(),
			shareOwner: $openRegisterUser->getUID(),
			depublished: $this->depublicationDate(fileId: (int)$fileNode->getId()),
		);
	}//end publicShareRequest()

	/**
	 * The end of the file's recorded publication window, which the public share
	 * takes as its expiration (REQ-FPW-102); null when the file has no window
	 * end, so the share stays open.
	 *
	 * @param int $fileId The Nextcloud file id.
	 *
	 * @return DateTime|null The depublication date.
	 *
	 * @spec openspec/specs/file-publication-window/spec.md#requirement-a-depublication-date-expires-the-public-share-req-fpw-102
	 */
	private function depublicationDate(int $fileId): ?DateTime {
		$depublished = $this->fileMapper->findByFileId(fileId: $fileId)?->getDepublished();
		if ($depublished instanceof DateTimeInterface === false) {
			return null;
		}

		return DateTime::createFromInterface($depublished);
	}//end depublicationDate()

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
		$file = $this->fileFinder(operation: 'unpublishFile')->find(object: $object, file: $filePath);

		$this->debug(message: '[FilePublishingHandler] unpublishFile: Removing share links for file: ' . $file->getPath());
		$this->removePublicShares(file: $file);
		$this->publishedDigests->closePublication(fileId: (int)$file->getId());
		$this->closeWindow(fileId: (int)$file->getId());
		$this->debug(message: '[FilePublishingHandler] unpublishFile: Successfully unpublished file: ' . $file->getName());
		return $file;
	}//end unpublishFile()

	/**
	 * End a recorded publication window now, so the file API stops reporting the
	 * file as published once its share is gone. A file that never recorded a
	 * publication keeps no window.
	 *
	 * @param int $fileId The Nextcloud file id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-publication-window/spec.md#requirement-publishing-records-the-window-req-fpw-104
	 */
	private function closeWindow(int $fileId): void {
		$published = $this->fileMapper->findByFileId(fileId: $fileId)?->getPublished();
		if ($published instanceof DateTimeInterface === false) {
			return;
		}

		$this->fileMapper->setPublicationWindowForFile(
			fileId: $fileId,
			window: new PublicationWindow(published: DateTime::createFromInterface($published), depublished: new DateTime())
		);
	}//end closeWindow()

	/**
	 * Remove every public share of a file directly from the database.
	 *
	 * @param File $file The file.
	 *
	 * @return void
	 *
	 * @throws Exception When the shares cannot be removed.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function removePublicShares(File $file): void {
		try {
			$deletionInfo = $this->fileMapper->depublishFile($file->getId());
			$message = '[FilePublishingHandler] unpublishFile: Successfully removed public shares via FileMapper - ';
			$this->debug(message: $message . "Deleted shares: {$deletionInfo['deleted_shares']}, File ID: {$deletionInfo['file_id']}");

			if ($deletionInfo['deleted_shares'] === 0) {
				$noSharesMsg = '[FilePublishingHandler] unpublishFile: No public shares were found to delete for file: ';
				$this->debug(message: $noSharesMsg . $file->getName());
			}
		} catch (Exception $e) {
			$this->error(message: '[FilePublishingHandler] unpublishFile: Failed to remove shares via FileMapper: ' . $e->getMessage());
			throw new Exception('Failed to remove share links: ' . $e->getMessage());
		}
	}//end removePublicShares()

	/**
	 * A finder of files in an object's folder, its log lines naming one operation of this handler.
	 *
	 * Built per call: the file service arrives through a setter, after construction.
	 *
	 * @param string $operation The operation, named in every log line.
	 *
	 * @return ObjectFileFinder The finder.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function fileFinder(string $operation): ObjectFileFinder {
		$finder = new ObjectFileFinder(logger: $this->logger, fileService: $this->fileService);
		$finder->prefix = "[FilePublishingHandler] {$operation}:";
		return $finder;
	}//end fileFinder()

	/**
	 * Create a ZIP archive of the object's published (shared) files.
	 *
	 * This method collects the object's published files and creates a ZIP
	 * archive containing them. The archive is stored in the system temporary directory.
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
		return $this->buildObjectFilesZip(object: $object, zipName: $zipName, publishedOnly: true);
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
		return $this->buildObjectFilesZip(object: $object, zipName: $zipName, publishedOnly: false);
	}//end createObjectAllFilesZip()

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
	private function buildObjectFilesZip(ObjectEntity|string $object, ?string $zipName, bool $publishedOnly): array {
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
	}//end buildObjectFilesZip()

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
	private function getZipErrorMessage(int $errorCode): string {
		return (self::ZIP_ERRORS[$errorCode] ?? "Unknown error code: $errorCode");
	}//end getZipErrorMessage()
}//end class
