<?php

/**
 * OpenRegister AppHost — Table Metric Source
 *
 * Executes `tableCount` metric descriptors via the Nextcloud QueryBuilder:
 * COUNT (optionally GROUP BY columns, filtered by column operators) over an
 * own-table, with `labelMap` column→label renames and `labelDefaults` for
 * NULL/empty columns. The `tableCount.table` allowlist regex is RE-ENFORCED
 * here (defence in depth) and the name is passed through the QueryBuilder
 * table API — never string-concatenated. Missing tables emit zero samples.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\AppHost\Observability\Source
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

namespace OCA\OpenRegister\AppHost\Observability\Source;

use OCA\OpenRegister\AppHost\Observability\MetricDescriptor;
use OCA\OpenRegister\AppHost\Observability\MetricSample;
use OCA\OpenRegister\AppHost\Observability\MetricSourceInterface;
use OCP\DB\Exception as DbException;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Table-count source via QueryBuilder (aggregate-only, allowlisted table).
 *
 * @spec openspec/changes/apphost-observability-engine/tasks.md#task-3.3
 */
class TableMetricSource implements MetricSourceInterface {

	/**
	 * How long a table seen to exist is remembered across requests, in seconds.
	 *
	 * Nextcloud's tableExists() lists every table of the database (one
	 * information_schema read, ~8 ms with a fleet's ~500 tables) for each
	 * call, and a scrape asks once per tableCount metric. A table that is
	 * dropped within this window is caught by the count itself (see
	 * countedSamples()), so a stale entry never changes the output.
	 */
	private const EXISTS_TTL = 300;

	/**
	 * The tables this request already looked up: name => exists.
	 *
	 * @var array<string, bool>
	 */
	private array $knownTables = [];

	/**
	 * Runs the counts of an existing table.
	 *
	 * @var TableCountQuery
	 */
	private readonly TableCountQuery $counts;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection      $db           Database connection.
	 * @param LoggerInterface    $logger       PSR logger.
	 * @param ICacheFactory|null $cacheFactory Remembers which tables exist across requests; none: per request only.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
		private readonly ?ICacheFactory $cacheFactory = null,
	) {
		$this->counts = new TableCountQuery(db: $db);
	}//end __construct()

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 *
	 * @spec openspec/changes/apphost-observability-engine/tasks.md#task-3.3
	 */
	#[\Override]
	public function kind(): string {
		return 'tableCount';
	}//end kind()

	/**
	 * {@inheritDoc}
	 *
	 * @param string $appId Calling app id.
	 * @param MetricDescriptor $descriptor The metric descriptor.
	 *
	 * @return MetricSample[]
	 *
	 * @spec openspec/changes/apphost-observability-engine/tasks.md#task-3.3
	 */
	#[\Override]
	public function collect(string $appId, MetricDescriptor $descriptor): array {
		$table = (string)($descriptor->source['table'] ?? '');
		$help  = $descriptor->help ?? sprintf('Row count of %s', $table);

		$this->counts->assertTableAllowed(table: $table);

		// Graceful zero-emission when the table does not exist (drained-table parity).
		$samples = [];
		if ($this->tableExists(table: $table) === true) {
			$samples = $this->countedSamples(appId: $appId, descriptor: $descriptor);
		}

		$samples = GroupedLabels::withZeroes(samples: $samples, source: $descriptor->source);
		return [new MetricSample(name: $descriptor->name, type: $descriptor->type, help: $help, samples: $samples)];
	}//end collect()

	/**
	 * Whether the table exists, asking the database once per table per request
	 * and not at all while a recent request saw it exist.
	 *
	 * @param string $table The descriptor's (allowlisted) table.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/apphost-observability/spec.md#requirement-declarative-metrics-execution
	 */
	private function tableExists(string $table): bool {
		if (isset($this->knownTables[$table]) === false) {
			$this->knownTables[$table] = $this->lookUpTable(table: $table);
		}

		return $this->knownTables[$table];
	}//end tableExists()

	/**
	 * Whether a table exists, from the shared cache or the database; a found table is cached.
	 *
	 * @param string $table The table name.
	 *
	 * @return bool True when it exists.
	 */
	private function lookUpTable(string $table): bool {
		$cache = $this->existenceCache();
		if ($cache !== null && $cache->get($table) === true) {
			return true;
		}

		$exists = $this->db->tableExists($table);
		if ($exists === true && $cache !== null) {
			$cache->set($table, true, self::EXISTS_TTL);
		}

		return $exists;
	}//end lookUpTable()

	/**
	 * Forget that a table exists, after its count found it gone.
	 *
	 * @param string $table The table.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/apphost-observability/spec.md#requirement-declarative-metrics-execution
	 */
	private function forgetTable(string $table): void {
		$this->knownTables[$table] = false;
		$this->existenceCache()?->remove($table);
	}//end forgetTable()

	/**
	 * The cache of tables seen to exist; null without a cache factory.
	 *
	 * @return ICache|null
	 *
	 * @spec openspec/specs/apphost-observability/spec.md#requirement-declarative-metrics-execution
	 */
	private function existenceCache(): ?ICache {
		if ($this->cacheFactory === null) {
			return null;
		}

		return $this->cacheFactory->createLocal('openregister_metric_tables');
	}//end existenceCache()

	/**
	 * The samples of an existing table; none, logged, when counting fails.
	 *
	 * A table dropped after a recent request saw it is forgotten and emits
	 * zero samples without a warning, as a missing table does.
	 *
	 * @param string           $appId      Calling app id.
	 * @param MetricDescriptor $descriptor The metric descriptor.
	 *
	 * @return array<int, array{labels: array<string, string>, value: int}>
	 *
	 * @spec openspec/specs/apphost-observability/spec.md#requirement-declarative-metrics-execution
	 */
	private function countedSamples(string $appId, MetricDescriptor $descriptor): array {
		$groupBy = array_values($descriptor->source['groupBy'] ?? []);

		try {
			return $this->counts->samples(descriptor: $descriptor, groupBy: $groupBy);
		} catch (DbException $e) {
			$this->onDbFailure(appId: $appId, descriptor: $descriptor, error: $e);
			return [];
		} catch (Throwable $e) {
			$this->warnFailed(appId: $appId, descriptor: $descriptor, error: $e);
			return [];
		}
	}//end countedSamples()

	/**
	 * A table dropped since a recent request saw it gets the same zero emission as a
	 * missing table; any other database failure is logged.
	 *
	 * @param string           $appId      The app the metric belongs to.
	 * @param MetricDescriptor $descriptor The metric.
	 * @param DbException      $error      The failure.
	 *
	 * @return void
	 */
	private function onDbFailure(string $appId, MetricDescriptor $descriptor, DbException $error): void {
		if ($error->getReason() === DbException::REASON_DATABASE_OBJECT_NOT_FOUND) {
			$this->forgetTable(table: (string)($descriptor->source['table'] ?? ''));
			return;
		}

		$this->warnFailed(appId: $appId, descriptor: $descriptor, error: $error);
	}//end onDbFailure()

	/**
	 * Log a count that failed; the metric then emits nothing.
	 *
	 * @param string           $appId      The app the metric belongs to.
	 * @param MetricDescriptor $descriptor The metric.
	 * @param Throwable        $error      The failure.
	 *
	 * @return void
	 */
	private function warnFailed(string $appId, MetricDescriptor $descriptor, Throwable $error): void {
		$this->logger->warning(
			message: sprintf('[AppHost\\Metrics] tableCount "%s" (app %s) failed: %s', $descriptor->name, $appId, $error->getMessage()),
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
	}//end warnFailed()

}//end class
