<?php

/**
 * Vector KNN Search
 *
 * The index-backed pgvector K-nearest-neighbour path of the vector search: the SQL over the ANN
 * sidecar, its entity filters, and its rows as search results.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Vectorization\Handlers
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-view-based-search-composition
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Vectorization\Handlers;

use Exception;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * The primary semantic-search path on PostgreSQL with a populated pgvector ANN sidecar.
 *
 * Returns null whenever the path is unavailable, so the caller falls back to the PHP cosine scan.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-view-based-search-composition
 */
final class VectorKnnSearch {

	/**
	 * KNN filter columns and the SQL parameter name each one binds.
	 */
	public const KNN_PARAMETER_NAMES = [
		'entity_type' => 'entityType',
		'entity_id' => 'entityId',
	];

	/**
	 * Constructor
	 *
	 * @param IDBConnection    $db       Database connection
	 * @param PgVectorPlatform $pgVector pgvector fast-path capability helper
	 * @param LoggerInterface  $logger   PSR-3 logger
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly PgVectorPlatform $pgVector,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Index-backed SQL KNN search on PostgreSQL via pgvector.
	 *
	 * Executes `ORDER BY a.embedding <=> :queryVector LIMIT :limit`
	 * (cosine-distance operator, ascending = most similar first) against the
	 * HNSW index on the `openregister_vec_ann` sidecar table (joined to the
	 * main vectors table for entity data), honouring `entity_type` /
	 * `entity_id` filters as WHERE predicates. Returns null when the fast path
	 * is unavailable (non-Postgres platform, missing sidecar, or
	 * query/sidecar dimension mismatch) or when the KNN query itself fails —
	 * the caller then uses the PHP fallback.
	 *
	 * @param VectorQuery $query The query embedding, limit and filters (entity_type, entity_id)
	 *
	 * @return array<int,array<string,mixed>>|null Results, or null when unavailable
	 *
	 * @spec openspec/changes/archive/2026-10-05-hybrid-document-search/tasks.md#3.1
	 */
	public function search(VectorQuery $query): ?array {
		$columnDimension = $this->pgVector->getVectorColumnDimension();

		if ($columnDimension === null || count($query->embedding) !== $columnDimension) {
			return null;
		}

		$rows = $this->knnRows(statement: $this->knnStatement(query: $query));
		if ($rows === null) {
			return null;
		}

		return array_map(fn (array $row): array => $this->knnResult(row: $row), $rows);
	}//end search()

	/**
	 * The index-backed KNN statement for a query: its SQL, parameters and types.
	 *
	 * @param VectorQuery $query The query embedding, limit and filters.
	 *
	 * @return KnnStatement The statement.
	 */
	private function knnStatement(VectorQuery $query): KnnStatement {
		$qvec    = $this->pgVector->formatVector($query->embedding);
		$clauses = $this->knnClauses(filters: $query->filters);

		return new KnnStatement(
			sql: $this->knnSql(where: $clauses['where'], limit: $query->limit),
			params: ['qvec' => $qvec] + $clauses['params'],
			types: $clauses['types']
		);
	}//end knnStatement()

	/**
	 * The KNN WHERE clauses, parameters and types of the entity filters.
	 *
	 * @param array $filters Additional filters (entity_type, entity_id).
	 *
	 * @return array{where: array<int, string>, params: array<string, mixed>, types: array<string, mixed>}
	 */
	private function knnClauses(array $filters): array {
		$clauses = ['where' => [], 'params' => [], 'types' => []];
		foreach (array_keys(self::KNN_PARAMETER_NAMES) as $column) {
			$clause = $this->knnFilter(column: $column, value: ($filters[$column] ?? null));
			if ($clause !== null) {
				$clauses['where'][] = $clause['where'];
				$clauses['params'] += $clause['params'];
				$clauses['types']  += $clause['types'];
			}
		}

		return $clauses;
	}//end knnClauses()

	/**
	 * The KNN WHERE clause of one filter: IN for a list, = for a value,
	 * none for null.
	 *
	 * @param string $column The vector column (entity_type or entity_id).
	 * @param mixed  $value  The filter value.
	 *
	 * @return array{where: string, params: array<string, mixed>, types: array<string, mixed>}|null
	 */
	private function knnFilter(string $column, mixed $value): ?array {
		if ($value === null) {
			return null;
		}

		// The parameter name; a list takes it plural.
		$name = self::KNN_PARAMETER_NAMES[$column];
		if (is_array($value) === true) {
			return [
				'where' => 'v.' . $column . ' IN (:' . $name . 's)',
				'params' => [$name . 's' => $value],
				'types' => [$name . 's' => IQueryBuilder::PARAM_STR_ARRAY],
			];
		}

		return ['where' => 'v.' . $column . ' = :' . $name, 'params' => [$name => $value], 'types' => []];
	}//end knnFilter()

	/**
	 * The index-backed KNN statement.
	 *
	 * @param array<int, string> $where The WHERE clauses, joined with AND.
	 * @param int                $limit The result limit (at least 1).
	 *
	 * @return string The SQL.
	 */
	private function knnSql(array $where, int $limit): string {
		$whereSql = '';
		if ($where !== []) {
			$whereSql = 'WHERE ' . implode(' AND ', $where) . ' ';
		}

		return 'SELECT v.id, v.entity_type, v.entity_id, v.chunk_index, v.total_chunks, v.chunk_text, '
			. 'v.metadata, v.embedding_model, v.embedding_dimensions, '
			. '(a.embedding <=> :qvec::vector) AS distance '
			. 'FROM ' . PgVectorPlatform::SIDECAR_TABLE . ' a '
			. 'JOIN *PREFIX*openregister_vectors v ON v.id = a.vector_id '
			. $whereSql
			. 'ORDER BY a.embedding <=> :qvec::vector ASC '
			. 'LIMIT ' . max(1, $limit);
	}//end knnSql()

	/**
	 * Run the KNN statement; a failure is logged and yields null.
	 *
	 * @param KnnStatement $statement The SQL, parameters and parameter types.
	 *
	 * @return array<int, array<string, mixed>>|null The rows, or null on failure.
	 */
	private function knnRows(KnnStatement $statement): ?array {
		try {
			$result = $this->db->executeQuery($statement->sql, $statement->params, $statement->types);
			$rows   = $result->fetchAll();
			$result->closeCursor();
		} catch (Exception $e) {
			$this->logKnnFailure(error: $e);

			return null;
		}

		return $rows;
	}//end knnRows()

	/**
	 * Log a failed KNN query; the caller falls back to the PHP scan.
	 *
	 * @param Exception $error The failure.
	 *
	 * @return void
	 */
	private function logKnnFailure(Exception $error): void {
		$this->logger->warning(
			message: '[VectorSearchHandler] pgvector KNN query failed, using PHP fallback',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'error' => $error->getMessage(),
			]
		);
	}//end logKnnFailure()

	/**
	 * One KNN row as a search result.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return array<string, mixed> The result.
	 */
	private function knnResult(array $row): array {
		return [
			'vector_id' => $row['id'],
			'entity_type' => $row['entity_type'],
			'entity_id' => $row['entity_id'],
			// Cosine distance = 1 - cosine similarity.
			'similarity' => 1.0 - (float)$row['distance'],
			'chunk_index' => $row['chunk_index'],
			'total_chunks' => $row['total_chunks'],
			'chunk_text' => $row['chunk_text'],
			'metadata' => $this->knnMetadata(row: $row),
			'model' => $row['embedding_model'],
			'dimensions' => $row['embedding_dimensions'],
		];
	}//end knnResult()

	/**
	 * The decoded metadata of a KNN row, empty when it has none.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return array<string, mixed> The metadata.
	 */
	private function knnMetadata(array $row): array {
		if (empty($row['metadata']) === true) {
			return [];
		}

		return json_decode($row['metadata'], true) ?? [];
	}//end knnMetadata()
}//end class
