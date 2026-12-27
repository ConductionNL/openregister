<?php

/**
 * FileOrMetadata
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

use OCA\OpenRegister\Files\Db\File as OrFile;
use OCA\OpenRegister\Files\Db\FileMapperInterface;
use OCP\Files\Node;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Adds the fields of a file's OR-side metadata row (description, category,
 * publication, labels, and for signed-in callers the download count and the
 * OR lock) to its formatted metadata. A failed lookup is logged and leaves
 * the metadata as it was. FileFormattingHandler uses it.
 *
 * @category Service
 * @package  OCA\OpenRegister
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class FileOrMetadata {

	/**
	 * Constructor.
	 *
	 * @param FileMapperInterface $fileMapper  The OR-side metadata mapper.
	 * @param IUserSession        $userSession Gates the fields for signed-in callers.
	 * @param LoggerInterface     $logger      Logs a failed lookup.
	 */
	public function __construct(
		private readonly FileMapperInterface $fileMapper,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Add the OR-side row's metadata, when a row exists for the file. A failed
	 * lookup is logged and leaves the metadata as it was.
	 *
	 * @param Node                 $file     The file node.
	 * @param array<string, mixed> $metadata The metadata so far.
	 *
	 * @return array<string, mixed> The metadata, enriched from the row.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function enrich(Node $file, array $metadata): array {
		try {
			$orFile = $this->fileMapper->findByFileId(fileId: (int)$file->getId());
			if ($orFile !== null) {
				$metadata = $this->applyOrFile(orFile: $orFile, metadata: $metadata);
			}
		} catch (\Throwable $e) {
			$this->logOrLookupFailure(fileId: (int)$file->getId(), error: $e);
		}

		return $metadata;
	}//end enrich()

	/**
	 * Log a failed OR-side metadata lookup.
	 *
	 * @param int        $fileId The file id.
	 * @param \Throwable $error  The failure.
	 *
	 * @return void
	 */
	private function logOrLookupFailure(int $fileId, \Throwable $error): void {
		$this->logger->warning(
			message: '[FileFormattingHandler] OR-side metadata lookup failed; continuing without enrichment',
			context: ['file' => __FILE__, 'line' => __LINE__, 'fileId' => $fileId, 'error' => $error->getMessage()]
		);
	}//end logOrLookupFailure()

	/**
	 * Copy an OR-side row onto the metadata.
	 *
	 * Description, category, OR-managed labels and the publication window are
	 * public-safe. The download count and the OR-side lock, which operators can
	 * persist beside the NC lock state, are for authenticated callers only.
	 *
	 * @param OrFile               $orFile   The OR-side row.
	 * @param array<string, mixed> $metadata The metadata so far.
	 *
	 * @return array<string, mixed> The metadata with the row's fields.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function applyOrFile(OrFile $orFile, array $metadata): array {
		$metadata = $this->withPublicOrFields(orFile: $orFile, metadata: $metadata);
		if ($this->userSession->getUser() === null) {
			return $metadata;
		}

		return $this->withAuthenticatedOrFields(orFile: $orFile, metadata: $metadata);
	}//end applyOrFile()

	/**
	 * The row's public-safe fields: description, category, publication window,
	 * and the OR-managed labels joined to the tag-backed labels, de-duplicated.
	 *
	 * @param OrFile               $orFile   The OR-side row.
	 * @param array<string, mixed> $metadata The metadata so far.
	 *
	 * @return array<string, mixed> The metadata with the public fields.
	 */
	private function withPublicOrFields(OrFile $orFile, array $metadata): array {
		$metadata['description'] = $orFile->getDescription();
		$metadata['category'] = $orFile->getCategory();
		$metadata['published'] = $orFile->getPublished()?->format('c');
		$metadata['depublished'] = $orFile->getDepublished()?->format('c');
		$metadata['isPublished'] = $orFile->isPublishedAt();

		$orLabels = ($orFile->getLabels() ?? []);
		if (empty($orLabels) === false) {
			$metadata['labels'] = array_values(array_unique(array_merge($metadata['labels'], $orLabels)));
		}

		return $metadata;
	}//end withPublicOrFields()

	/**
	 * The row's fields for authenticated callers: the download count and the
	 * OR-side lock.
	 *
	 * @param OrFile               $orFile   The OR-side row.
	 * @param array<string, mixed> $metadata The metadata so far.
	 *
	 * @return array<string, mixed> The metadata with those fields.
	 */
	private function withAuthenticatedOrFields(OrFile $orFile, array $metadata): array {
		$metadata['downloadCount'] = $orFile->getDownloadCount();
		if ($orFile->getLockedBy() !== null) {
			$metadata['orLock'] = [
				'lockedBy' => $orFile->getLockedBy(),
				'lockedAt' => $orFile->getLockedAt()?->format('c'),
				'lockExpires' => $orFile->getLockExpires()?->format('c'),
			];
		}

		return $metadata;
	}//end withAuthenticatedOrFields()
}//end class
