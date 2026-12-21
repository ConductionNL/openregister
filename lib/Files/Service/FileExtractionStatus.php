<?php

/**
 * FileExtractionStatus
 *
 * The extraction status the Files sidebar's Extraction tab shows for a file:
 * its chunks, when it was extracted, its entities by type, its risk level,
 * whether it is anonymized, the extraction ceiling and an archive's report.
 * Split out of FileSidebarService, which delegates getExtractionStatus() here.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/files-sidebar-tabs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service;

use OCA\OpenRegister\Files\Db\Chunk;
use OCA\OpenRegister\Files\Db\ChunkSourceReaderInterface;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Files\Service\TextExtraction\ExtractionCeiling;
use OCA\OpenRegister\Files\Service\TextExtraction\TextSearchedMarker;
use OCA\OpenRegister\Db\GdprEntityMapperInterface;

/**
 * A file's extraction status for the Files sidebar.
 *
 * @spec openspec/specs/files-sidebar-tabs/spec.md
 */
class FileExtractionStatus {

	/**
	 * The extraction status of a file that has no chunks, after its fileId.
	 *
	 * @var array<string, mixed>
	 */
	private const NOT_EXTRACTED = [
		'extractionStatus' => 'none',
		'chunkCount' => 0,
		'entityCount' => 0,
		'riskLevel' => 'none',
		'extractedAt' => null,
		'entities' => [],
		'anonymized' => false,
		'anonymizedAt' => null,
		'anonymizedFileId' => null,
		'textSearched' => false,
	];

	/**
	 * Chunk mapper for extraction data.
	 *
	 * @var ChunkSourceReaderInterface
	 */
	private readonly ChunkSourceReaderInterface $chunkMapper;

	/**
	 * Entity relation mapper for PII data.
	 *
	 * @var EntityRelationMapperInterface
	 */
	private readonly EntityRelationMapperInterface $entityRelationMapper;

	/**
	 * GDPR entity mapper for entity type lookups.
	 *
	 * @var GdprEntityMapperInterface
	 */
	private readonly GdprEntityMapperInterface $gdprEntityMapper;

	/**
	 * Risk level computation service.
	 *
	 * @var RiskLevelService
	 */
	private readonly RiskLevelService $riskLevelService;

	/**
	 * Constructor.
	 *
	 * @param FileSidebarEntityStore $entities         The chunk, entity relation and GDPR entity mappers.
	 * @param RiskLevelService       $riskLevelService Risk level computation service.
	 */
	public function __construct(FileSidebarEntityStore $entities, RiskLevelService $riskLevelService) {
		$this->chunkMapper = $entities->chunkMapper;
		$this->entityRelationMapper = $entities->entityRelationMapper;
		$this->gdprEntityMapper = $entities->gdprEntityMapper;
		$this->riskLevelService = $riskLevelService;
	}//end __construct()

	/**
	 * Get extraction status and metadata for a file.
	 *
	 * Aggregates data from ChunkMapper (chunk count, extraction timestamp),
	 * EntityRelationMapper (entity counts by type), and RiskLevelService
	 * (risk level assessment).
	 *
	 * @param int $fileId The Nextcloud file ID.
	 *
	 * @return array{
	 *   fileId: int,
	 *   extractionStatus: string,
	 *   chunkCount: int,
	 *   entityCount: int,
	 *   riskLevel: string,
	 *   extractedAt: string|null,
	 *   entities: array<int, array{type: string, count: int}>,
	 *   anonymized: bool,
	 *   anonymizedAt: string|null,
	 *   anonymizedFileId: int|null,
	 *   textSearched: bool,
	 *   ceilingBytes?: int,
	 *   archive?: array<string, mixed>
	 * } extractionStatus is `partial` for an archive with a member that was not read, and
	 *   `skipped-too-large` (textSearched false, with the ceiling) for a file above the extraction ceiling.
	 *
	 * @spec openspec/specs/files-sidebar-tabs/spec.md
	 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs/text-extraction/spec.md#requirement-what-could-not-be-opened-is-reported-req-ams-003
	 * @spec openspec/changes/archive/2026-12-05-large-file-handling/tasks.md#task-1-3
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) TextSearchedMarker reads a stored summary; it has no state to inject.
	 */
	public function getExtractionStatus(int $fileId): array {
		// Get chunks for this file.
		$chunks     = $this->chunkMapper->findBySource('file', $fileId);
		$chunkCount = count($chunks);

		// If no chunks exist, this file has not been extracted.
		if ($chunkCount === 0) {
			return ['fileId' => $fileId] + self::NOT_EXTRACTED;
		}

		$status = $this->completedStatus(fileId: $fileId, chunkCount: $chunkCount);

		return $this->withArchive(status: self::withCeiling(status: $status, chunks: $chunks), chunks: $chunks);
	}//end getExtractionStatus()

	/**
	 * The status of an extracted file: the extraction timestamp from the chunk mapper, then the
	 * file's entity relations, their types, the risk level and whether any is anonymized.
	 *
	 * @param int $fileId     The Nextcloud file ID.
	 * @param int $chunkCount The number of the file's chunks.
	 *
	 * @return array<string, mixed>
	 */
	private function completedStatus(int $fileId, int $chunkCount): array {
		$extractedAt     = $this->extractedAt(fileId: $fileId);
		$entityRelations = $this->entityRelationMapper->findByFileId($fileId);
		$entities        = $this->entitiesByType(entityRelations: $entityRelations);

		return [
			'fileId' => $fileId, 'extractionStatus' => 'completed', 'chunkCount' => $chunkCount, 'entityCount' => count($entityRelations),
			'riskLevel' => $this->riskLevelService->getRiskLevel($fileId), 'extractedAt' => $extractedAt, 'entities' => $entities,
			'anonymized' => $this->anyAnonymized(entityRelations: $entityRelations), 'anonymizedAt' => null, 'anonymizedFileId' => null,
		];
	}//end completedStatus()

	/**
	 * The status with textSearched set: a file above the extraction ceiling has its metadata
	 * chunk only, found by name and metadata, its content never read (REQ-LFH-001).
	 *
	 * @param array<string, mixed> $status The extraction status so far.
	 * @param array<int, mixed>    $chunks The file's chunks.
	 *
	 * @return array<string, mixed>
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) TextSearchedMarker reads a stored summary; it has no state to inject.
	 */
	private static function withCeiling(array $status, array $chunks): array {
		$status['textSearched'] = true;
		$ceiling = TextSearchedMarker::skippedCeiling(chunks: $chunks);
		if ($ceiling !== null) {
			$status['extractionStatus'] = ExtractionCeiling::SKIPPED_TOO_LARGE;
			$status['textSearched'] = false;
			$status['ceilingBytes'] = $ceiling;
		}

		return $status;
	}//end withCeiling()

	/**
	 * The status with the archive report, if the file is an archive: an archive any member
	 * of which was not read is only partly indexed (REQ-AMS-003).
	 *
	 * @param array<string, mixed> $status The extraction status so far.
	 * @param array<int, mixed>    $chunks The file's chunks.
	 *
	 * @return array<string, mixed>
	 */
	private function withArchive(array $status, array $chunks): array {
		$archive = $this->archiveReport(chunks: $chunks);
		if ($archive === null) {
			return $status;
		}

		$status['archive'] = $archive;
		if (($archive['status'] ?? 'complete') !== 'complete') {
			$status['extractionStatus'] = 'partial';
		}

		return $status;
	}//end withArchive()

	/**
	 * The archive report an archive's metadata chunk keeps, if the file is one.
	 *
	 * @param array<int, mixed> $chunks The file's chunks.
	 *
	 * @return array<string, mixed>|null The report: type, status, members read and the members not read with the reason.
	 *
	 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs/text-extraction/spec.md#requirement-what-could-not-be-opened-is-reported-req-ams-003
	 */
	private function archiveReport(array $chunks): ?array {
		foreach ($chunks as $chunk) {
			$report = self::archiveOf(chunk: $chunk);
			if ($report !== null) {
				return $report;
			}
		}

		return null;
	}//end archiveReport()

	/**
	 * The archive report an archive-summary chunk (index -1) carries, else null.
	 *
	 * @param mixed $chunk A chunk of the file.
	 *
	 * @return array|null The report.
	 */
	private static function archiveOf(mixed $chunk): ?array {
		if (($chunk instanceof Chunk) === false || $chunk->getChunkIndex() !== -1) {
			return null;
		}

		$reference = ($chunk->getPositionReference() ?? []);
		if (is_array($reference['archive'] ?? null) === true) {
			return $reference['archive'];
		}

		return null;
	}//end archiveOf()

	/**
	 * When the file's chunks were last updated, as ISO 8601, or null.
	 *
	 * @param int $fileId The Nextcloud file ID.
	 *
	 * @return string|null
	 */
	private function extractedAt(int $fileId): ?string {
		$timestamp = $this->chunkMapper->getLatestUpdatedTimestamp('file', $fileId);
		if ($timestamp === null) {
			return null;
		}

		return date('c', $timestamp);
	}//end extractedAt()

	/**
	 * Count the file's entities by their GDPR entity type; a relation whose entity is gone is skipped.
	 *
	 * @param array $entityRelations The file's entity relations.
	 *
	 * @return array<int, array{type: string, count: int}>
	 */
	private function entitiesByType(array $entityRelations): array {
		$entities = [];
		foreach ($this->entityTypeCounts(entityRelations: $entityRelations) as $type => $count) {
			$entities[] = ['type' => $type, 'count' => $count];
		}

		return $entities;
	}//end entitiesByType()

	/**
	 * The number of the file's entities per GDPR entity type; a relation whose entity is gone is skipped.
	 *
	 * @param array $entityRelations The file's entity relations.
	 *
	 * @return array<string, int>
	 */
	private function entityTypeCounts(array $entityRelations): array {
		$entityTypeCounts = [];
		foreach ($entityRelations as $relation) {
			// Look up entity type from GdprEntity.
			try {
				$type = $this->gdprEntityMapper->find($relation->getEntityId())->getType();
				$entityTypeCounts[$type] = ($entityTypeCounts[$type] ?? 0) + 1;
			} catch (\Exception $e) {
				// Entity not found — skip.
				continue;
			}
		}

		return $entityTypeCounts;
	}//end entityTypeCounts()

	/**
	 * Whether any of the file's entity relations is anonymized.
	 *
	 * @param array $entityRelations The file's entity relations.
	 *
	 * @return bool
	 */
	private function anyAnonymized(array $entityRelations): bool {
		foreach ($entityRelations as $relation) {
			if ($relation->getAnonymized() === true) {
				return true;
			}
		}

		return false;
	}//end anyAnonymized()
}//end class
