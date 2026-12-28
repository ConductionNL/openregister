<?php

/**
 * FileSidebarService
 *
 * Provides data for the Nextcloud Files sidebar tabs. Supports looking up
 * OpenRegister objects that reference a given file ID and aggregating
 * extraction / entity-recognition metadata for the Extraction tab.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service;

use OCA\OpenRegister\Files\Db\Chunk;
use OCA\OpenRegister\Files\Db\ChunkSourceReaderInterface;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Files\Service\TextExtraction\ExtractionCeiling;
use OCA\OpenRegister\Files\Service\TextExtraction\TextSearchedMarker;
use OCA\OpenRegister\Db\GdprEntity;
use OCA\OpenRegister\Db\GdprEntityMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * Service for Files sidebar tab data retrieval.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class FileSidebarService {

	/**
	 * The tables, read once from file-sidebar-tables.json: `notExtracted`, the extraction
	 * status of a file that has no chunks (after its fileId), and `systemColumns`, the
	 * columns that are not searched for file references.
	 *
	 * @var array<string, array<array-key, mixed>>|null
	 */
	private static ?array $tables = null;

	/**
	 * Register mapper for RBAC-aware register lookups.
	 *
	 * @var RegisterMapperInterface
	 */
	private readonly RegisterMapperInterface $registerMapper;

	/**
	 * Schema mapper for schema lookups.
	 *
	 * @var SchemaMapperInterface
	 */
	private readonly SchemaMapperInterface $schemaMapper;

	/**
	 * Database connection for magic table queries.
	 *
	 * @var IDBConnection
	 */
	private readonly IDBConnection $db;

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
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param FileSidebarSchemaLookup $schemas          The register and schema mappers
	 * @param FileSidebarEntityStore  $entities         The database, chunk, entity relation and GDPR entity mappers
	 * @param RiskLevelService        $riskLevelService Risk level computation service.
	 * @param LoggerInterface         $logger           Logger.
	 */
	public function __construct(
		FileSidebarSchemaLookup $schemas,
		FileSidebarEntityStore $entities,
		RiskLevelService $riskLevelService,
		LoggerInterface $logger,
	) {
		$this->registerMapper = $schemas->registerMapper;
		$this->schemaMapper = $schemas->schemaMapper;
		$this->db = $entities->db;
		$this->chunkMapper = $entities->chunkMapper;
		$this->entityRelationMapper = $entities->entityRelationMapper;
		$this->gdprEntityMapper = $entities->gdprEntityMapper;
		$this->riskLevelService = $riskLevelService;
		$this->logger = $logger;
	}//end __construct()

	/**
	 * Get all OpenRegister objects that reference a given Nextcloud file ID.
	 *
	 * Searches across all register/schema magic tables for objects containing
	 * the file ID in any column. Results respect RBAC: only objects from
	 * registers the current user has access to are returned.
	 *
	 * @param int $fileId The Nextcloud file ID to search for.
	 *
	 * @return array<int, array{
	 *     uuid: string,
	 *     title: string,
	 *     register: array{id: int, title: string},
	 *     schema: array{id: int, title: string}
	 * }>
	 *
	 * @spec openspec/specs/files-sidebar-tabs/spec.md
	 */
	public function getObjectsForFile(int $fileId): array {
		$results = [];

		try {
			// FindAll respects RBAC — only registers the user can access.
			$registers = $this->registerMapper->findAll();
		} catch (\Exception $e) {
			$this->logger->warning(
				'[FileSidebarService] Failed to fetch registers: ' . $e->getMessage()
			);
			return [];
		}

		foreach ($registers as $register) {
			array_push($results, ...$this->objectsInRegister(register: $register, fileId: $fileId));
		}

		return $results;
	}//end getObjectsForFile()

	/**
	 * The objects in one register's magic tables that reference the file.
	 *
	 * @param Register $register The register.
	 * @param int      $fileId   The file ID to search for.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function objectsInRegister(Register $register, int $fileId): array {
		$schemaIds = $register->getSchemas();
		if (empty($schemaIds) === true) {
			return [];
		}

		$results = [];
		foreach ($this->findSchemas(schemaIds: $schemaIds) as $schema) {
			array_push($results, ...$this->objectsInSchema(register: $register, schema: $schema, fileId: $fileId));
		}

		return $results;
	}//end objectsInRegister()

	/**
	 * The objects in one schema's magic table that reference the file.
	 *
	 * Only a schema with a file property can reference the file: the others are
	 * not read at all (each table cost a probe and a query over every column).
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 * @param int      $fileId   The file ID to search for.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function objectsInSchema(Register $register, Schema $schema, int $fileId): array {
		$fileColumns = self::fileColumns(schema: $schema);
		if ($fileColumns === []) {
			return [];
		}

		$table = new FileSidebarTable(register: $register, schema: $schema);
		return $this->objectsInTable(table: $table, fileId: $fileId, fileColumns: $fileColumns);
	}//end objectsInSchema()

	/**
	 * The register's schemas in one read, falling back to one read per id when that fails.
	 *
	 * @param array<int|string> $schemaIds The register's schema ids.
	 *
	 * @return list<Schema>
	 */
	private function findSchemas(array $schemaIds): array {
		try {
			return array_values($this->schemaMapper->findMultiple(array_map('intval', $schemaIds)));
		} catch (\Exception $e) {
			return array_values(
				array_filter(array_map(fn (int|string $schemaId): ?Schema => $this->findSchema(schemaId: $schemaId), $schemaIds))
			);
		}
	}//end findSchemas()

	/**
	 * The magic-table column names of a schema's file properties (`file`, or an array of `file`).
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return list<string>
	 */
	private static function fileColumns(Schema $schema): array {
		$columns = [];
		foreach ($schema->getProperties() as $name => $config) {
			if (self::isFileProperty(config: $config) === true) {
				$columns[] = self::columnName(name: (string)$name);
				$columns[] = (string)$name;
			}
		}

		return array_values(array_unique($columns));
	}//end fileColumns()

	/**
	 * Whether a property holds a file or an array of files.
	 *
	 * @param mixed $config The property's configuration.
	 *
	 * @return bool
	 */
	private static function isFileProperty(mixed $config): bool {
		if (is_array($config) === false) {
			return false;
		}

		$type = ($config['type'] ?? '');
		return $type === 'file' || ($type === 'array' && (($config['items']['type'] ?? '') === 'file'));
	}//end isFileProperty()

	/**
	 * The magic mapper's column name for a property: camelCase to snake_case.
	 *
	 * @param string $name The property name.
	 *
	 * @return string The column name.
	 */
	private static function columnName(string $name): string {
		$column = strtolower((string)preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', $name));
		$column = (string)preg_replace('/[^a-z0-9_]/', '_', $column);
		return rtrim((string)preg_replace('/_+/', '_', $column), '_');
	}//end columnName()

	/**
	 * The schema with the given id, or null when it cannot be found.
	 *
	 * @param int|string $schemaId The schema id.
	 *
	 * @return Schema|null
	 */
	private function findSchema(int|string $schemaId): ?Schema {
		try {
			return $this->schemaMapper->find((int)$schemaId);
		} catch (\Exception $e) {
			return null;
		}
	}//end findSchema()

	/**
	 * The objects in one magic table that reference the file; none when the table does not exist.
	 *
	 * @param FileSidebarTable $table       The register/schema magic table.
	 * @param int              $fileId      The file ID to search for.
	 * @param list<string>     $fileColumns The column names of the schema's file properties.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function objectsInTable(FileSidebarTable $table, int $fileId, array $fileColumns): array {
		$tableName = $table->tableName();

		// Check if the table exists before querying.
		if ($this->db->tableExists($tableName) === false) {
			return [];
		}

		return array_map(
			fn (array $row): array => $this->objectEntry(row: $row, table: $table),
			$this->searchTableForFileId(tableName: $tableName, fileId: $fileId, fileColumns: $fileColumns)
		);
	}//end objectsInTable()

	/**
	 * One result: the object's uuid and title, and its register and schema.
	 *
	 * @param array<string, mixed> $row   The database row.
	 * @param FileSidebarTable     $table The table the row came from.
	 *
	 * @return array<string, mixed>
	 */
	private function objectEntry(array $row, FileSidebarTable $table): array {
		return [
			'uuid' => $row['uuid'] ?? ($row['id'] ?? ''),
			'title' => $this->extractTitle(row: $row),
			'register' => $table->registerSummary(),
			'schema' => $table->schemaSummary(),
		];
	}//end objectEntry()

	/**
	 * Search a specific magic table for rows containing a file ID.
	 *
	 * File IDs are stored as integer values in object columns. Only the
	 * columns of the schema's file properties are searched.
	 *
	 * @param string       $tableName   The magic table name (without prefix).
	 * @param int          $fileId      The file ID to search for.
	 * @param list<string> $fileColumns The column names of the schema's file properties.
	 *
	 * @return array<int, array<string, mixed>> Matching rows.
	 */
	private function searchTableForFileId(string $tableName, int $fileId, array $fileColumns): array {
		try {
			return $this->rowsReferencingFile(search: new FileReferenceSearch(tableName: $tableName, fileId: $fileId), fileColumns: $fileColumns);
		} catch (\Exception $e) {
			$this->logger->debug(
				'[FileSidebarService] Error searching table ' . $tableName . ': ' . $e->getMessage()
			);
			return [];
		}//end try
	}//end searchTableForFileId()

	/**
	 * The rows whose data columns hold the file id; none when the table has no data columns.
	 *
	 * @param FileReferenceSearch $search      The table and file id; receives the data columns.
	 * @param list<string>        $fileColumns The column names of the schema's file properties.
	 *
	 * @return array<int, array<string, mixed>> Matching rows.
	 */
	private function rowsReferencingFile(FileReferenceSearch $search, array $fileColumns): array {
		// A file column the table does not have (yet) is left out, so the query cannot fail on it.
		$search->columns = array_values(array_intersect($this->searchableColumns(tableName: $search->tableName), $fileColumns));
		if (empty($search->columns) === true) {
			return [];
		}

		$result = $this->fileIdQuery(search: $search)->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();

		return $rows;
	}//end rowsReferencingFile()

	/**
	 * The table's columns other than the system columns.
	 *
	 * @param string $tableName The magic table name (without prefix).
	 *
	 * @return list<string>
	 */
	private function searchableColumns(string $tableName): array {
		// The column names come from one row read through the query builder, which adds the
		// table prefix. A schema manager reached through getInner() (not OCP API) was asked for
		// the unprefixed name, found no such table and answered no columns, so no table was
		// ever searched. An empty table cannot reference the file, so it needs no columns.
		$row = $this->firstRow(tableName: $tableName);
		if ($row === null) {
			return [];
		}

		$searchColumns = [];
		foreach (array_keys($row) as $colName) {
			if (in_array((string) $colName, self::table(name: 'systemColumns'), true) === false) {
				$searchColumns[] = (string) $colName;
			}
		}

		return $searchColumns;
	}//end searchableColumns()

	/**
	 * The first row of a table, or null when the table is empty.
	 *
	 * @param string $tableName The magic table name (without prefix).
	 *
	 * @return array<string, mixed>|null
	 */
	private function firstRow(string $tableName): ?array {
		$qb = $this->db->getQueryBuilder();
		$result = $qb->select('*')->from($tableName)->setMaxResults(1)->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();
		if (is_array($row) === false) {
			return null;
		}

		return $row;
	}//end firstRow()

	/**
	 * A query that searches for the file ID as a string value in any of the data columns.
	 *
	 * @param FileReferenceSearch $search The table, file id and data columns.
	 *
	 * @return IQueryBuilder
	 */
	private function fileIdQuery(FileReferenceSearch $search): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($search->tableName);

		$fileIdStr = (string)$search->fileId;
		$orConds = [];
		foreach ($search->columns as $colName) {
			$orConds[] = $qb->expr()->eq(
				$colName,
				$qb->createNamedParameter($fileIdStr)
			);
		}

		$qb->where($qb->expr()->orX(...$orConds));
		return $qb;
	}//end fileIdQuery()

	/**
	 * Extract a human-readable title from an object row.
	 *
	 * Uses the first non-empty string column value, falling back to UUID.
	 *
	 * @param array<string, mixed> $row The database row.
	 *
	 * @return string The extracted title.
	 */
	private function extractTitle(array $row): string {
		$title = self::preferredTitle(row: $row);
		if ($title !== null) {
			return $title;
		}

		// Fall back to UUID.
		if (isset($row['uuid']) === true && $row['uuid'] !== '') {
			return (string)$row['uuid'];
		}

		return 'Object ' . (string)($row['id'] ?? 'unknown');
	}//end extractTitle()

	/**
	 * The first non-empty title-like column of a row.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string|null The title, or null when no title-like column has one.
	 */
	private static function preferredTitle(array $row): ?string {
		// Common title-like column names to check first.
		foreach (['title', 'name', 'label', 'subject', 'description'] as $col) {
			if (is_string($row[$col] ?? null) === true && $row[$col] !== '') {
				return $row[$col];
			}
		}

		return null;
	}//end preferredTitle()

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
			return ['fileId' => $fileId] + self::table(name: 'notExtracted');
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

	/**
	 * One of the tables read from file-sidebar-tables.json.
	 *
	 * @param string $name The table: notExtracted or systemColumns.
	 *
	 * @return array<array-key, mixed> The table.
	 *
	 * @spec exclude reader of tables moved out of this class into JSON, no capability of its own
	 */
	private static function table(string $name): array {
		if (self::$tables === null) {
			$json = (string) file_get_contents(__DIR__.'/file-sidebar-tables.json');
			self::$tables = json_decode($json, true, 8, JSON_THROW_ON_ERROR);
		}

		return self::$tables[$name];
	}//end table()
}//end class
