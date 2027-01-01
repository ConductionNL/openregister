<?php

/**
 * Database migration to add a pgvector ANN sidecar table + HNSW index for openregister_vectors.
 *
 * Part of the hybrid-document-search change: vector similarity search on PostgreSQL
 * becomes index-backed (HNSW approximate-nearest-neighbour) instead of a PHP cosine
 * loop over up to 500 unserialized BLOBs. The existing serialized-BLOB `embedding`
 * column stays as the durable, platform-portable storage-of-record.
 *
 * IMPLEMENTATION AMENDMENT (2026-07-06, live-verified on PostgreSQL 16 / NC 34):
 * the design's original in-table `embedding_vector vector(N)` column is NOT viable —
 * Doctrine DBAL's introspectSchema() (which every subsequent Nextcloud migration of
 * every app, and core upgrades, run over all prefix-matched tables) throws
 * "Unknown database type vector requested" the moment an oc_-prefixed table carries
 * a pgvector-typed column. The accelerated path therefore lives in an UNPREFIXED
 * sidecar table (`openregister_vec_ann`) that Nextcloud's migration filter
 * (`/^<prefix>/`) never introspects: one row per vector (vector_id -> embedding
 * vector(N)), FK ON DELETE CASCADE to the main table, HNSW cosine index. Semantics
 * are identical to the designed column: "no sidecar row" == "embedding_vector IS
 * NULL" for the job-only warm-up.
 *
 * Backfill (DECIDED 2026-07-06, job-only warm-up): this migration creates the
 * sidecar table and index ONLY. All BLOB-to-pgvector conversion happens through
 * ChunkVectorizationJob's warm-up iterations selecting vectors without a sidecar
 * row, giving zero upgrade-time impact.
 *
 * NOTE: being invisible to Nextcloud's schema tooling also means the sidecar table
 * is not dropped automatically on app removal, and an embedding-dimension change
 * requires `DROP TABLE openregister_vec_ann` + re-running this migration (matching
 * the existing "Clear All Embeddings + re-vectorize" model-change procedure).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use Exception;
use OCA\OpenRegister\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Core\SettingsServiceInterface;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\EmbeddingGeneratorHandler;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\PgVectorPlatform;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;
use Psr\Container\ContainerInterface;

/**
 * Creates the `openregister_vec_ann` pgvector sidecar table and its HNSW index on PostgreSQL.
 *
 * PostgreSQL only — guarded the same way as Version1Date20260322120000 (retention
 * GIN index). On MariaDB/MySQL/SQLite this is a logged no-op: those platforms keep
 * using the serialized-BLOB `embedding` column with the PHP cosine fallback.
 *
 * The vector dimension is sized from the currently-configured embedding model
 * (design decision 2 of hybrid-document-search); rows carrying a different
 * dimension get no sidecar row and continue to be served by the PHP-cosine
 * fallback until re-vectorized.
 *
 * @package OCA\OpenRegister\Migration
 *
 * @spec openspec/changes/archive/2026-10-05-hybrid-document-search/tasks.md#1.1
 */
class Version1Date20260706100000 extends SimpleMigrationStep {

	/**
	 * The most common non-null dimension among existing vector rows.
	 */
	private const MODAL_DIMENSION_SQL = 'SELECT embedding_dimensions FROM *PREFIX*openregister_vectors '
		. 'WHERE embedding_dimensions IS NOT NULL '
		. 'GROUP BY embedding_dimensions ORDER BY COUNT(*) DESC LIMIT 1';

	/**
	 * The sidecar table; %1$s is the sidecar, %2$s the main vectors table and %3$d the dimension.
	 */
	private const SIDECAR_DDL = 'CREATE TABLE IF NOT EXISTS %1$s ('
		. 'vector_id BIGINT PRIMARY KEY REFERENCES %2$s (id) ON DELETE CASCADE, '
		. 'embedding vector(%3$d) NOT NULL'
		. ')';

	/**
	 * The warning when the sidecar table cannot be created; %1$s is the sidecar and %2$s the database's error.
	 */
	private const SIDECAR_FAILED_WARNING = 'Failed to create pgvector ANN sidecar table %1$s: %2$s. Vector search stays on the PHP fallback.';

	/**
	 * The warning when the HNSW index cannot be created; %1$s is the sidecar and %2$s the database's error.
	 */
	private const HNSW_FAILED_WARNING = 'Failed to create HNSW index on %1$s.embedding: %2$s'
		. '. KNN queries fall back to a sequential scan on the sidecar '
		. '(pgvector >= 0.5.0 is required for HNSW).';

	/**
	 * The warning when an empty dbtableprefix keeps the sidecar from being created.
	 */
	private const EMPTY_PREFIX_WARNING = 'Skipping pgvector ANN sidecar table: empty dbtableprefix would expose the '
		. 'vector-typed table to Doctrine schema introspection. Vector search stays '
		. 'on the PHP fallback.';

	/**
	 * The warning when pgvector is missing and cannot be created; %s is the database's error.
	 */
	private const EXTENSION_MISSING_WARNING = 'pgvector extension is not installed and could not be created ('
		. '%s). Skipping ANN sidecar table; vector search stays on the PHP fallback. '
		. 'Run CREATE EXTENSION vector; as a superuser and re-run this migration to enable it.';
	/**
	 * Fallback embedding dimension when no model is configured and no rows exist.
	 */
	private const DEFAULT_DIMENSION = 1536;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $connection Database connection
	 * @param IConfig $config Nextcloud config
	 * @param ContainerInterface $container App container, used to resolve the
	 *                                      embedding services lazily so a DI
	 *                                      failure during upgrade degrades
	 *                                      instead of aborting
	 */
	public function __construct(
		private readonly IDBConnection $connection,
		private readonly IConfig $config,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Create the pgvector sidecar table + HNSW index after schema changes (PostgreSQL only).
	 *
	 * @param IOutput $output Migration output
	 * @param Closure $schemaClosure Schema closure
	 * @param array $options Migration options
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-05-hybrid-document-search/tasks.md#1.1
	 */
	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_vectors') === false) {
			return;
		}

		$prefix = $this->sidecarPrefix(output: $output);
		if ($prefix === null || $this->ensureVectorExtension(output: $output) === false) {
			return;
		}

		$dimension = $this->resolveConfiguredDimension();
		$this->createSidecarTable(output: $output, table: ['prefix' => $prefix, 'dimension' => $dimension]);
		$this->createHnswIndex(output: $output);
	}//end postSchemaChange()

	/**
	 * The table prefix for the sidecar, or null when this database cannot carry it (written to the output).
	 *
	 * @param IOutput $output Migration output.
	 *
	 * @return string|null The prefix, or null on a non-PostgreSQL platform or an empty prefix.
	 */
	private function sidecarPrefix(IOutput $output): ?string {
		if (str_contains(get_class($this->connection->getDatabasePlatform()), 'PostgreSQL') === false) {
			$output->info('Skipping pgvector ANN sidecar table: unsupported database platform (PostgreSQL only)');
			return null;
		}

		$prefix = $this->config->getSystemValueString('dbtableprefix', 'oc_');
		if ($prefix === '') {
			// With an empty table prefix Nextcloud's migration filter matches
			// every table, so the sidecar cannot be hidden from Doctrine
			// introspection (whose type system does not know `vector`).
			$output->warning(self::EMPTY_PREFIX_WARNING);
			return null;
		}

		return $prefix;
	}//end sidecarPrefix()

	/**
	 * Create the pgvector extension when missing, tolerating privilege failures.
	 *
	 * Matches the tolerant-check pattern used by MagicMapper::hasPgTrgmExtension():
	 * a failure to CREATE EXTENSION (e.g. missing superuser privileges) is logged
	 * and skipped rather than failing the whole migration — the runtime code
	 * degrades gracefully to the BLOB path when the sidecar is absent.
	 *
	 * @param IOutput $output Migration output
	 *
	 * @return bool True when the extension is available
	 */
	private function ensureVectorExtension(IOutput $output): bool {
		try {
			$this->connection->executeStatement('CREATE EXTENSION IF NOT EXISTS vector');
			return true;
		} catch (Exception $e) {
			// Creation failed (usually privileges); check whether it already exists.
			if ($this->vectorExtensionInstalled() === true) {
				return true;
			}

			$output->warning(sprintf(self::EXTENSION_MISSING_WARNING, $e->getMessage()));
			return false;
		}
	}//end ensureVectorExtension()

	/**
	 * Whether pgvector is installed already; a failed check counts as no.
	 *
	 * @return bool True when pg_extension lists `vector`.
	 */
	private function vectorExtensionInstalled(): bool {
		try {
			$result = $this->connection->executeQuery("SELECT 1 FROM pg_extension WHERE extname = 'vector'");
			return $result->fetchOne() !== false;
		} catch (Exception $inner) {
			return false;
		}
	}//end vectorExtensionInstalled()

	/**
	 * Resolve the pgvector dimension from the configured embedding model.
	 *
	 * Order: currently-configured embedding model's dimension (design decision 2),
	 * then the most common dimension among existing vector rows, then 1536.
	 *
	 * @return int Vector dimension
	 */
	private function resolveConfiguredDimension(): int {
		return ($this->configuredModelDimension() ?? $this->modalRowDimension() ?? self::DEFAULT_DIMENSION);
	}//end resolveConfiguredDimension()

	/**
	 * The dimension of the currently-configured embedding model, or null when none is
	 * configured. The services are resolved lazily, so a DI failure during upgrade
	 * degrades to the next fallback instead of aborting.
	 *
	 * @return int|null The dimension, or null.
	 */
	private function configuredModelDimension(): ?int {
		try {
			$generator = $this->container->get(EmbeddingGeneratorHandler::class);
			$model     = self::configuredModel(settings: $this->container->get(SettingsServiceInterface::class), generator: $generator);
			if ($model === null) {
				return null;
			}

			return $generator->getDefaultDimensions($model);
		} catch (\Throwable $e) {
			return null;
		}//end try
	}//end configuredModelDimension()

	/**
	 * The configured embedding model, or null when the services are not the expected
	 * ones or no model is configured.
	 *
	 * @param mixed $settings  The settings service the container returned.
	 * @param mixed $generator The embedding generator the container returned.
	 *
	 * @return mixed The model, or null.
	 */
	private static function configuredModel(mixed $settings, mixed $generator): mixed {
		if (($settings instanceof SettingsService) === false || ($generator instanceof EmbeddingGeneratorHandler) === false) {
			return null;
		}

		$model = self::embeddingModelOf(llmSettings: $settings->getLLMSettingsOnly());
		if ($model === '') {
			return null;
		}

		return $model;
	}//end configuredModel()

	/**
	 * The embedding model named by the LLM settings for their embedding provider.
	 *
	 * @param array<string, mixed> $llmSettings The LLM settings.
	 *
	 * @return mixed The model, or null for an unknown provider.
	 */
	private static function embeddingModelOf(array $llmSettings): mixed {
		return match ($llmSettings['embeddingProvider'] ?? null) {
			'openai' => $llmSettings['openaiConfig']['model'] ?? null,
			'ollama' => $llmSettings['ollamaConfig']['model'] ?? null,
			'fireworks' => $llmSettings['fireworksConfig']['embeddingModel'] ?? null,
			default => null
		};
	}//end embeddingModelOf()

	/**
	 * The most common dimension among existing vector rows, or null when there is none
	 * or the query fails.
	 *
	 * @return int|null The dimension, or null.
	 */
	private function modalRowDimension(): ?int {
		try {
			$modal = $this->connection->executeQuery(self::MODAL_DIMENSION_SQL)->fetchOne();
		} catch (Exception $e) {
			return null;
		}

		if ($modal === false || (int) $modal <= 0) {
			return null;
		}

		return (int) $modal;
	}//end modalRowDimension()

	/**
	 * Create the sidecar table when missing (idempotent).
	 *
	 * @param IOutput              $output Migration output
	 * @param array<string, mixed> $table  The Nextcloud table prefix, used for the FK target (`prefix`), and the vector
	 *                                     dimension (`dimension`).
	 *
	 * @psalm-param array{prefix: string, dimension: int} $table
	 *
	 * @return void
	 */
	private function createSidecarTable(IOutput $output, array $table): void {
		$sidecar = PgVectorPlatform::SIDECAR_TABLE;
		try {
			if ($this->exists(sql: 'SELECT 1 FROM information_schema.tables WHERE table_name = :tbl', params: ['tbl' => $sidecar]) === true) {
				$output->info("pgvector ANN sidecar table $sidecar already exists");
				return;
			}

			$mainTable = $table['prefix'] . 'openregister_vectors';
			$this->connection->executeStatement(sprintf(self::SIDECAR_DDL, $sidecar, $mainTable, $table['dimension']));
			$output->info("Created pgvector ANN sidecar table $sidecar (vector({$table['dimension']}), cascade to $mainTable)");
		} catch (Exception $e) {
			$output->warning(sprintf(self::SIDECAR_FAILED_WARNING, $sidecar, $e->getMessage()));
		}
	}//end createSidecarTable()

	/**
	 * Create the HNSW ANN index when missing (idempotent).
	 *
	 * Non-concurrent by design (consistent with every other index-creation call
	 * site in this codebase); the sidecar starts empty (job-only warm-up), so
	 * the index build is instant at migration time.
	 *
	 * @param IOutput $output Migration output
	 *
	 * @return void
	 */
	private function createHnswIndex(IOutput $output): void {
		$sidecar   = PgVectorPlatform::SIDECAR_TABLE;
		$indexName = 'idx_or_vec_ann_hnsw';
		try {
			if ($this->exists(sql: 'SELECT 1 FROM pg_indexes WHERE indexname = :idx', params: ['idx' => $indexName]) === true) {
				$output->info("HNSW index $indexName already exists");
				return;
			}

			$this->connection->executeStatement("CREATE INDEX $indexName ON $sidecar USING hnsw (embedding vector_cosine_ops)");
			$output->info("Created HNSW index $indexName on $sidecar.embedding");
		} catch (Exception $e) {
			$output->warning(sprintf(self::HNSW_FAILED_WARNING, $sidecar, $e->getMessage()));
		}
	}//end createHnswIndex()

	/**
	 * Whether a lookup query answers a row.
	 *
	 * @param string               $sql    The query, selecting 1 when the thing exists.
	 * @param array<string, mixed> $params Its named parameters.
	 *
	 * @return bool True when the query answered a row.
	 */
	private function exists(string $sql, array $params): bool {
		return $this->connection->executeQuery($sql, $params)->fetchOne() !== false;
	}//end exists()
}//end class
