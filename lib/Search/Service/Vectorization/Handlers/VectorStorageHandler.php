<?php

/**
 * Vector Storage Handler
 *
 * Handles storing vector embeddings in the database (serialized-BLOB storage of
 * record plus an opportunistic PostgreSQL pgvector fast-path column).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Vectorization\Handlers
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Vectorization\Handlers;

use Exception;
use OCA\OpenRegister\Search\Service\Vectorization\EmbeddingCodec;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * VectorStorageHandler
 *
 * Responsible for storing vector embeddings in the PostgreSQL database.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Vectorization\Handlers
 */
class VectorStorageHandler implements VectorStorageHandlerInterface {
	/**
	 * Constructor
	 *
	 * @param IDBConnection $db Database connection
	 * @param PgVectorPlatform $pgVector pgvector fast-path capability helper
	 * @param LoggerInterface $logger PSR-3 logger
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly PgVectorPlatform $pgVector,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Store vector embedding in the database
	 *
	 * PostgreSQL is the sole vector storage backend.
	 *
	 * @param StoredVector $vector The entity, its embedding and its chunk position
	 *
	 * @return int The ID of the inserted vector
	 *
	 * @throws \Exception If storage fails
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	#[\Override]
	public function storeVector(StoredVector $vector): int {
		return $this->storeVectorInDatabase(vector: $vector);
	}//end storeVector()

	/**
	 * Store vector embedding in database
	 *
	 * @param StoredVector $vector The entity, embedding, model and chunk to store.
	 *
	 * @return int The ID of the inserted vector
	 *
	 * @throws \Exception If storage fails
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	private function storeVectorInDatabase(StoredVector $vector): int {
		$this->logStoring(vector: $vector);

		try {
			$vectorId = $this->insertVector(vector: $vector);

			// Additive pgvector dual-write (hybrid-document-search, decision 1): the
			// fast-path column is filled when it fits; the BLOB stays the storage of record.
			$this->populateVectorColumn(vectorId: $vectorId, embedding: $vector->embedding);
			$this->logStored(vector: $vector, vectorId: $vectorId);

			return $vectorId;
		} catch (Exception $e) {
			$this->logStoreFailure(vector: $vector, error: $e);
			throw new Exception('Vector storage failed: ' . $e->getMessage());
		}//end try
	}//end storeVectorInDatabase()

	/**
	 * Insert the vector row.
	 *
	 * @param StoredVector $vector The vector to insert.
	 *
	 * @return int The ID of the inserted row.
	 */
	private function insertVector(StoredVector $vector): int {
		$qb = $this->db->getQueryBuilder();
		$qb->insert('openregister_vectors')
			->values(values: $this->rowValues(qb: $qb, vector: $vector))
			->executeStatement();

		return $qb->getLastInsertId();
	}//end insertVector()

	/**
	 * The bound columns of one vector row.
	 *
	 * @param IQueryBuilder $qb     The insert being built.
	 * @param StoredVector  $vector The vector to insert.
	 *
	 * @return array<string, mixed> The column values.
	 */
	private function rowValues(IQueryBuilder $qb, StoredVector $vector): array {
		return $this->chunkValues(qb: $qb, vector: $vector) + $this->embeddingValues(qb: $qb, vector: $vector);
	}//end rowValues()

	/**
	 * The bound columns that say which chunk of which entity the row holds.
	 *
	 * @param IQueryBuilder $qb     The insert being built.
	 * @param StoredVector  $vector The vector to insert.
	 *
	 * @return array<string, mixed> entity_type, entity_id, chunk_index, total_chunks and chunk_text.
	 */
	private function chunkValues(IQueryBuilder $qb, StoredVector $vector): array {
		return [
			'entity_type' => $qb->createNamedParameter($vector->entityType),
			'entity_id' => $qb->createNamedParameter($vector->entityId),
			'chunk_index' => $qb->createNamedParameter($vector->chunkIndex, \PDO::PARAM_INT),
			'total_chunks' => $qb->createNamedParameter($vector->totalChunks, \PDO::PARAM_INT),
			'chunk_text' => $qb->createNamedParameter($this->sanitizedChunkText(vector: $vector)),
		];
	}//end chunkValues()

	/**
	 * The bound columns of the embedding itself, its metadata and the row's timestamps.
	 *
	 * @param IQueryBuilder $qb     The insert being built.
	 * @param StoredVector  $vector The vector to insert.
	 *
	 * @return array<string, mixed> embedding, embedding_model, embedding_dimensions, metadata, created_at and updated_at.
	 */
	private function embeddingValues(IQueryBuilder $qb, StoredVector $vector): array {
		return [
			'embedding' => $qb->createNamedParameter(EmbeddingCodec::encode(embedding: $vector->embedding), \PDO::PARAM_LOB),
			'embedding_model' => $qb->createNamedParameter($vector->model),
			'embedding_dimensions' => $qb->createNamedParameter($vector->dimensions, \PDO::PARAM_INT),
			'metadata' => $qb->createNamedParameter($this->metadataJson(vector: $vector)),
			'created_at' => $qb->createNamedParameter(date('Y-m-d H:i:s')),
			'updated_at' => $qb->createNamedParameter(date('Y-m-d H:i:s')),
		];
	}//end embeddingValues()

	/**
	 * The metadata as JSON, or null when there is none.
	 *
	 * @param StoredVector $vector The vector.
	 *
	 * @return string|false|null The JSON, false when it cannot be encoded, or null.
	 */
	private function metadataJson(StoredVector $vector): string|false|null {
		if (empty($vector->metadata) === true) {
			return null;
		}

		return json_encode($vector->metadata);
	}//end metadataJson()

	/**
	 * The embedded text made safe for UTF-8 storage, or null when there is none.
	 *
	 * @param StoredVector $vector The vector.
	 *
	 * @return string|null The text.
	 */
	private function sanitizedChunkText(StoredVector $vector): ?string {
		if ($vector->chunkText === null) {
			return null;
		}

		return $this->sanitizeText(text: $vector->chunkText);
	}//end sanitizedChunkText()

	/**
	 * Log that a vector is about to be stored.
	 *
	 * @param StoredVector $vector The vector.
	 *
	 * @return void
	 */
	private function logStoring(StoredVector $vector): void {
		$this->logger->debug(
			message: '[VectorStorageHandler] Storing vector in database',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				...$this->entityContext(vector: $vector),
				'chunk_index' => $vector->chunkIndex,
				'dimensions' => $vector->dimensions,
			]
		);
	}//end logStoring()

	/**
	 * Log that a vector was stored.
	 *
	 * @param StoredVector $vector   The vector.
	 * @param int          $vectorId The ID of the inserted row.
	 *
	 * @return void
	 */
	private function logStored(StoredVector $vector, int $vectorId): void {
		$this->logger->info(
			message: '[VectorStorageHandler] Vector stored successfully in database',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'vector_id' => $vectorId,
				...$this->entityContext(vector: $vector),
			]
		);
	}//end logStored()

	/**
	 * Log that storing a vector failed.
	 *
	 * @param StoredVector $vector The vector.
	 * @param Exception    $error  The failure.
	 *
	 * @return void
	 */
	private function logStoreFailure(StoredVector $vector, Exception $error): void {
		$this->logger->error(
			message: '[VectorStorageHandler] Failed to store vector in database',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'error' => $error->getMessage(),
				...$this->entityContext(vector: $vector),
			]
		);
	}//end logStoreFailure()

	/**
	 * The entity a vector belongs to, as log context.
	 *
	 * @param StoredVector $vector The vector.
	 *
	 * @return array{entity_type: string, entity_id: string} The context.
	 */
	private function entityContext(StoredVector $vector): array {
		return [
			'entity_type' => $vector->entityType,
			'entity_id' => $vector->entityId,
		];
	}//end entityContext()

	/**
	 * Upsert the pgvector ANN sidecar row for a stored vector.
	 *
	 * PostgreSQL + matching configured dimension only (hybrid-document-search,
	 * decision 2): vectors whose embedding dimension does not match the
	 * sidecar's declared dimension get no sidecar row and keep being served by
	 * the PHP-cosine fallback. Failures are logged, never fatal — the BLOB
	 * write is the durable storage of record.
	 *
	 * @param int $vectorId Vector row id
	 * @param array $embedding Embedding (array of floats)
	 *
	 * @return bool True when the sidecar row was written
	 *
	 * @spec openspec/changes/archive/2026-10-05-hybrid-document-search/tasks.md#2.1
	 */
	private function populateVectorColumn(int $vectorId, array $embedding): bool {
		$columnDimension = $this->pgVector->getVectorColumnDimension();

		if ($columnDimension === null || count($embedding) !== $columnDimension) {
			return false;
		}

		try {
			$this->upsertSidecarRow(vectorId: $vectorId, embedding: $embedding);

			return true;
		} catch (Exception $e) {
			$this->logSidecarWriteFailure(vectorId: $vectorId, error: $e);

			return false;
		}//end try
	}//end populateVectorColumn()

	/**
	 * Insert or replace a vector's pgvector ANN sidecar row.
	 *
	 * @param int   $vectorId  Vector row id
	 * @param array $embedding Embedding (array of floats), of the sidecar's dimension
	 *
	 * @return void
	 *
	 * @throws Exception When the write fails.
	 */
	private function upsertSidecarRow(int $vectorId, array $embedding): void {
		$this->db->executeStatement(
			'INSERT INTO ' . PgVectorPlatform::SIDECAR_TABLE . ' (vector_id, embedding) '
			. 'VALUES (?, ?::vector) '
			. 'ON CONFLICT (vector_id) DO UPDATE SET embedding = EXCLUDED.embedding',
			[(string)$vectorId, $this->pgVector->formatVector($embedding)]
		);
	}//end upsertSidecarRow()

	/**
	 * Log a failed sidecar write; the BLOB row stays the storage of record.
	 *
	 * @param int       $vectorId Vector row id
	 * @param Exception $error    Why the write failed
	 *
	 * @return void
	 */
	private function logSidecarWriteFailure(int $vectorId, Exception $error): void {
		$this->logger->warning(
			message: '[VectorStorageHandler] Failed to write pgvector ANN sidecar row',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'vector_id' => $vectorId,
				'error' => $error->getMessage(),
			]
		);
	}//end logSidecarWriteFailure()

	/**
	 * Warm-up backfill: convert existing BLOB rows to pgvector ANN sidecar rows.
	 *
	 * Job-only warm-up (DECIDED 2026-07-06): the migration creates the sidecar
	 * table and index only; this method — driven by ChunkVectorizationJob —
	 * converts existing rows in bounded batches, selecting vectors WITHOUT a
	 * sidecar row (the sidecar equivalent of `embedding_vector IS NULL`) whose
	 * stored dimension matches the sidecar's declared dimension (idempotent:
	 * converted rows drop out of the selection). Rows with an unparseable BLOB
	 * are logged and skipped; the `$afterId` cursor lets the caller make
	 * progress past persistently-failing rows.
	 *
	 * @param int $batchSize Maximum rows to process in this call
	 * @param int $afterId Only process rows with id > this cursor
	 *
	 * @return array{converted: int, failed: int, last_id: int, remaining: int}
	 *
	 * @spec openspec/changes/archive/2026-10-05-hybrid-document-search/tasks.md#2.2
	 */
	#[\Override]
	public function backfillEmbeddingVectors(int $batchSize = 100, int $afterId = 0): array {
		$tally = $this->emptyTally(afterId: $afterId);

		$columnDimension = $this->pgVector->getVectorColumnDimension();

		if ($columnDimension === null) {
			return $tally;
		}

		try {
			$rows  = $this->selectBackfillRows(batchSize: $batchSize, afterId: $afterId);
			$tally = array_replace($tally, $this->tallyRows(rows: $rows, columnDimension: $columnDimension));
			$tally['remaining'] = $this->countRemainingBackfill(columnDimension: $columnDimension);
			return $tally;
		} catch (Exception $e) {
			return $this->failedBatch(tally: $tally, error: $e);
		}//end try
	}//end backfillEmbeddingVectors()

	/**
	 * The tally of a batch the database failed on: logged, and nothing counted as remaining.
	 *
	 * @param array{converted: int, failed: int, last_id: int, remaining: int} $tally The tally so far.
	 * @param Exception                                                         $error The failure.
	 *
	 * @return array{converted: int, failed: int, last_id: int, remaining: int} The tally with `remaining` 0.
	 */
	private function failedBatch(array $tally, Exception $error): array {
		$this->logBackfillFailure(error: $error);
		$tally['remaining'] = 0;

		return $tally;
	}//end failedBatch()

	/**
	 * Convert a batch of BLOB rows and count the outcomes.
	 *
	 * Never throws: backfillRow() logs and counts a row it cannot convert.
	 *
	 * @param array<int, array<string, mixed>> $rows            The selected vector rows, in id order.
	 * @param int                              $columnDimension Sidecar column dimension.
	 *
	 * @return array{converted: int, failed: int, last_id?: int} The counts, and the last row's id when there was a row.
	 */
	private function tallyRows(array $rows, int $columnDimension): array {
		$tally = ['converted' => 0, 'failed' => 0];
		foreach ($rows as $row) {
			$tally['last_id'] = (int)$row['id'];
			$tally[$this->backfillRow(row: $row, columnDimension: $columnDimension)]++;
		}

		return $tally;
	}//end tallyRows()

	/**
	 * The tally of a backfill batch before any row is processed.
	 *
	 * @param int $afterId The cursor the batch starts after
	 *
	 * @return array{converted: int, failed: int, last_id: int, remaining: int}
	 */
	private function emptyTally(int $afterId): array {
		return [
			'converted' => 0,
			'failed' => 0,
			'last_id' => $afterId,
			'remaining' => 0,
		];
	}//end emptyTally()

	/**
	 * Log a failed warm-up backfill batch.
	 *
	 * @param Exception $error Why the batch failed
	 *
	 * @return void
	 */
	private function logBackfillFailure(Exception $error): void {
		$this->logger->error(
			message: '[VectorStorageHandler] pgvector warm-up backfill batch failed',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'error' => $error->getMessage(),
			]
		);
	}//end logBackfillFailure()

	/**
	 * Select the next batch of sidecar-less, dimension-matched vector rows.
	 *
	 * Only called once the sidecar column dimension is known.
	 *
	 * @param int $batchSize Maximum rows to select
	 * @param int $afterId   Only rows with id > this cursor
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function selectBackfillRows(int $batchSize, int $afterId): array {
		$columnDimension = (int)$this->pgVector->getVectorColumnDimension();
		$sidecar = PgVectorPlatform::SIDECAR_TABLE;
		$result = $this->db->executeQuery(
			'SELECT v.id, v.embedding FROM *PREFIX*openregister_vectors v '
			. "LEFT JOIN $sidecar a ON a.vector_id = v.id "
			. 'WHERE a.vector_id IS NULL AND v.embedding_dimensions = ? AND v.id > ? '
			. 'ORDER BY v.id ASC LIMIT ' . ((int)$batchSize),
			[(string)$columnDimension, (string)$afterId]
		);
		$rows = $result->fetchAll();
		$result->closeCursor();

		return $rows;
	}//end selectBackfillRows()

	/**
	 * Count the vector rows still lacking a sidecar row.
	 *
	 * @param int $columnDimension Sidecar column dimension
	 *
	 * @return int
	 */
	private function countRemainingBackfill(int $columnDimension): int {
		$sidecar = PgVectorPlatform::SIDECAR_TABLE;
		$remainingResult = $this->db->executeQuery(
			'SELECT COUNT(*) FROM *PREFIX*openregister_vectors v '
			. "LEFT JOIN $sidecar a ON a.vector_id = v.id "
			. 'WHERE a.vector_id IS NULL AND v.embedding_dimensions = ?',
			[(string)$columnDimension]
		);
		$remaining = (int)$remainingResult->fetchOne();
		$remainingResult->closeCursor();

		return $remaining;
	}//end countRemainingBackfill()

	/**
	 * Convert one BLOB row into a sidecar row.
	 *
	 * @param array<string, mixed> $row Vector row (id, embedding)
	 * @param int $columnDimension Sidecar column dimension
	 *
	 * @return string The tally key: 'converted' or 'failed'
	 */
	private function backfillRow(array $row, int $columnDimension): string {
		$embedding = $this->decodeEmbeddingBlob(blob: $row['embedding']);

		if (is_array($embedding) === false || count($embedding) !== $columnDimension) {
			$this->logUnparseableBlob(vectorId: $row['id']);

			return 'failed';
		}

		// A false populate result was logged by populateVectorColumn already.
		if ($this->populateVectorColumn(vectorId: (int)$row['id'], embedding: $embedding) === true) {
			return 'converted';
		}

		return 'failed';
	}//end backfillRow()

	/**
	 * Log a vector row skipped by the backfill because its BLOB does not decode to a matching embedding.
	 *
	 * @param mixed $vectorId The row's id, as selected
	 *
	 * @return void
	 */
	private function logUnparseableBlob(mixed $vectorId): void {
		$this->logger->warning(
			message: '[VectorStorageHandler] Skipping backfill for unparseable embedding BLOB',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'vector_id' => $vectorId,
			]
		);
	}//end logUnparseableBlob()

	/**
	 * Decode a stored embedding BLOB: JSON, or the legacy PHP-serialized form (EmbeddingCodec).
	 *
	 * @param mixed $blob Raw column value
	 *
	 * @return mixed The decoded value, false when undecodable
	 */
	private function decodeEmbeddingBlob(mixed $blob): mixed {
		return EmbeddingCodec::decode(stored: $blob) ?? false;
	}//end decodeEmbeddingBlob()

	/**
	 * Sanitize text to prevent UTF-8 encoding errors
	 *
	 * Removes invalid UTF-8 sequences and problematic control characters.
	 *
	 * @param string $text Text to sanitize
	 *
	 * @return string Sanitized text safe for UTF-8 storage
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	private function sanitizeText(string $text): string {
		// Step 1: Remove invalid UTF-8 sequences.
		$text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');

		// Step 2: Remove NULL bytes and other problematic control characters.
		$text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text);

		// Step 3: Replace any remaining invalid UTF-8 with replacement character.
		$text = iconv('UTF-8', 'UTF-8//IGNORE', $text);

		// Step 4: Normalize whitespace.
		$text = preg_replace('/\s+/u', ' ', $text);

		return trim($text);
	}//end sanitizeText()
}//end class
