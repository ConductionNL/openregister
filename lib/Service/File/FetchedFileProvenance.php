<?php

/**
 * FetchedFileProvenance
 *
 * Keeps where a file fetched from a URL came from on the created file: its
 * source URL, fetch time and checksum, in the file's metadata (REQ-FCU-002).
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

use OCP\FilesMetadata\IFilesMetadataManager;
use Psr\Log\LoggerInterface;

/**
 * The provenance half of creating a file from a URL: record where its bytes came from.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
class FetchedFileProvenance {
	/**
	 * Constructor.
	 *
	 * @param IFilesMetadataManager $metadataManager Where the provenance is kept.
	 * @param LoggerInterface       $logger          Logs a provenance that could not be kept.
	 */
	public function __construct(
		private readonly IFilesMetadataManager $metadataManager,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Keep the provenance on the created file. Best-effort: the file exists
	 * already, and the caller gets the provenance in the response and on the
	 * object's audit trail either way.
	 *
	 * @param int         $fileId  The created file.
	 * @param FetchedFile $fetched What was fetched.
	 *
	 * @return bool True when the metadata was stored.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function remember(int $fileId, FetchedFile $fetched): bool {
		try {
			$this->storeSource(fileId: $fileId, fetched: $fetched);
			return true;
		} catch (\Throwable $error) {
			$this->logger->warning(
				message: '[UrlFileSource] Could not store where a fetched file came from',
				context: ['fileId' => $fileId, 'error' => $error->getMessage()]
			);
			return false;
		}
	}//end remember()

	/**
	 * Write the source URL, fetch time and checksum into the file's metadata.
	 *
	 * @param int         $fileId  The file id.
	 * @param FetchedFile $fetched What was fetched.
	 *
	 * @return void
	 */
	private function storeSource(int $fileId, FetchedFile $fetched): void {
		$metadata = $this->metadataManager->getMetadata($fileId, true);
		$metadata->setString(UrlFileSource::KEY_SOURCE_URL, $fetched->sourceUrl);
		$metadata->setString(UrlFileSource::KEY_FETCHED_AT, $fetched->fetchedAt);
		$metadata->setString(UrlFileSource::KEY_SHA256, $fetched->sha256);
		$this->metadataManager->saveMetadata($metadata);
	}//end storeSource()
}//end class
