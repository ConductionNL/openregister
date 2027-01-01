<?php

/**
 * TextExtractionRunsInterface: the extraction-run role of TextExtractionService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Files
 * @package  OCA\OpenRegister\Files\Service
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

namespace OCA\OpenRegister\Files\Service;

/**
 * Runs file text extraction: one file with options, the pending and untracked files in batches,
 * a retry of failed files, and the counts the admin screens show.
 *
 * The extraction API, its settings statistics and the extraction cron job depend on this role,
 * not on TextExtractionService itself.
 */
interface TextExtractionRunsInterface {

	/**
	 * Extract the text of one file.
	 *
	 * @param int                   $fileId  The Nextcloud file id.
	 * @param FileExtractionOptions $options How to extract it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function extractFile(int $fileId, FileExtractionOptions $options=new FileExtractionOptions()): void;

	/**
	 * Find files that are not tracked by extraction yet, and extract them.
	 *
	 * @param int $limit Maximum number of files to discover.
	 *
	 * @return (int|string)[] The counts: discovered, failed, total, and an error when discovery failed.
	 *
	 * @psalm-return array{discovered: int<0, max>, failed: int<0, max>, total: int<0, max>, error?: string}
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function discoverUntrackedFiles(int $limit=100): array;

	/**
	 * Extract the files that have no chunks yet.
	 *
	 * @param int $limit Maximum number of files to process.
	 *
	 * @return array The counts: processed, failed, total, and whether the batch was truncated.
	 *
	 * @psalm-return array{processed: int<0, max>, failed: int<0, max>, total: int<0, max>, truncated: bool}
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function extractPendingFiles(int $limit=100): array;

	/**
	 * Extract files again, forcing re-extraction.
	 *
	 * @param int $limit Maximum number of files to retry.
	 *
	 * @return int[] The counts: retried, failed, total.
	 *
	 * @psalm-return array{retried: int<0, max>, failed: int<0, max>, total: int<0, max>}
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function retryFailedExtractions(int $limit=50): array;

	/**
	 * The extraction counts.
	 *
	 * @return (int|mixed)[] The counts: files, untracked files, chunks, objects and entities.
	 *
	 * @psalm-return array{
	 *     totalFiles: int,
	 *     untrackedFiles: int,
	 *     totalChunks: int,
	 *     totalObjects: int,
	 *     totalEntities: int
	 * }
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function getStats(): array;
}//end interface
