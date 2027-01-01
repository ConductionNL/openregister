<?php

/**
 * Times OpenRegister's own object queries.
 *
 * Nextcloud's `IDBConnection` gives apps no hook around every query, so the
 * duration is taken in the application layer, around the object mapper's
 * find, search, insert, update and delete. Each timed operation is counted in
 * the `db_query_duration_seconds` histogram by operation; one that passes the
 * slow-query threshold (app config `db_slow_query_threshold_ms`, default
 * 1000) also counts in `db_slow_queries_total` and is logged at warning level
 * with `duration_ms`, `query_type` and `table`.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Observability
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Observability;

use OCA\OpenRegister\Kernel\Contracts\QueryTimerInterface;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Measures a database operation and records its duration.
 *
 * @spec openspec/specs/production-observability/spec.md#requirement-database-connection-monitoring
 */
class DatabaseQueryTimer implements QueryTimerInterface {

	/**
	 * The app config key holding the slow-query threshold in milliseconds.
	 */
	public const THRESHOLD_KEY = 'db_slow_query_threshold_ms';

	/**
	 * The slow-query threshold when none is configured, in milliseconds.
	 */
	public const DEFAULT_THRESHOLD_MS = 1000;

	/**
	 * The operations the histogram is labelled with.
	 */
	public const OPERATIONS = ['select', 'insert', 'update', 'delete'];

	/**
	 * The threshold read for this request, null until first needed.
	 *
	 * @var integer|null
	 */
	private ?int $thresholdMs = null;

	/**
	 * Constructor.
	 *
	 * @param RequestMetricsRecorder $recorder  The counters the durations go to.
	 * @param IAppConfig             $appConfig The app config holding the threshold.
	 * @param LoggerInterface        $logger    The logger for slow queries.
	 */
	public function __construct(
		private readonly RequestMetricsRecorder $recorder,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Run the operation and record how long it took, also when it throws.
	 *
	 * @param string        $operation The operation (`select`, `insert`, `update`, `delete`).
	 * @param callable      $run       The operation itself.
	 * @param callable|null $table     Gives the table name, asked only for a slow query.
	 *
	 * @return mixed What the operation returned.
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-database-connection-monitoring
	 */
	#[\Override]
	public function measure(string $operation, callable $run, ?callable $table=null): mixed {
		$started = hrtime(true);
		try {
			return $run();
		} finally {
			$this->record(operation: $operation, durationMs: (int) round((float)(hrtime(true) - $started) / 1e6), table: $table);
		}
	}//end measure()

	/**
	 * Record one duration; never throws, a metrics fault must not fail the query.
	 *
	 * @param string        $operation  The operation.
	 * @param int           $durationMs The duration in milliseconds.
	 * @param callable|null $table      Gives the table name for the slow-query log.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-database-connection-monitoring
	 */
	public function record(string $operation, int $durationMs, ?callable $table=null): void {
		try {
			$slow = $durationMs >= $this->thresholdMs();
			$this->recorder->recordQuery(operation: $operation, durationMs: $durationMs, slow: $slow);
			if ($slow === true) {
				$this->logSlowQuery(operation: $operation, durationMs: $durationMs, table: $table);
			}
		} catch (Throwable $e) {
			$this->logger->debug('[Observability] database query timing not recorded: '.$e->getMessage());
		}
	}//end record()

	/**
	 * Log one slow query with its operation, duration and table.
	 *
	 * @param string        $operation  The operation.
	 * @param int           $durationMs The duration in milliseconds.
	 * @param callable|null $table      Gives the table name for the slow-query log.
	 *
	 * @return void
	 */
	private function logSlowQuery(string $operation, int $durationMs, ?callable $table): void {
		$this->logger->warning(
			'[Observability] slow database query',
			[
				'duration_ms' => $durationMs,
				'query_type' => $operation,
				'table' => $this->tableName(table: $table),
			]
		);
	}//end logSlowQuery()

	/**
	 * The slow-query threshold in milliseconds, at least 1.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-database-connection-monitoring
	 */
	public function thresholdMs(): int {
		if ($this->thresholdMs === null) {
			$configured        = $this->appConfig->getValueInt('openregister', self::THRESHOLD_KEY, self::DEFAULT_THRESHOLD_MS);
			$this->thresholdMs = max(1, $configured);
		}

		return $this->thresholdMs;
	}//end thresholdMs()

	/**
	 * The table name for the log, `unknown` when it cannot be told.
	 *
	 * @param callable|null $table Gives the table name.
	 *
	 * @return string
	 */
	private function tableName(?callable $table): string {
		if ($table === null) {
			return 'unknown';
		}

		try {
			$name = (string) $table();
		} catch (Throwable) {
			$name = '';
		}

		if ($name === '') {
			return 'unknown';
		}

		return $name;
	}//end tableName()
}//end class
