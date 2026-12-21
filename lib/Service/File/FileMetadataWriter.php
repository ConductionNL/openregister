<?php

/**
 * FileMetadataWriter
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
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use Exception;
use Psr\Log\LoggerInterface;

/**
 * Writes a file's OR-side metadata (description, category, labels) through the file mapper.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class FileMetadataWriter {

	/**
	 * Constructor.
	 *
	 * @param \OCA\OpenRegister\Files\Db\FileMapperInterface|null $fileMapper The OR-side file mapper, when wired.
	 * @param LoggerInterface                                       $logger     Logs which fields a write touched.
	 */
	public function __construct(
		private readonly ?\OCA\OpenRegister\Files\Db\FileMapperInterface $fileMapper,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Write the OR-side metadata fields a change names and log which it touched.
	 *
	 * @param FileMetadataChange $change The file id and the description, category and labels to write.
	 *
	 * @return \OCA\OpenRegister\Files\Db\File The persisted entity reflecting the updated state.
	 *
	 * @throws Exception When the FileMapper is not wired (legacy fixtures).
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function write(FileMetadataChange $change): \OCA\OpenRegister\Files\Db\File {
		$entity = $this->writeMetadata(fileId: $change->fileId, values: $change->values());
		$this->logMetadataUpdate(fileId: $change->fileId, values: $change->values());
		return $entity;
	}//end write()

	/**
	 * Write the given OR-side metadata fields, in the order description, category, labels.
	 *
	 * @param int                  $fileId The Nextcloud filecache fileid.
	 * @param array<string, mixed> $values The description, category and labels; null skips a field.
	 *
	 * @return \OCA\OpenRegister\Files\Db\File The entity after the last write.
	 *
	 * @throws Exception When the FileMapper is not wired (legacy fixtures).
	 */
	private function writeMetadata(int $fileId, array $values): \OCA\OpenRegister\Files\Db\File {
		$mapper = $this->metadataMapper();
		$entity = $mapper->findOrCreateByFileId(fileId: $fileId);
		if ($values['description'] !== null) {
			$entity = $mapper->setDescriptionForFile(fileId: $fileId, description: $values['description']);
		}

		if ($values['category'] !== null) {
			$entity = $mapper->setCategoryForFile(fileId: $fileId, category: $values['category']);
		}

		if ($values['labels'] !== null) {
			$entity = $mapper->setLabelsForFile(fileId: $fileId, labels: $values['labels']);
		}

		return $entity;
	}//end writeMetadata()

	/**
	 * The OR-side metadata mapper.
	 *
	 * @return \OCA\OpenRegister\Files\Db\FileMapperInterface The mapper.
	 *
	 * @throws Exception When the FileMapper is not wired (legacy fixtures).
	 */
	private function metadataMapper(): \OCA\OpenRegister\Files\Db\FileMapperInterface {
		if ($this->fileMapper === null) {
			throw new Exception('FileMapper is not wired; cannot update OR-side metadata');
		}

		return $this->fileMapper;
	}//end metadataMapper()

	/**
	 * Log which OR-side metadata fields a write touched.
	 *
	 * @param int                  $fileId The Nextcloud filecache fileid.
	 * @param array<string, mixed> $values The description, category and labels; null was skipped.
	 *
	 * @return void
	 */
	private function logMetadataUpdate(int $fileId, array $values): void {
		$this->logger->debug(
			message: "[UpdateFileHandler] OR-side metadata updated for file $fileId",
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'fileId' => $fileId,
				'descriptionTouched' => ($values['description'] !== null),
				'categoryTouched' => ($values['category'] !== null),
				'labelsTouched' => ($values['labels'] !== null),
			]
		);
	}//end logMetadataUpdate()
}//end class
