<?php

/**
 * OpenRegister file extraction statistics reader
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Files\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Controller\Support;

use OCA\OpenRegister\Files\Db\ChunkIndexOverviewInterface;
use OCA\OpenRegister\Files\Db\FileMapperInterface;
use OCA\OpenRegister\Files\Service\TextExtractionRunsInterface;
use Psr\Container\ContainerInterface;

/**
 * Measures the file cache, the chunk table and the text extraction totals for the file settings page.
 *
 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-2
 */
final class FileExtractionStatsReader {
	/**
	 * Name where the measured services come from.
	 *
	 * @param ContainerInterface $container DI container, for the optional extraction backends.
	 */
	public function __construct(private readonly ContainerInterface $container)
	{
	}//end __construct()

	/**
	 * Measure the file cache, the chunk table and the extraction totals.
	 *
	 * @return array<string, int|string> The measured statistics, keyed as in EMPTY_EXTRACTION_STATS
	 *                                   plus totalChunks and totalEntities.
	 *
	 * @spec exclude Helper of FileSettingsController::getFileExtractionStats();
	 *              the file-index HTTP surface is owned by retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-2.
	 */
	public function measure(): array {
		$fileMapper = $this->container->get(FileMapperInterface::class);
		$chunkMapper = $this->container->get(ChunkIndexOverviewInterface::class);
		$extractionStats = $this->container->get(TextExtractionRunsInterface::class)->getStats();

		$processedFiles = $chunkMapper->countFileSourceSummaries();
		$totalFilesStorageMB = round((float) $fileMapper->getTotalFilesSize() / 1048576.0, 2);

		return [
			'totalFiles' => $fileMapper->countAllFiles(),
			'processedFiles' => $processedFiles,
			'untrackedFiles' => $extractionStats['untrackedFiles'],
			'totalFilesStorageMB' => number_format($totalFilesStorageMB, 2),
			'completed' => $processedFiles,
		] + $this->chunkIndexCounts(chunkMapper: $chunkMapper) + $this->extractionTotals(extractionStats: $extractionStats);
	}//end measure()

	/**
	 * The indexed and vectorized chunk counts.
	 *
	 * @param ChunkIndexOverviewInterface $chunkMapper The chunk table overview.
	 *
	 * @return array{indexed: int, vectorized: int}
	 *
	 * @spec exclude Helper of FileSettingsController::getFileExtractionStats();
	 *              the file-index HTTP surface is owned by retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-2.
	 */
	private function chunkIndexCounts(ChunkIndexOverviewInterface $chunkMapper): array {
		return [
			'indexed' => $chunkMapper->countIndexed(),
			'vectorized' => $chunkMapper->countVectorized(),
		];
	}//end chunkIndexCounts()

	/**
	 * The chunk and entity totals from the text extraction statistics.
	 *
	 * @param array<string, mixed> $extractionStats The TextExtractionService statistics.
	 *
	 * @return array{totalChunks: mixed, totalEntities: mixed}
	 *
	 * @spec exclude Helper of FileSettingsController::getFileExtractionStats();
	 *              the file-index HTTP surface is owned by retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-2.
	 */
	private function extractionTotals(array $extractionStats): array {
		return [
			'totalChunks' => $extractionStats['totalChunks'],
			'totalEntities' => $extractionStats['totalEntities'],
		];
	}//end extractionTotals()
}//end class
