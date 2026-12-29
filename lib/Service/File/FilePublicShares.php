<?php

/**
 * FilePublicShares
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
use OCA\OpenRegister\Files\Db\FileMapperInterface;
use OCA\OpenRegister\Files\Db\PublicationWindow;
use OCA\OpenRegister\Files\Db\PublicShareRequest;
use OCA\OpenRegister\Service\FileHandlerSupportInterface;
use OCP\Files\File;
use Psr\Log\LoggerInterface;

/**
 * The public share of a file and its publication window.
 *
 * Builds the window a publication records, writes it and creates the public
 * share whose expiration it sets, and on unpublishing removes the shares and
 * closes the window. Split out of FilePublishingHandler, which keeps the
 * publish and unpublish flow.
 *
 * @category Service
 * @package  OCA\OpenRegister
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 * @version  1.0.0
 *
 * @spec openspec/specs/file-publication-window/spec.md#requirement-publishing-records-the-window-req-fpw-104
 */
final class FilePublicShares {

	/**
	 * Constructor.
	 *
	 * @param FileMapperInterface              $fileMapper  File mapper for the window and the share rows.
	 * @param LoggerInterface                  $logger      Logger.
	 * @param FileHandlerSupportInterface|null $fileService The file service whose user shares the file.
	 */
	public function __construct(
		private readonly FileMapperInterface $fileMapper,
		private readonly LoggerInterface $logger,
		private readonly ?FileHandlerSupportInterface $fileService,
	) {
	}//end __construct()

	/**
	 * The publication window of a publication starting now.
	 *
	 * @param DateTime|null $depublished When the publication ends, or null for no end.
	 *
	 * @return PublicationWindow The window: published now, depublished at the given moment in UTC.
	 *
	 * @throws Exception When the depublication date is not in the future.
	 *
	 * @spec openspec/specs/file-publication-window/spec.md#requirement-publishing-records-the-window-req-fpw-104
	 */
	public function window(?DateTime $depublished): PublicationWindow {
		$now = new DateTime();
		return new PublicationWindow(published: $now, depublished: $this->futureDepublicationInUtc(depublished: $depublished, now: $now));
	}//end window()

	/**
	 * Write the publication window of a file, then create its public share.
	 *
	 * The window is written first: the share reads its expiration from it (REQ-FPW-102).
	 *
	 * @param File              $fileNode The file to publish.
	 * @param PublicationWindow $window   The publication window to record.
	 *
	 * @return void
	 *
	 * @throws Exception When the share cannot be created.
	 *
	 * @spec openspec/specs/file-publication-window/spec.md#requirement-publishing-records-the-window-req-fpw-104
	 */
	public function open(File $fileNode, PublicationWindow $window): void {
		$this->fileMapper->setPublicationWindowForFile(fileId: (int)$fileNode->getId(), window: $window);
		$this->createPublicShare(fileNode: $fileNode);
	}//end open()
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
	public function createPublicShare(File $fileNode): void {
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
}//end class
