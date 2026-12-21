<?php

/**
 * OpenRegister file extraction statistics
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

use Exception;
use OCA\OpenRegister\Files\Db\ChunkIndexOverviewInterface;
use OCA\OpenRegister\Files\Db\FileMapperInterface;
use OCA\OpenRegister\Files\Service\TextExtractionService;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Container\ContainerInterface;

/**
 * The file extraction statistics the file settings page shows: the file
 * cache, the chunk table and the extraction totals, or zeros when nothing
 * could be measured.
 *
 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-2
 */
final class FileExtractionStats {
	/**
	 * The file extraction statistics served when nothing could be measured, in response order.
	 *
	 * Extraction keeps no per-file queue state, so pendingFiles, failed and processing stay 0
	 * and extractedTextStorageMB is not measured.
	 *
	 * @var array<string, bool|int|string>
	 */
	private const EMPTY_EXTRACTION_STATS = [
		'success' => true,
		'totalFiles' => 0,
		'processedFiles' => 0,
		'pendingFiles' => 0,
		'untrackedFiles' => 0,
		'extractedTextStorageMB' => '0.00',
		'totalFilesStorageMB' => '0.00',
		'completed' => 0,
		'failed' => 0,
		'indexed' => 0,
		'processing' => 0,
		'vectorized' => 0,
	];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container DI container, for the optional extraction backends.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-2
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The measured statistics; zeros and the error when measuring fails, so the UI keeps working.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-2
	 */
	public function answer(): JSONResponse {
		try {
			$stats = array_merge(self::EMPTY_EXTRACTION_STATS, $this->measureFileExtraction());
		} catch (Exception $e) {
			// Return zeros instead of error to avoid breaking UI.
			$stats = array_merge(self::EMPTY_EXTRACTION_STATS, ['error' => $e->getMessage()]);
		}

		return new JSONResponse(data: $stats);
	}//end answer()

	/**
	 * Measure the file cache, the chunk table and the extraction totals.
	 *
	 * @return array<string, int|string> The measured statistics, keyed as in EMPTY_EXTRACTION_STATS
	 *                                   plus totalChunks and totalEntities.
	 *
	 * @spec exclude Private helper of answer();
	 *              the file-index HTTP surface is owned by retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-2.
	 */
	private function measureFileExtraction(): array {
		$fileMapper = $this->container->get(FileMapperInterface::class);
		$chunkMapper = $this->container->get(ChunkIndexOverviewInterface::class);
		$extractionStats = $this->container->get(TextExtractionService::class)->getStats();

		$processedFiles = $chunkMapper->countFileSourceSummaries();
		$totalFilesStorageMB = round($fileMapper->getTotalFilesSize() / 1024 / 1024, 2);

		return [
			'totalFiles' => $fileMapper->countAllFiles(),
			'processedFiles' => $processedFiles,
			'untrackedFiles' => $extractionStats['untrackedFiles'],
			'totalFilesStorageMB' => number_format($totalFilesStorageMB, 2),
			'completed' => $processedFiles,
		] + $this->chunkIndexCounts(chunkMapper: $chunkMapper) + $this->extractionTotals(extractionStats: $extractionStats);
	}//end measureFileExtraction()

	/**
	 * The indexed and vectorized chunk counts.
	 *
	 * @param ChunkIndexOverviewInterface $chunkMapper The chunk table overview.
	 *
	 * @return array{indexed: int, vectorized: int}
	 *
	 * @spec exclude Private helper of answer();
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
	 * @spec exclude Private helper of answer();
	 *              the file-index HTTP surface is owned by retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-2.
	 */
	private function extractionTotals(array $extractionStats): array {
		return [
			'totalChunks' => $extractionStats['totalChunks'],
			'totalEntities' => $extractionStats['totalEntities'],
		];
	}//end extractionTotals()
}//end class
