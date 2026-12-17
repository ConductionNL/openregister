<?php

/**
 * MagicMapper Bulk Operations Handler
 *
 * This handler provides high-performance bulk operations for dynamic schema-based tables.
 * It implements optimized bulk save, update, delete, publish, and depublish operations
 * specifically designed for dynamically created tables.
 *
 * KEY RESPONSIBILITIES:
 * - High-performance bulk save operations for dynamic tables
 * - Optimized bulk update operations with schema-aware field mapping
 * - Bulk delete operations (soft and hard delete support)
 * - Bulk publish/depublish operations
 * - Memory-efficient processing for large datasets
 * - Transaction management for data consistency
 *
 * PERFORMANCE OPTIMIZATIONS:
 * - Schema-specific column mapping for faster operations
 * - Prepared statement reuse for bulk operations
 * - Memory-efficient chunking strategies
 * - Optimized INSERT...ON DUPLICATE KEY UPDATE queries
 * - Reduced SQL overhead compared to generic table operations
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Handler
 * @package   OCA\OpenRegister\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 *
 * @since 2.0.0 Initial implementation for MagicMapper bulk operations
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use DateTime;
use Exception;
use OCA\OpenRegister\Db\ObjectIndexMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\DateTimeNormalizerInterface;
use OCA\OpenRegister\Service\Object\ObjectVersionHandler;
use OCP\DB\IPreparedStatement;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Symfony\Component\Uid\Uuid;

/**
 * Bulk operations handler for MagicMapper dynamic tables
 *
 * This class provides high-performance bulk operations specifically optimized
 * for schema-specific dynamic tables, offering better performance than generic
 * table operations due to schema-aware optimizations.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.NPathComplexity)
 */
class MagicBulkHandler {
	use MagicColumnNameTrait;

	/**
	 * What the update half of an upsert leaves as stored.
	 *
	 * A bulk row carries the writer as owner and the writer's organisation, which
	 * says who created a new row and nothing about an existing one. An owner only
	 * changes through the ownership endpoint.
	 *
	 * @var array<int, string>
	 */
	/**
	 * The packet buffer per packet size: the first bound the packet size exceeds sets the buffer.
	 *
	 * Above 64MB 60%, above 32MB 50%, above 16MB 40%; smaller packets keep 30%.
	 *
	 * @var array<int, float>
	 */
	private const PACKET_BUFFERS = [
		67108864 => 0.6,
		33554432 => 0.5,
		16777216 => 0.4,
	];

	private const COLUMNS_KEPT_ON_UPDATE = ['_uuid', '_created', '_version', '_owner', '_organisation'];

	/**
	 * Maximum packet size buffer percentage (0.1 = 10%, 0.5 = 50%)
	 * Lower values = more conservative chunk sizes
	 *
	 * Null until the first bulk write sizes it from the database.
	 *
	 * @var float|null
	 */
	private ?float $maxPacketSizeBuffer = null;

	/**
	 * The database's max_allowed_packet in bytes, read once on first use.
	 *
	 * @var integer|null
	 */
	private ?int $maxAllowedPacketSize = null;

	/**
	 * Metadata columns whose value keeps a row from the expiry purge: an archived,
	 * frozen or locked row, or one with retention metadata (a legal hold lives there).
	 *
	 * @var list<string>
	 */
	private const PURGE_KEEPING_COLUMNS = ['_archived', '_frozen', '_locked', '_retention'];

	/** @var array<string, bool> Tables whose schema has managed slugs (#4037): the upsert keeps a stored `_slug`. */
	private array $managedSlugTables = [];

	/**
	 * Decides the version an inserted row starts on.
	 *
	 * Constructed rather than injected: it is stateless arithmetic over one
	 * string, and version policy belongs in one class rather than being
	 * re-stated wherever a row is written.
	 *
	 * @var ObjectVersionHandler
	 */
	private ObjectVersionHandler $versionHandler;

	/**
	 * Constructor for MagicBulkHandler
	 *
	 * @param MagicTableSql               $sql                The connection, the table prefix and the logger
	 * @param DateTimeNormalizerInterface $dateTimeNormalizer Normaliser for user-supplied datetime input
	 * @param ObjectIndexMapper|null      $objectIndex        The object index the upserted and purged rows are kept current in
	 */
	public function __construct(
		private readonly MagicTableSql $sql,
		private readonly DateTimeNormalizerInterface $dateTimeNormalizer,
		private readonly ?ObjectIndexMapper $objectIndex=null,
	) {
		// The packet size is read on the first bulk write (packetSizeBuffer()), not here:
		// every OpenRegister request builds this handler and almost none writes in bulk.
		$this->versionHandler = new ObjectVersionHandler();
	}//end __construct()

	/**
	 * Build the full, prefixed table name for a bare magic table name.
	 *
	 * Uses the configured `dbtableprefix` rather than a hardcoded `oc_` so
	 * raw-SQL paths work on installs with a custom prefix (BUG-DB-3).
	 *
	 * @param string $tableName The bare table name (without prefix).
	 *
	 * @return string The full table name including the configured prefix.
	 */
	private function getFullTableName(string $tableName): string {
		return ((string)$this->sql->config->getSystemValue('dbtableprefix', 'oc_')) . $tableName;
	}//end getFullTableName()

	/**
	 * Prepare objects for dynamic table structure
	 *
	 * @param array $objects Array of object data
	 * @param Register $register Register context
	 * @param Schema $schema Schema context
	 *
	 * @return (false|int|mixed|null|string)[][] Array of prepared object data
	 *
	 * @psalm-return list<non-empty-array<string, false|int|mixed|null|string>>
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Bulk preparation requires handling multiple data type scenarios
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md#requirement-a-property-whose-name-starts-with-an-underscore-is-read-as-a-property-req-mtr-001
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MagicBulkUpsertSql is a stateless helper of pure functions.
	 */
	private function prepareObjectsForDynamicTable(array $objects, Register $register, Schema $schema): array {
		$table = new RegisterSchema(register: $register, schema: $schema);
		// One clock for the whole batch: every row of it carries the same `_updated`.
		$now = (new DateTime())->format('Y-m-d H:i:s');

		$prepared = [];
		foreach ($objects as $object) {
			$preparedObject = $this->metadataColumns(object: $object, table: $table, now: $now);
			// Assigned one by one, not merged: a numeric column name keeps its key.
			foreach ($this->propertyColumns(object: $object, schema: $schema) as $columnName => $value) {
				$preparedObject[$columnName] = $value;
			}

			$prepared[] = $preparedObject;
		}

		return $prepared;
	}//end prepareObjectsForDynamicTable()

	/**
	 * The metadata columns of one prepared row, in column order.
	 *
	 * The metadata block is `@self` (legacy format) or the object itself (the flat
	 * selfData shape from TransformationHandler).
	 *
	 * @param array<string, mixed> $object The raw object payload.
	 * @param RegisterSchema       $table  The register and schema the row belongs to.
	 * @param string               $now    The batch clock, as `Y-m-d H:i:s`.
	 *
	 * @return array<string, mixed> The metadata columns.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MagicBulkUpsertSql is a stateless helper of pure functions.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md#requirement-a-property-whose-name-starts-with-an-underscore-is-read-as-a-property-req-mtr-001
	 */
	private function metadataColumns(array $object, RegisterSchema $table, string $now): array {
		$selfData = $object['@self'] ?? $object;
		$row = $this->withExpiry(prepared: $this->identityColumns(object: $object, table: $table, now: $now), object: $object);
		$row = array_merge(
			$row,
			$this->displayColumns(object: $object, managedSlug: MagicBulkUpsertSql::hasManagedSlugs(schema: $table->schema))
		);

		$row['_version'] = $this->versionHandler->initialVersionFor(candidate: ($selfData['version'] ?? $object['version'] ?? null));
		// The size of the serialized object, for storage analytics.
		$row['_size'] = (string)strlen(json_encode($object));

		// Relations: the scanned UUIDs/URLs of the object data.
		return $this->withRelations(prepared: $row, relations: ($selfData['relations'] ?? $object['relations'] ?? null));
	}//end metadataColumns()

	/**
	 * The identity, ownership and clock columns of one prepared row.
	 *
	 * @param array<string, mixed> $object The raw object payload.
	 * @param RegisterSchema       $table  The register and schema the row belongs to.
	 * @param string               $now    The batch clock, as `Y-m-d H:i:s`.
	 *
	 * @return array<string, mixed> The columns `_uuid` to `_updated`.
	 */
	private function identityColumns(array $object, RegisterSchema $table, string $now): array {
		$selfData = $object['@self'] ?? $object;

		// SECURITY (wave-11 SB2 — defense-in-depth layer 2): _owner and _organisation
		// MUST already have been stamped with authoritative values by SaveObjects::
		// prepareSingleSchemaObject() (the first strip layer).  This second strip
		// ensures that any future code path that calls prepareObjectsForDynamicTable()
		// directly (e.g. ImportService) cannot slip client-supplied values through.
		// We do NOT fall back to $object['owner'] / $object['organisation'] here because
		// those keys come from raw client JSON and must not be trusted.
		return [
			'_uuid'         => $selfData['uuid'] ?? $selfData['id'] ?? $object['id'] ?? Uuid::v4()->toRfc4122(),
			'_register'     => $table->register->getId(),
			'_schema'       => $table->schema->getId(),
			'_owner'        => $selfData['owner'] ?? null,
			'_organisation' => $selfData['organisation'] ?? null,
			// MySQL-compatible format (Y-m-d H:i:s).
			'_created'      => $this->formatDateTimeForDatabase(value: ($selfData['created'] ?? $object['created'] ?? $now), default: $now),
			'_updated'      => $now,
		];
	}//end identityColumns()

	/**
	 * The property columns of one prepared row: every object property, under its snake_case column.
	 *
	 * Properties sit at the top level or under `object` (structured format). A
	 * declared property that would write a metadata column is skipped with the
	 * undeclared `_` keys and `@self`: the metadata columns are stamped by
	 * metadataColumns() and a client value must not replace them.
	 *
	 * @param array<string, mixed> $object The raw object payload.
	 * @param Schema               $schema The schema whose property formats apply.
	 *
	 * @return array<string, mixed> The property columns.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md#requirement-a-property-whose-name-starts-with-an-underscore-is-read-as-a-property-req-mtr-001
	 */
	private function propertyColumns(array $object, Schema $schema): array {
		$columnRoles = new MagicMetadataColumn();
		$columns = [];
		foreach (($object['object'] ?? $object) as $propertyName => $value) {
			if ($columnRoles->skippedOnWrite(key: (string)$propertyName, schemaProperties: $schema->getProperties()) === true) {
				continue;
			}

			$format = ($schema->getProperties()[$propertyName]['format'] ?? null);
			$columns[$this->sanitizeColumnName(name: $propertyName)] = $this->columnValue(value: $value, propertyFormat: $format);
		}

		return $columns;
	}//end propertyColumns()

	/**
	 * A property value as it is stored in its column.
	 *
	 * An empty string becomes NULL (PostgreSQL rejects it for JSON columns, the
	 * column type may differ from the schema, and it means NULL for most uses);
	 * dates are normalised like the non-bulk path (see normalizeDateProperty());
	 * an array or object is stored as JSON, unescaped so non-Latin text keeps its
	 * length (#4164).
	 *
	 * @param mixed $value          The property value.
	 * @param mixed $propertyFormat The schema format of the property, if any.
	 *
	 * @return mixed The column value.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md#requirement-a-property-whose-name-starts-with-an-underscore-is-read-as-a-property-req-mtr-001
	 */
	private function columnValue(mixed $value, mixed $propertyFormat): mixed {
		$value = match ($value) { '' => null, default => $value };
		$value = $this->normalizeDateProperty(value: $value, propertyFormat: $propertyFormat);

		return match (true) {
			is_array($value), is_object($value) => json_encode($value, JSON_UNESCAPED_UNICODE),
			default => $value,
		};
	}//end columnValue()

	/**
	 * A prepared row with its `_relations` column: an array is stored as a JSON list, a non-empty string as is.
	 *
	 * An empty string is left out, because it is invalid JSON for PostgreSQL.
	 *
	 * @param array<string, mixed> $prepared  The prepared row.
	 * @param mixed                $relations The relations of the object, or null.
	 *
	 * @return array<string, mixed> The row, with `_relations` when there are any.
	 */
	private function withRelations(array $prepared, mixed $relations): array {
		if (is_array($relations) === true) {
			$prepared['_relations'] = json_encode(array_values($relations));
			return $prepared;
		}

		if (is_string($relations) === true && $relations !== '') {
			$prepared['_relations'] = $relations;
		}

		return $prepared;
	}//end withRelations()


	/**
	 * The six display-metadata columns of a prepared row.
	 *
	 * Each reads `@self` first and the raw payload second, which is the same
	 * fallback the surrounding method applies to every other metadata column.
	 * Extracted as a group because they share that rule exactly, and because
	 * `prepareObjectsForDynamicTable()` sits on the method-length threshold.
	 *
	 * @param array<string, mixed> $object      The raw object payload; its `@self` block, when present, is the metadata.
	 * @param bool                 $managedSlug Whether the schema has managed slugs; only then is a slug carried onto the row.
	 *
	 * @return array<string, mixed> The display columns, in column order.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) `managedSlug` is a fact about the schema, carried to the one column that varies on it.
	 * @SuppressWarnings(PHPMD.StaticAccess) MagicBulkUpsertSql is a stateless helper of pure functions.
	 */
	private function displayColumns(array $object, bool $managedSlug=false): array {
		$selfData = self::selfDataOf(object: $object);

		$columns = [];
		$columns['_name'] = MagicRowMetadata::displayName(value: $selfData['name'] ?? $object['name'] ?? null);
		$columns['_description'] = $selfData['description'] ?? $object['description'] ?? null;
		$columns['_summary'] = $selfData['summary'] ?? $object['summary'] ?? null;
		$columns['_image'] = $selfData['image'] ?? $object['image'] ?? null;
		$columns['_slug'] = match ($managedSlug) {
			true => MagicBulkUpsertSql::managedRowSlug(selfData: $selfData, object: $object),
			false => MagicBulkUpsertSql::rowSlug(selfData: $selfData, object: $object),
		};
		$columns['_uri'] = $selfData['uri'] ?? $object['uri'] ?? null;

		return $columns;
	}//end displayColumns()

	/**
	 * The metadata block of an object: its non-null `@self`, or the object itself.
	 *
	 * @param array<string, mixed> $object The raw object payload.
	 *
	 * @return mixed The metadata block.
	 */
	private static function selfDataOf(array $object): mixed {
		if (($object['@self'] ?? null) !== null) {
			return $object['@self'];
		}

		return $object;
	}//end selfDataOf()

	/**
	 * Copy an object's expiry into the prepared row's `_expires` column, when it has one.
	 *
	 * An expiry is METADATA, not a property: it lives in the metadata block
	 * (`@self`, or the flat selfData shape whose properties sit under `object`)
	 * and lands in the indexed `_expires` column that purgeExpired() sweeps. It
	 * is deliberately NOT read from a bare property map: a schema is free to
	 * declare its own `expires` property, and that must stay a plain data
	 * column rather than silently scheduling the row for deletion. A row that
	 * carries no expiry gets NO `_expires` key, so an upsert of an existing row
	 * leaves its expiry alone; a row inserted without one keeps NULL and is
	 * never purged.
	 *
	 * @param array $prepared The prepared row so far.
	 * @param array $object   The object as passed to bulkUpsert(); its `@self` block, when present, is the metadata.
	 *
	 * @return array The prepared row, with `_expires` set when the object carries an expiry.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-raw-append-for-high-volume-writers
	 */
	private function withExpiry(array $prepared, array $object): array {
		$hasMetadataBlock = (($object['@self'] ?? null) !== null || isset($object['object']) === true);
		$selfData = $object;
		if (($object['@self'] ?? null) !== null) {
			$selfData = $object['@self'];
		}

		$expiresValue = $selfData['expires'] ?? null;
		if ($expiresValue === null || $hasMetadataBlock === false) {
			return $prepared;
		}

		$prepared['_expires'] = $this->formatDateTimeForDatabase(value: $expiresValue, default: null);

		return $prepared;
	}//end withExpiry()

	/**
	 * Calculate optimal chunk size for bulk operations
	 *
	 * @param array $objects Array of objects to analyze
	 *
	 * @return int Optimal chunk size
	 *
	 * @psalm-return int<5, 500>
	 */
	private function calculateOptimalChunkSize(array $objects): int {
		if ($objects === []) {
			return 50;
		}

		// Sample objects to estimate size.
		$sampleSize = min(10, count($objects));
		$totalSize = 0;

		for ($i = 0; $i < $sampleSize; $i++) {
			$objectSize = strlen(json_encode($objects[$i]));
			$totalSize += $objectSize;
		}

		$averageSize = ((float) $totalSize / (float) $sampleSize);

		// Calculate safe chunk size based on packet size.
		$maxPacketSize = ((float) $this->getMaxAllowedPacketSize() * $this->packetSizeBuffer());
		$safeChunkSize = intval($maxPacketSize / $averageSize);

		// Keep within reasonable bounds.
		return max(5, min(500, $safeChunkSize));
	}//end calculateOptimalChunkSize()

	/**
	 * Get max_allowed_packet size from database
	 *
	 * @return int Max packet size in bytes
	 */
	private function getMaxAllowedPacketSize(): int {
		$this->maxAllowedPacketSize ??= $this->readMaxAllowedPacketSize();
		return $this->maxAllowedPacketSize;
	}//end getMaxAllowedPacketSize()

	/**
	 * Read max_allowed_packet from the database.
	 *
	 * @return int Max packet size in bytes
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-request-that-writes-nothing-in-bulk-does-not-read-the-packet-size
	 */
	private function readMaxAllowedPacketSize(): int {
		// `SHOW VARIABLES` is a MySQL-ism. On PostgreSQL the statement is a
		// syntax error — and although the exception is swallowed here, a
		// failed statement inside an OPEN TRANSACTION aborts the whole
		// transaction on postgres (SQLSTATE 25P02). This runs from the
		// handler CONSTRUCTOR (lazily instantiated mid-save), so it would
		// abort any caller-managed transaction wrapping a save (e.g. the
		// ADR-051 handoff engine). Only probe on MySQL/MariaDB.
		if ($this->sql->db->getDatabaseProvider() !== \OCP\IDBConnection::PLATFORM_MYSQL) {
			return 16777216;
		}

		try {
			$stmt = $this->sql->db->executeQuery('SHOW VARIABLES LIKE \'max_allowed_packet\'');
			$result = $stmt->fetch();

			if ($result !== false && (($result['Value'] ?? null) !== null)) {
				return (int)$result['Value'];
			}
		} catch (\Exception $e) {
			// Log error but continue with default.
		}

		// Default fallback value (16MB).
		return 16777216;
	}//end readMaxAllowedPacketSize()

	/**
	 * The share of the packet size a chunk may fill, sized from the database on first use.
	 *
	 * @return float The buffer fraction.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-request-that-writes-nothing-in-bulk-does-not-read-the-packet-size
	 */
	private function packetSizeBuffer(): float {
		if ($this->maxPacketSizeBuffer === null) {
			$this->maxPacketSizeBuffer = 0.5;
			$this->initializeMaxPacketSize();
		}

		return (float) $this->maxPacketSizeBuffer;
	}//end packetSizeBuffer()

	/**
	 * Initialize max packet size buffer based on database configuration
	 *
	 * @return void
	 */
	private function initializeMaxPacketSize(): void {
		try {
			$this->maxPacketSizeBuffer = self::bufferFor(maxPacketSize: $this->getMaxAllowedPacketSize());
		} catch (\Exception $e) {
			// Use default buffer on error.
			$this->sql->logger->debug(
				message: '[MagicBulkHandler] Could not size the packet buffer, keeping the default',
				context: [
					'exception' => $e->getMessage(),
				]
			);
		}//end try
	}//end initializeMaxPacketSize()

	/**
	 * The packet buffer for a detected packet size.
	 *
	 * @param int $maxPacketSize The detected max_allowed_packet, in bytes.
	 *
	 * @return float The buffer fraction.
	 */
	private static function bufferFor(int $maxPacketSize): float {
		foreach (self::PACKET_BUFFERS as $bound => $buffer) {
			if ($maxPacketSize > $bound) {
				return $buffer;
			}
		}

		return 0.3;
	}//end bufferFor()

	/**
	 * Run one bulk upsert, chunk by chunk, each chunk in its own transaction.
	 *
	 * INSERT...ON CONFLICT DO UPDATE (PostgreSQL) or INSERT...ON DUPLICATE KEY UPDATE
	 * (MySQL/MariaDB), returning complete objects with their database-computed
	 * classification (created/updated/unchanged).
	 *
	 * @param BulkUpsertCommand $command The upsert.
	 *
	 * @return array Array of complete objects with object_status field
	 *
	 * @throws \OCP\DB\Exception If a database error occurs
	 *
	 * @psalm-return list<array<string, mixed>>
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MagicBulkUpsertSql is a stateless helper of pure functions.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function upsert(BulkUpsertCommand $command): array {
		$tableName = $command->tableName;
		$preparedObjects = $this->preparedRows(command: $command);
		if ($preparedObjects === []) {
			return [];
		}

		$this->assertRowsFit(tableName: $tableName, rows: $preparedObjects);

		// Determine optimal chunk size.
		$chunkSize = $this->calculateOptimalChunkSize(objects: $preparedObjects);
		$this->managedSlugTables[$tableName] = MagicBulkUpsertSql::hasManagedSlugs(schema: $command->table->schema);

		// PERFORMANCE: Event dispatching disabled by default.
		// Dispatching events for 20k+ objects causes 10x slowdown (5000 obj/s -> 500 obj/s).
		// Enable via $dispatchEvents parameter when business logic hooks are needed.
		// $this->dispatchBulkEvents(results: $allResults, register: $register, schema: $schema).
		return $this->upsertChunks(command: $command, chunks: array_chunk($preparedObjects, $chunkSize));
	}//end upsert()

	/**
	 * The command's objects prepared for the dynamic table structure.
	 *
	 * @param BulkUpsertCommand $command The upsert.
	 *
	 * @return array The prepared rows; empty for a command without objects.
	 */
	private function preparedRows(BulkUpsertCommand $command): array {
		if ($command->objects === []) {
			return [];
		}

		return $this->prepareObjectsForDynamicTable(
			objects: $command->objects,
			register: $command->table->register,
			schema: $command->table->schema
		);
	}//end preparedRows()

	/**
	 * Refuse the batch when a row holds a number its column cannot store.
	 *
	 * @param string                           $tableName The bare table name.
	 * @param array<int, array<string, mixed>> $rows      The prepared rows.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function assertRowsFit(string $tableName, array $rows): void {
		$sizes = new MagicNumberColumnSizes(db: $this->sql->db, tablePrefix: $this->getFullTableName(tableName: ''));
		$numberColumnSizes = $sizes->sizes(tableName: $tableName);
		foreach ($rows as $row) {
			(new MagicNumberColumn())->assertRowFits(row: $row, columnSizes: $numberColumnSizes);
		}
	}//end assertRowsFit()

	/**
	 * Upsert the chunks one by one, each in its own transaction.
	 *
	 * BUG-DB-5: a mid-chunk failure (e.g. a constraint violation on one row)
	 * rolls back the whole chunk instead of leaving a partial, inconsistent set
	 * of rows persisted.
	 *
	 * @param BulkUpsertCommand                             $command The upsert.
	 * @param array<int, array<int, array<string, mixed>>> $chunks  The prepared rows, chunked.
	 *
	 * @return array<int, array<string, mixed>> The classified rows of every chunk.
	 *
	 * @throws \Throwable When a chunk fails; it is rolled back first.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function upsertChunks(BulkUpsertCommand $command, array $chunks): array {
		$allResults = [];
		foreach ($chunks as $chunkIndex => $chunk) {
			$run        = $command->chunkRun(chunkNumber: ($chunkIndex + 1));
			$allResults = array_merge($allResults, $this->upsertChunkInTransaction(run: $run, chunk: $chunk));
		}

		return $allResults;
	}//end upsertChunks()

	/**
	 * Upsert one chunk in its own transaction, rolling it back on any failure.
	 *
	 * @param MagicUpsertChunkRun $run   The chunk run.
	 * @param array               $chunk The prepared rows of the chunk.
	 *
	 * @return array The chunk's complete objects with object_status field.
	 *
	 * @throws \Throwable The failure, after the rollback.
	 */
	private function upsertChunkInTransaction(MagicUpsertChunkRun $run, array $chunk): array {
		$this->sql->db->beginTransaction();
		try {
			$chunkResults = $this->executeUpsertChunk(run: $run, chunk: $chunk);
			// The read-back rows carry the slug as stored (a managed slug may be frozen).
			$this->objectIndex?->recordMany(tableName: $run->tableName, rows: $chunkResults);

			$this->sql->db->commit();
		} catch (\Throwable $e) {
			$this->rollBackChunk(error: $e, where: ['chunk' => $run->chunkNumber, 'table' => $run->tableName]);
			throw $e;
		}

		return $chunkResults;
	}//end upsertChunkInTransaction()

	/**
	 * Roll back the failed chunk's transaction and log why.
	 *
	 * @param \Throwable           $error The failure.
	 * @param array<string, mixed> $where The chunk number and table.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function rollBackChunk(\Throwable $error, array $where): void {
		$this->sql->db->rollBack();
		$this->sql->logger->error(
			message: '[MagicBulkHandler] Rolled back bulk upsert chunk after failure',
			context: array_merge(['file' => __FILE__, 'line' => __LINE__], $where, ['error' => $error->getMessage()])
		);
	}//end rollBackChunk()

	/**
	 * Execute upsert operation for a single chunk
	 *
	 * @param MagicUpsertChunkRun $run   The chunk run, carrying the table, chunk number and pre-update flag
	 * @param array               $chunk Chunk of prepared objects
	 *
	 * @return array Array of complete objects with object_status
	 *
	 * @throws \OCP\DB\Exception If a database error occurs
	 *
	 * @psalm-return list<array<string, mixed>>
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-bulk-save-must-apply-the-same-slug-rules-as-a-single-save
	 */
	private function executeUpsertChunk(MagicUpsertChunkRun $run, array $chunk): array {
		if ($chunk === []) {
			return [];
		}

		$run->objectCount = count($chunk);
		// Record operation start time for precise created/updated detection.
		$run->operationStartTime = (new DateTime())->format('Y-m-d H:i:s');
		if ($this->collectRows(run: $run, chunk: $chunk) === false) {
			return [];
		}

		$this->upsertCollectedRows(run: $run);
		if (empty($run->uuids) === true) {
			return [];
		}

		return $this->readBackClassified(run: $run);
	}//end executeUpsertChunk()

	/**
	 * Put the chunk's rows on the run: only the table's columns, one row per uuid.
	 *
	 * @param MagicUpsertChunkRun $run The chunk run.
	 * @param array $chunk The prepared rows.
	 *
	 * @return bool False when no row is left to write.
	 */
	private function collectRows(MagicUpsertChunkRun $run, array $chunk): bool {
		$filteredChunk = $this->filterToTableColumns(chunk: $chunk, tableName: $run->tableName);
		if (empty($filteredChunk) === true) {
			return false;
		}

		$run->rows = $this->deduplicateByUuid(rows: $filteredChunk);
		return empty($run->rows) === false;
	}//end collectRows()

	/**
	 * Write the run's rows in one upsert, after reading which of them already exist.
	 *
	 * @param MagicUpsertChunkRun $run The chunk run.
	 *
	 * @return void
	 */
	private function upsertCollectedRows(MagicUpsertChunkRun $run): void {
		$run->collectColumnsAndUuids();
		$run->isPostgres = $this->sql->db->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform;
		$run->fullTableName = $this->getFullTableName(tableName: $run->tableName);

		if (empty($run->uuids) === false) {
			$this->loadExistingRows(run: $run);
		}

		$this->executeUpsertStatement(run: $run);
	}//end upsertCollectedRows()

	/**
	 * Keep only the columns the table has, dropping objects left without any.
	 *
	 * @param array  $chunk     Chunk of prepared objects.
	 * @param string $tableName Target table name.
	 *
	 * @return array<int, array<string, mixed>> The filtered objects.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function filterToTableColumns(array $chunk, string $tableName): array {
		$tableColumns = $this->getTableColumns(tableName: $tableName);

		$filteredChunk = [];
		foreach ($chunk as $objectData) {
			$filteredObject = self::filterRowToColumns(row: $objectData, tableColumns: $tableColumns);
			$this->logDroppedColumns(tableName: $tableName, columns: array_keys(array_diff_key($objectData, $filteredObject)));
			if (empty($filteredObject) === false) {
				$filteredChunk[] = $filteredObject;
			}
		}

		return $filteredChunk;
	}//end filterToTableColumns()

	/**
	 * One row cut to the table's columns.
	 *
	 * @param array $row          The prepared row.
	 * @param array $tableColumns The columns the table has.
	 *
	 * @return array The row's fields the table has a column for.
	 */
	private static function filterRowToColumns(array $row, array $tableColumns): array {
		$filteredObject = [];
		foreach ($row as $columnName => $value) {
			if (in_array($columnName, $tableColumns, true) === true) {
				$filteredObject[$columnName] = $value;
			}
		}

		return $filteredObject;
	}//end filterRowToColumns()

	/**
	 * Log each column a row carried that the table does not have.
	 *
	 * @param string            $tableName The table name.
	 * @param array<int|string> $columns   The dropped columns, in row order.
	 *
	 * @return void
	 */
	private function logDroppedColumns(string $tableName, array $columns): void {
		foreach ($columns as $columnName) {
			$this->sql->logger->debug(
				message: '[MagicBulkHandler] Dropping column not in table',
				context: ['file' => __FILE__, 'line' => __LINE__, 'column' => $columnName, 'table' => $tableName]
			);
		}
	}//end logDroppedColumns()

	/**
	 * Deduplicate rows by `_uuid`, keeping the last occurrence in the place of
	 * the first, and give a row without a uuid a new one.
	 *
	 * Duplicates would make PostgreSQL refuse the upsert ("cannot affect row a
	 * second time"). BUG-DB-6: a row without a `_uuid` is persisted under a
	 * generated uuid instead of being dropped.
	 *
	 * @param array<int, array<string, mixed>> $rows The filtered rows.
	 *
	 * @return array<int, array<string, mixed>> The deduplicated rows, re-indexed.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function deduplicateByUuid(array $rows): array {
		$deduplicated = [];
		$seenUuids = [];
		foreach ($rows as $objectData) {
			$objectData = $this->withUuid(row: $objectData);
			$uuid = $objectData['_uuid'];
			if (isset($seenUuids[$uuid]) === true) {
				$deduplicated[$seenUuids[$uuid]] = $objectData;
				continue;
			}

			$seenUuids[$uuid] = count($deduplicated);
			$deduplicated[] = $objectData;
		}

		return array_values($deduplicated);
	}//end deduplicateByUuid()

	/**
	 * The row with a `_uuid`: a missing or empty one is generated, and logged.
	 *
	 * @param array $row The row.
	 *
	 * @return array The row with a non-empty `_uuid`.
	 */
	private function withUuid(array $row): array {
		$uuid = $row['_uuid'] ?? null;
		if ($uuid === null || $uuid === '') {
			$uuid = Uuid::v4()->toRfc4122();
			$row['_uuid'] = $uuid;
			$this->sql->logger->debug(
				message: '[MagicBulkHandler] Generated missing _uuid for bulk object',
				context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $uuid]
			);
		}

		return $row;
	}//end withUuid()

	/**
	 * Find which uuids exist before the upsert, so created and updated rows are
	 * told apart whatever their timestamps (CSV imports keep historical
	 * `_created` dates), and keep the full pre-update rows when the caller
	 * records an old-vs-new changeset.
	 *
	 * Only `_uuid` is selected when nothing reads the pre-update state: that
	 * read is answered from the `_uuid` index alone (Index Only Scan, measured
	 * 0.537 ms against 1.574 ms per 100 rows for `SELECT *` on 2.3 KB rows).
	 * A failed check is logged and leaves classification to the timestamps.
	 *
	 * @param MagicUpsertChunkRun $run The chunk being upserted.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function loadExistingRows(MagicUpsertChunkRun $run): void {
		try {
			$existsStmt = $this->sql->db->prepare($run->selectByUuidSql(columns: self::existsColumns(run: $run)));
			$existsStmt->execute(array_values($run->uuids));
			$this->recordExistingRows(run: $run, rows: $existsStmt->fetchAll());
			$this->logExistingRows(run: $run);
		} catch (\Exception $e) {
			$this->sql->logger->warning(
				message: '[MagicBulkHandler] Failed to check existing UUIDs, will use timestamp-based classification',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
		}//end try
	}//end loadExistingRows()

	/**
	 * The columns the existence check reads: every column when the run needs the pre-update state, else only the quoted `_uuid`.
	 *
	 * @param MagicUpsertChunkRun $run The chunk run.
	 *
	 * @return string The column list.
	 */
	private static function existsColumns(MagicUpsertChunkRun $run): string {
		$needsPreUpdateState = $run->needsPreUpdateState;
		$existsColumns = '*';
		if ($needsPreUpdateState === false) {
			$existsColumns = ['`_uuid`', '"_uuid"'][(int)$run->isPostgres];
		}

		return $existsColumns;
	}//end existsColumns()

	/**
	 * Mark the rows read back as existing, and keep them as the pre-update state when the run needs it.
	 *
	 * @param MagicUpsertChunkRun $run The chunk run.
	 * @param array $rows The existing rows read back.
	 *
	 * @return void
	 */
	private function recordExistingRows(MagicUpsertChunkRun $run, array $rows): void {
		$needsPreUpdateState = $run->needsPreUpdateState;
		foreach ($rows as $row) {
			$run->existingUuids[$row['_uuid']] = true;
			if ($needsPreUpdateState === true) {
				// Left empty on the narrow path: a changeset built from
				// uuid-only rows would read as "every field became null".
				$run->preUpdateRows[$row['_uuid']] = $row;
			}
		}
	}//end recordExistingRows()

	/**
	 * Log how many of the chunk's uuids already existed.
	 *
	 * @param MagicUpsertChunkRun $run The chunk being upserted.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function logExistingRows(MagicUpsertChunkRun $run): void {
		$this->sql->logger->debug(
			message: '[MagicBulkHandler] Pre-upsert UUID check',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'chunk' => $run->chunkNumber,
				'total_uuids' => count($run->uuids),
				'existing_uuids' => count($run->existingUuids),
				'new_uuids' => count($run->uuids) - count($run->existingUuids),
			]
		);
	}//end logExistingRows()

	/**
	 * Build and run the INSERT ... ON DUPLICATE KEY UPDATE (MySQL/MariaDB) or
	 * INSERT ... ON CONFLICT DO UPDATE (PostgreSQL) statement of the chunk.
	 *
	 * @param MagicUpsertChunkRun $run The chunk being upserted.
	 *
	 * @return void
	 *
	 * @throws \Exception When the statement fails; the failure is logged first.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-bulk-save-must-apply-the-same-slug-rules-as-a-single-save
	 */
	private function executeUpsertStatement(MagicUpsertChunkRun $run): void {
		[$valuesClause, $parameters] = $run->valuesAndParameters();
		$sql = $this->upsertSql(run: $run, valuesClause: $valuesClause);

		try {
			$stmt = $this->sql->db->prepare($sql);
			$stmt->execute($parameters);
			$this->logUpsertDone(run: $run, sql: $sql);
		} catch (\Exception $e) {
			$this->logUpsertFailure(run: $run, error: $e);
			throw $e;
		}
	}//end executeUpsertStatement()

	/**
	 * Record an executed upsert chunk, with the size and start of its SQL.
	 *
	 * @param MagicUpsertChunkRun $run The chunk run.
	 * @param string $sql The executed SQL.
	 *
	 * @return void
	 */
	private function logUpsertDone(MagicUpsertChunkRun $run, string $sql): void {
		$this->sql->logger->info(
			message: '[MagicBulkHandler] Executed UPSERT chunk',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'chunk' => $run->chunkNumber,
				'objects' => $run->objectCount,
				'table' => $run->tableName,
				'sql_size_kb' => round(strlen($sql) / 1024, 2),
				'sql_preview' => substr($sql, 0, 150),
			]
		);
	}//end logUpsertDone()

	/**
	 * Log a failed upsert statement.
	 *
	 * @param MagicUpsertChunkRun $run   The chunk being upserted.
	 * @param \Exception          $error The failure.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function logUpsertFailure(MagicUpsertChunkRun $run, \Exception $error): void {
		$this->sql->logger->error(
			message: '[MagicBulkHandler] UPSERT chunk failed',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'chunk' => $run->chunkNumber,
				'table' => $run->tableName,
				'error' => $error->getMessage(),
			]
		);
	}//end logUpsertFailure()

	/**
	 * The upsert statement of the chunk, in the dialect of its database.
	 *
	 * @param MagicUpsertChunkRun $run          The chunk being upserted.
	 * @param string              $valuesClause The VALUES rows of the chunk.
	 *
	 * An identical row is left unwritten on PostgreSQL and unstamped on MySQL, so
	 * it reads back as unchanged.
	 *
	 * @return string The statement.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MagicBulkUpsertSql is a stateless helper of pure functions.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-bulk-save-must-apply-the-same-slug-rules-as-a-single-save
	 * @spec openspec/specs/data-import-export/spec.md#requirement-import-must-support-duplicate-detection-and-upsert-idempotent-import
	 */
	private function upsertSql(MagicUpsertChunkRun $run, string $valuesClause): string {
		$sql = $this->upsertHead(run: $run, valuesClause: $valuesClause);
		$changed = $this->changedPredicate(run: $run);
		$sql .= implode(', ', $this->buildUpsertUpdateClauses(run: $run, changed: $changed));
		if ($run->isPostgres === true && $changed !== '') {
			// An identical row is not rewritten, so it keeps its `_updated` and reads back as unchanged.
			$sql .= ' WHERE ' . $changed;
		}

		return $sql;
	}//end upsertSql()

	/**
	 * The INSERT half of the upsert, up to the update clauses, in the dialect of the database.
	 *
	 * @param MagicUpsertChunkRun $run          The chunk being upserted.
	 * @param string              $valuesClause The VALUES rows of the chunk.
	 *
	 * @return string The statement head.
	 */
	private function upsertHead(MagicUpsertChunkRun $run, string $valuesClause): string {
		if ($run->isPostgres === true) {
			return "INSERT INTO \"{$run->fullTableName}\" ({$run->quotedColumnList()}) VALUES " . $valuesClause
				.' ON CONFLICT (_uuid) DO UPDATE SET ';
		}

		return "INSERT INTO `{$run->fullTableName}` ({$run->quotedColumnList()}) VALUES " . $valuesClause
			.' ON DUPLICATE KEY UPDATE ';
	}//end upsertHead()

	/**
	 * The predicate that tells a changed row from an identical one.
	 *
	 * @param MagicUpsertChunkRun $run The chunk being upserted.
	 *
	 * @return string The predicate, or '' when there is nothing to compare.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MagicBulkUpsertSql is a stateless helper of pure functions.
	 */
	private function changedPredicate(MagicUpsertChunkRun $run): string {
		return MagicBulkUpsertSql::changedPredicate(
			columns: array_values(array_diff($run->columns, ['_updated', ...self::COLUMNS_KEPT_ON_UPDATE])),
			isPostgres: $run->isPostgres,
			fullTableName: $run->fullTableName,
			freezeSlug: ($this->managedSlugTables[$run->tableName] ?? false)
		);
	}//end changedPredicate()

	/**
	 * The SET clauses of the upsert's update half.
	 *
	 * COLUMNS_KEPT_ON_UPDATE are never updated: an existing row keeps the version
	 * it reached, so a re-import does not walk it back to the starting version the
	 * INSERT half stamps on a new row, and it keeps its owner and organisation.
	 *
	 * @param MagicUpsertChunkRun $run     The chunk being upserted.
	 * @param string              $changed The row-changed predicate; guards the MySQL `_updated` stamp.
	 *
	 * @return array<int, string> The clauses.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MagicBulkUpsertSql is a stateless helper of pure functions.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-bulk-save-must-apply-the-same-slug-rules-as-a-single-save
	 */
	private function buildUpsertUpdateClauses(MagicUpsertChunkRun $run, string $changed=''): array {
		$updateClauses = [];
		if ($run->isPostgres === false && in_array('_updated', $run->columns, true) === true) {
			// First, so it compares against the stored values before they are overwritten.
			$updateClauses[] = MagicBulkUpsertSql::conditionalTouchClause(changed: $changed);
		}

		foreach ($run->columns as $column) {
			if ($this->isUpdatedOnConflict(run: $run, column: $column) === true) {
				$updateClauses[] = $this->updateClauseFor(run: $run, column: $column);
			}
		}

		return $updateClauses;
	}//end buildUpsertUpdateClauses()

	/**
	 * Whether the update half sets this column: never a column kept on update,
	 * and `_updated` only on PostgreSQL (MySQL stamps it through the touch clause).
	 *
	 * @param MagicUpsertChunkRun $run    The chunk being upserted.
	 * @param string              $column The column.
	 *
	 * @return bool True when the column gets a SET clause.
	 */
	private function isUpdatedOnConflict(MagicUpsertChunkRun $run, string $column): bool {
		if (in_array($column, self::COLUMNS_KEPT_ON_UPDATE, true) === true) {
			return false;
		}

		return ($column !== '_updated' || $run->isPostgres === true);
	}//end isUpdatedOnConflict()

	/**
	 * The SET clause of one column; a managed slug stays frozen.
	 *
	 * @param MagicUpsertChunkRun $run    The chunk being upserted.
	 * @param string              $column The column.
	 *
	 * @return string The clause.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MagicBulkUpsertSql is a stateless helper of pure functions.
	 */
	private function updateClauseFor(MagicUpsertChunkRun $run, string $column): string {
		$freezeSlug = ($this->managedSlugTables[$run->tableName] ?? false);

		return match ($column === '_slug' && $freezeSlug === true) {
			true => MagicBulkUpsertSql::frozenSlugClause(isPostgres: $run->isPostgres, fullTableName: $run->fullTableName),
			false => MagicBulkUpsertSql::updateClause(column: $column, isPostgres: $run->isPostgres),
		};
	}//end updateClauseFor()

	/**
	 * Read the written rows back and classify each one.
	 *
	 * A uuid that did not exist before is `created`; one that did is `updated`
	 * when its `_updated` is at or after the operation start, else `unchanged`.
	 * An updated row carries its pre-update row for the audit changeset.
	 *
	 * @param MagicUpsertChunkRun $run The chunk being upserted.
	 *
	 * @return array<int, array<string, mixed>> The classified rows.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function readBackClassified(MagicUpsertChunkRun $run): array {
		$stmt = $this->sql->db->prepare($run->selectByUuidSql(columns: '*'));
		$stmt->execute(array_values($run->uuids));

		$completeObjects = [];
		foreach ($stmt->fetchAll() as $obj) {
			$completeObjects[] = $run->classify(obj: $obj);
		}

		$this->logClassification(run: $run, completeObjects: $completeObjects);
		return $completeObjects;
	}//end readBackClassified()

	/**
	 * Record how the read-back rows of a chunk were classified.
	 *
	 * @param MagicUpsertChunkRun $run The chunk run.
	 * @param array $completeObjects The classified rows.
	 *
	 * @return void
	 */
	private function logClassification(MagicUpsertChunkRun $run, array $completeObjects): void {
		$this->sql->logger->info(
			message: '[MagicBulkHandler] Classification complete (using pre-upsert UUID check)',
			context: $this->classificationContext(run: $run, completeObjects: $completeObjects)
		);
	}//end logClassification()

	/**
	 * The log context of a chunk's classification: what was asked, returned and how it was classified.
	 *
	 * @param MagicUpsertChunkRun $run             The chunk run.
	 * @param array               $completeObjects The classified rows.
	 *
	 * @return array<string, mixed> The context.
	 */
	private function classificationContext(MagicUpsertChunkRun $run, array $completeObjects): array {
		$counts = array_count_values(array_column($completeObjects, 'object_status'));

		return [
			'file' => __FILE__,
			'line' => __LINE__,
			'chunk' => $run->chunkNumber,
			'uuids_requested' => count($run->uuids),
			'objects_returned' => count($completeObjects),
			'created' => $counts['created'] ?? 0,
			'updated' => $counts['updated'] ?? 0,
			'unchanged' => $counts['unchanged'] ?? 0,
		];
	}//end classificationContext()

	/**
	 * Get list of columns that exist in a table
	 *
	 * @param string $tableName The table name
	 *
	 * @return array List of column names
	 *
	 * @psalm-return list<mixed>
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md#requirement-the-catalogue-of-a-magic-table-is-read-on-sqlite-too
	 */
	private function getTableColumns(string $tableName): array {
		try {
			$columns = $this->readTableColumns(tableName: $tableName);
			$this->sql->logger->debug(
				message: '[MagicBulkHandler] Retrieved columns',
				context: ['file' => __FILE__, 'line' => __LINE__, 'table' => $tableName, 'columns' => $columns]
			);

			return $columns;
		} catch (\Exception $e) {
			return $this->noTableColumns(tableName: $tableName, error: $e);
		}
	}//end getTableColumns()

	/**
	 * Log a failed column read and answer no columns.
	 *
	 * @param string     $tableName The table name.
	 * @param \Exception $error     Why the read failed.
	 *
	 * @return array<int, mixed> An empty list.
	 */
	private function noTableColumns(string $tableName, \Exception $error): array {
		$this->sql->logger->error(
			message: '[MagicBulkHandler] Failed to get table columns',
			context: ['file' => __FILE__, 'line' => __LINE__, 'table' => $tableName, 'error' => $error->getMessage()]
		);
		return [];
	}//end noTableColumns()

	/**
	 * Read the column names of a table from the database catalogue.
	 *
	 * @param string $tableName The bare table name.
	 *
	 * @return array<int, mixed> The column names.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SqliteCatalogue::appliesTo is a pure platform check.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md#requirement-the-catalogue-of-a-magic-table-is-read-on-sqlite-too
	 */
	private function readTableColumns(string $tableName): array {
		$platform = $this->sql->db->getDatabasePlatform();
		$isPostgres = $platform instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform;

		// Get full table name with the configured database prefix.
		$fullTableName = $this->getFullTableName(tableName: $tableName);
		if (SqliteCatalogue::appliesTo(db: $this->sql->db) === true) {
			return array_column((new SqliteCatalogue(db: $this->sql->db))->columns(fullTableName: $fullTableName), 'column_name');
		}

		[$sql, $stmtParams, $columnKey] = self::columnsQuery(isPostgres: $isPostgres, fullTableName: $fullTableName);
		$stmt = $this->sql->db->prepare($sql);
		$stmt->execute($stmtParams);

		return self::fetchColumn(stmt: $stmt, columnKey: $columnKey);
	}//end readTableColumns()

	/**
	 * The query that lists a table's columns.
	 *
	 * SHOW COLUMNS without parameters on MySQL/MariaDB, information_schema with the prefixed table name on PostgreSQL.
	 *
	 * @param bool $isPostgres Whether the platform is PostgreSQL.
	 * @param string $fullTableName The prefixed table name.
	 *
	 * @return array{0: string, 1: array<int, string>, 2: string} The SQL, its parameters and the key of the column name.
	 */
	private static function columnsQuery(bool $isPostgres, string $fullTableName): array {
		return match ($isPostgres) {
			false => ["SHOW COLUMNS FROM `$fullTableName`", [], 'Field'],
			true => [
				"SELECT column_name
                        FROM information_schema.columns
                        WHERE table_name = ? AND table_schema = 'public'",
				[$fullTableName],
				'column_name',
			],
		};
	}//end columnsQuery()

	/**
	 * One field of every row an executed statement returns.
	 *
	 * @param IPreparedStatement $stmt The executed statement.
	 * @param string $columnKey The key of the field.
	 *
	 * @return array<int, mixed> The fields, in row order.
	 */
	private static function fetchColumn(IPreparedStatement $stmt, string $columnKey): array {
		$columns = [];
		$row = $stmt->fetch();
		while ($row !== false) {
			$columns[] = $row[$columnKey];
			$row = $stmt->fetch();
		}

		return $columns;
	}//end fetchColumn()

	/**
	 * Format a datetime value to MySQL-compatible format
	 *
	 * Converts ISO 8601 datetime strings (with 'T' and timezone) to MySQL format (Y-m-d H:i:s).
	 *
	 * @param mixed $value The datetime value (string, DateTime object, or null)
	 * @param string|null $default Default value if conversion fails
	 *
	 * @return string|null Formatted datetime string or default value
	 */
	private function formatDateTimeForDatabase(mixed $value, ?string $default): ?string {
		// Delegate to DateTimeNormalizer — empty/whitespace/null input returns null
		// instead of silently becoming "now" via PHP's new DateTime('').
		$formatted = $this->dateTimeNormalizer->formatForDatabase($value);
		return $formatted ?? $default;
	}//end formatDateTimeForDatabase()

	/**
	 * Normalise a date/date-time property, matching the non-bulk path
	 * (MagicMapper::prepareObjectDataForTable()). Shares one `datetime` column
	 * for both formats; see DateTimeNormalizer::formatForDatabase()/
	 * formatDateForDatabase() for the offset-handling difference. Anything else
	 * passes through unchanged.
	 *
	 * @param mixed $value The raw property value.
	 * @param mixed $propertyFormat The schema property's `format`, if any; any
	 *                              non-string (malformed schema) passes through.
	 *
	 * @return mixed The normalised value, or $value unchanged when not applicable.
	 */
	private function normalizeDateProperty(mixed $value, mixed $propertyFormat): mixed {
		if (in_array($propertyFormat, ['date-time', 'date'], true) === false || $value === null) {
			return $value;
		}

		if ($value instanceof \DateTimeInterface === false && is_string($value) === false) {
			return $value;
		}

		return match ($propertyFormat) {
			'date' => $this->dateTimeNormalizer->formatDateForDatabase($value),
			default => $this->dateTimeNormalizer->formatForDatabase($value),
		};
	}//end normalizeDateProperty()

	/**
	 * Hard-delete every row of a register+schema table whose `_expires` has passed.
	 *
	 * The counterpart of a raw append: rows written through `bulkUpsert()` with an
	 * expiry carry no audit trail, so there is nothing to tombstone and nothing to
	 * soft-delete. They are simply removed. Rows with a NULL `_expires` are never
	 * touched, and the comparison is done by the database clock (`NOW()`), the
	 * same clock that `SearchTrailMapper::clearLogs()` sweeps by, so a PHP/DB
	 * timezone mismatch cannot widen the window.
	 *
	 * @param Register $register  The register context.
	 * @param Schema   $schema    The schema context.
	 * @param string   $tableName The bare (unprefixed) table name to sweep.
	 *
	 * @return int The number of rows removed.
	 *
	 * @throws \OCP\DB\Exception If the delete fails.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-raw-append-for-high-volume-writers
	 */
	public function purgeExpired(Register $register, Schema $schema, string $tableName): int {
		return $this->purgeExpiredRows(table: new RegisterSchema(register: $register, schema: $schema), tableName: $tableName);
	}//end purgeExpired()

	/**
	 * Hard-delete every row of a register+schema table whose `_expires` has passed.
	 *
	 * See purgeExpired() for why the rows are removed rather than soft-deleted
	 * and why the database clock decides. A row with any value in one of the
	 * PURGE_KEEPING_COLUMNS the table has is kept; when the table's columns cannot
	 * be read, nothing is purged.
	 *
	 * @param RegisterSchema $table     The register and schema whose rows are swept.
	 * @param string         $tableName The bare (unprefixed) table name to sweep.
	 *
	 * @return int The number of rows removed.
	 *
	 * @throws \OCP\DB\Exception If the delete fails.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-raw-append-for-high-volume-writers
	 */
	public function purgeExpiredRows(RegisterSchema $table, string $tableName): int {
		$columns = $this->purgeColumns(tableName: $tableName);
		if ($columns === []) {
			return 0;
		}

		$qb = $this->expiredRowsDelete(table: $table, tableName: $tableName);
		$this->keepRowsWithValueIn(qb: $qb, columns: $columns);

		$purged = $qb->executeStatement();
		if ($purged > 0) {
			$this->objectIndex?->resync(tableName: $tableName);
		}

		$this->logPurge(table: $table, where: ['table' => $tableName, 'purged' => $purged]);
		return $purged;
	}//end purgeExpiredRows()

	/**
	 * The columns of the table to purge; when they cannot be read the purge is skipped, and that is logged.
	 *
	 * @param string $tableName The table name.
	 *
	 * @return array<int, string> The columns, empty when they could not be read.
	 */
	private function purgeColumns(string $tableName): array {
		$columns = $this->getTableColumns(tableName: $tableName);
		if ($columns === []) {
			$this->sql->logger->warning(
				message: '[MagicBulkHandler] Skipped the expiry purge: the table columns could not be read',
				context: ['file' => __FILE__, 'line' => __LINE__, 'table' => $tableName]
			);
		}

		return $columns;
	}//end purgeColumns()

	/**
	 * Record a purge: info, not debug, since this is destruction and the count is the only record of it.
	 *
	 * @param RegisterSchema       $table The register and schema of the table.
	 * @param array<string, mixed> $where The table name and the number of rows purged.
	 *
	 * @return void
	 */
	private function logPurge(RegisterSchema $table, array $where): void {
		$this->sql->logger->info(
			message: '[MagicBulkHandler] Purged expired raw rows',
			context: array_merge(
				['file' => __FILE__, 'line' => __LINE__, 'register' => $table->register->getId(), 'schema' => $table->schema->getId()],
				$where
			)
		);
	}//end logPurge()

	/**
	 * The DELETE of a register+schema table's rows whose `_expires` has passed, by the database clock.
	 *
	 * @param RegisterSchema $table     The register and schema whose rows are swept.
	 * @param string         $tableName The bare (unprefixed) table name to sweep.
	 *
	 * @return IQueryBuilder The delete, ready for further conditions.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-raw-append-for-high-volume-writers
	 */
	private function expiredRowsDelete(RegisterSchema $table, string $tableName): IQueryBuilder {
		$qb = $this->sql->db->getQueryBuilder();
		$qb->delete($tableName)
			->where($qb->expr()->eq('_register', $qb->createNamedParameter($table->register->getId(), IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('_schema', $qb->createNamedParameter($table->schema->getId(), IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->isNotNull('_expires'))
			->andWhere($qb->expr()->lt('_expires', $qb->createFunction('NOW()')));

		return $qb;
	}//end expiredRowsDelete()

	/**
	 * Keep every row with a value in one of the PURGE_KEEPING_COLUMNS the table has.
	 *
	 * @param IQueryBuilder     $qb      The delete.
	 * @param array<int, mixed> $columns The columns of the table.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-raw-append-for-high-volume-writers
	 */
	private function keepRowsWithValueIn(IQueryBuilder $qb, array $columns): void {
		foreach (self::PURGE_KEEPING_COLUMNS as $keeping) {
			if (in_array($keeping, $columns, true) === true) {
				$qb->andWhere($qb->expr()->isNull($keeping));
			}
		}
	}//end keepRowsWithValueIn()
}//end class
