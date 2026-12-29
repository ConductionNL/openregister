<?php

/**
 * Writes and removes the public share and the publication window of a file.
 *
 * Split out of FilePublishingHandler.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use DateTime;
use DateTimeInterface;
use DateTimeZone;
use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Files\Db\FileMapperInterface;
use OCA\OpenRegister\Files\Db\PublicationWindow;
use OCA\OpenRegister\Files\Db\PublicShareRequest;
use OCA\OpenRegister\Service\FileHandlerSupportInterface;
use OCP\Files\File;
use Psr\Log\LoggerInterface;

/**
 * Public shares and publication windows, through the file mapper.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
class PublicShareWriter {

	/**
	 * Constructor.
	 *
	 * @param FileMapperInterface $fileMapper Where the shares and windows are written.
	 * @param LoggerInterface     $logger     Logger for the share outcome.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		private readonly FileMapperInterface $fileMapper,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Create the read-only public share of a file directly in the database.
	 *
	 * @param File                         $fileNode    The file.
	 * @param FileHandlerSupportInterface $fileService The file service whose current user shares it.
	 *
	 * @return void
	 *
	 * @throws Exception When the share cannot be created.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function createPublicShare(File $fileNode, FileHandlerSupportInterface $fileService): void {
		try {
			$shareInfo = $this->fileMapper->publishFile(request: $this->publicShareRequest(fileNode: $fileNode, fileService: $fileService));
			$message = '[FilePublishingHandler] publishFile: Successfully created public share via FileMapper';
			$this->record(level: 'debug', message: $message . " - ID: {$shareInfo['id']}, Token: {$shareInfo['token']}, URL: {$shareInfo['accessUrl']}");
		} catch (Exception $e) {
			$this->record(level: 'error', message: '[FilePublishingHandler] publishFile: Failed to create share via FileMapper: ' . $e->getMessage());
			throw new Exception('Failed to create share link: ' . $e->getMessage());
		}
	}//end createPublicShare()

	/**
	 * The request for a file's public share, owned by the OpenRegister user.
	 *
	 * @param File                        $fileNode    The file.
	 * @param FileHandlerSupportInterface $fileService The file service whose current user shares it.
	 *
	 * @return PublicShareRequest The share request.
	 */
	private function publicShareRequest(File $fileNode, FileHandlerSupportInterface $fileService): PublicShareRequest {
		$openRegisterUser = $fileService->getUser();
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
	public function closeWindow(int $fileId): void {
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
	public function removePublicShares(File $file): void {
		try {
			$deletionInfo = $this->fileMapper->depublishFile($file->getId());
			$message = '[FilePublishingHandler] unpublishFile: Successfully removed public shares via FileMapper - ';
			$this->record(level: 'debug', message: $message . "Deleted shares: {$deletionInfo['deleted_shares']}, File ID: {$deletionInfo['file_id']}");

			if ($deletionInfo['deleted_shares'] === 0) {
				$noSharesMsg = '[FilePublishingHandler] unpublishFile: No public shares were found to delete for file: ';
				$this->record(level: 'debug', message: $noSharesMsg . $file->getName());
			}
		} catch (Exception $e) {
			$this->record(level: 'error', message: '[FilePublishingHandler] unpublishFile: Failed to remove shares via FileMapper: ' . $e->getMessage());
			throw new Exception('Failed to remove share links: ' . $e->getMessage());
		}
	}//end removePublicShares()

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
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function futureDepublicationInUtc(?DateTime $depublished, DateTime $now): ?DateTime {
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
	 * @param PublishedDigestService      $digests     Records the digest and the audit row.
	 * @param array                       $request     The `object`, the `fileNode` to publish, the `fileService`
	 *                                                 whose current user shares it, and the `window`
	 *                                                 (`published`, `depublished`).
	 *
	 * @return void
	 *
	 * @throws Exception When sealing or sharing fails.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function publishSealedWithWindow(PublishedDigestService $digests, array $request): void {
		['object' => $object, 'fileNode' => $fileNode, 'fileService' => $fileService, 'window' => $window] = $request;
		$publication = new PublicationWindow(published: $window['published'], depublished: $window['depublished']);
		$digests->publishSealed(
			object: $object,
			file: $fileNode,
			makePublic: function () use ($fileNode, $publication, $fileService): void {
				// The window is written first: the share reads its expiration from it (REQ-FPW-102).
				$this->fileMapper->setPublicationWindowForFile(fileId: (int)$fileNode->getId(), window: $publication);
				$this->createPublicShare(fileNode: $fileNode, fileService: $fileService);
			}
		);
	}//end publishSealedWithWindow()

	/**
	 * Log one line of this writer at the given level.
	 *
	 * @param string $level   Either `debug` or `error`.
	 * @param string $message The message.
	 *
	 * @return void
	 */
	private function record(string $level, string $message): void {
		$context = ['file' => __FILE__, 'line' => __LINE__];
		if ($level === 'error') {
			$this->logger->error(message: $message, context: $context);
			return;
		}

		$this->logger->debug(message: $message, context: $context);
	}//end record()
}//end class
