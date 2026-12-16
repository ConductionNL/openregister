<?php

/**
 * FileHandlerPublicationInterface: publishing and unpublishing the file of an object.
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

/**
 * Publish and unpublish one file of an object.
 */
interface FileHandlerPublicationInterface {

	/**
	 * Publish a file by creating a public share link using direct database operations.
	 *
	 * @param ObjectEntity|string $object The object or object ID
	 * @param string|int $file The path to the file or file ID to publish
	 * @param \DateTime|null $depublished When the publication ends (the public share expires then), or null for no end
	 *
	 * @return \OCP\Files\File The published file
	 *
	 * @throws \Exception If file publishing fails
	 * @throws \OCP\Files\NotFoundException If the file is not found
	 * @throws \OCP\Files\NotPermittedException If sharing is not permitted
	 *
	 * @psalm-return   \OCP\Files\File
	 * @phpstan-return \OCP\Files\File
	 *
	 * @spec exclude File publish via public share; deferred to the file-actions FilePublishingHandler
	 *   follow-up pass (see file-actions tasks.md DROP list).
	 */
	public function publishFile(ObjectEntity|string $object, string|int $file, ?\DateTime $depublished=null): \OCP\Files\File;

	/**
	 * Unpublish a file by removing its public share link.
	 *
	 * @param ObjectEntity|string $object The object or object ID
	 * @param string|int $filePath The path to the file to unpublish or file ID
	 *
	 * @return \OCP\Files\File The unpublished file
	 *
	 * @throws \Exception If file unpublishing fails
	 * @throws \OCP\Files\NotFoundException If the file is not found
	 * @throws \OCP\Files\NotPermittedException If sharing operations are not permitted
	 *
	 * @psalm-return   \OCP\Files\File
	 * @phpstan-return \OCP\Files\File
	 *
	 * @spec exclude File unpublish (remove public share); deferred to the file-actions FilePublishingHandler
	 *   follow-up pass (see file-actions tasks.md DROP list).
	 */
	public function unpublishFile(ObjectEntity|string $object, string|int $filePath): \OCP\Files\File;
}//end interface
