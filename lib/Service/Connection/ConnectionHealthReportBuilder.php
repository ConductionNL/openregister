<?php

/**
 * OpenRegister connection health report builder.
 *
 * Builds the daily connection report from the rows integriq already keeps: what
 * needs attention, per source system what the scheduled pulls did in the
 * lookback, and every connection by app with its status. The same rows go into
 * a formula-safe CSV.
 *
 * A row needs attention when a connection reports `error`, `unavailable` or
 * `limited`, or `simulated` on a connection that is not reported-only; when a
 * synchronization had a failed run in the lookback; when a synchronization ran
 * in the window before the lookback and not in it; or when a run has been
 * `running` for more than six hours. ConnectionAttentionRules decides that, and
 * ConnectionHealthReportWriter writes the subject, the lines and the CSV.
 *
 * Only a source's `name` is read into the report, never its configuration.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Connection
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-the-report-says-what-needs-attention-and-what-each-source-delivered
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Connection;

use DateTimeImmutable;
use OCP\IL10N;

/**
 * Turn connection and run rows into the report's three parts and its CSV.
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-the-report-says-what-needs-attention-and-what-each-source-delivered
 *
 * @phpstan-type LookbackBounds array{previous: int, start: int, end: int}
 */
class ConnectionHealthReportBuilder {

	/**
	 * At most this many connection rows are read.
	 */
	public const CONNECTION_CAP = 1000;

	/**
	 * At most this many run rows are read, newest first.
	 */
	public const RUN_CAP = 5000;

	/**
	 * At most this many synchronizations and sources are read to name the runs.
	 */
	public const NAME_CAP = 1000;

	/**
	 * A run still running after this many seconds is stuck.
	 */
	public const STUCK_SECONDS = ConnectionAttentionRules::STUCK_SECONDS;

	/**
	 * The row values every part reads.
	 *
	 * @var ConnectionRowValues
	 */
	private readonly ConnectionRowValues $values;

	/**
	 * Which rows need attention.
	 *
	 * @var ConnectionAttentionRules
	 */
	private readonly ConnectionAttentionRules $attention;

	/**
	 * The subject, lines and CSV.
	 *
	 * @var ConnectionHealthReportWriter
	 */
	private readonly ConnectionHealthReportWriter $writer;

	/**
	 * Constructor.
	 *
	 * @param ConnectionRegistryReader $reader The bounded reads.
	 * @param IL10N                    $l10n   The fixed sentences.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-the-report-says-what-needs-attention-and-what-each-source-delivered
	 */
	public function __construct(
		private readonly ConnectionRegistryReader $reader,
		private readonly IL10N $l10n,
	) {
		$this->values    = new ConnectionRowValues();
		$this->attention = new ConnectionAttentionRules(l10n: $l10n);
		$this->writer    = new ConnectionHealthReportWriter(l10n: $l10n);
	}//end __construct()

	/**
	 * Build the report for the lookback ending now.
	 *
	 * @param int               $lookbackHours The lookback, in hours.
	 * @param DateTimeImmutable $now           The end of the lookback.
	 *
	 * @return ConnectionHealthReport The report.
	 *
	 * @throws ConnectionRegistryMissingException When register `integriq` does not exist.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-the-report-says-what-needs-attention-and-what-each-source-delivered
	 */
	public function build(int $lookbackHours, DateTimeImmutable $now): ConnectionHealthReport {
		$connections = $this->reader->rows(schemaSlug: 'app_connection', limit: self::CONNECTION_CAP);
		$runs = $this->reader->rows(schemaSlug: 'synchronization_run', limit: self::RUN_CAP, sort: ['startedAt' => 'DESC']);
		$window = $this->window(runs: $runs, bounds: self::bounds(lookbackHours: $lookbackHours, now: $now));
		$sources = $this->sourceRows(runs: $window->current, names: $window->names);

		return $this->writer->report(
			parts: new ConnectionHealthParts(
				attention: [...$this->attention->connectionRows(connections: $connections), ...$this->attention->runRows(sources: $sources, window: $window)],
				sources: $sources,
				all: $this->connectionRows(connections: $connections),
				notes: $this->capNotes(connectionCount: count($connections), runCount: count($runs))
			),
			now: $now
		);
	}//end build()

	/**
	 * The lookback's bounds in Unix time: where the window of the same length before it starts,
	 * where the lookback starts, and where it ends.
	 *
	 * @param int               $lookbackHours The lookback, in hours.
	 * @param DateTimeImmutable $now           The end of the lookback.
	 *
	 * @return array The bounds.
	 *
	 * @phpstan-return LookbackBounds
	 */
	private static function bounds(int $lookbackHours, DateTimeImmutable $now): array {
		$end   = $now->getTimestamp();
		$start = ($end - ($lookbackHours * 3600));

		return ['previous' => ($start - ($lookbackHours * 3600)), 'start' => $start, 'end' => $end];
	}//end bounds()

	/**
	 * The runs of the lookback and of the window of the same length before it, with their names.
	 *
	 * @param array<int, array<string, mixed>> $runs   The runs read, newest first.
	 * @param array                            $bounds The lookback's bounds in Unix time.
	 *
	 * @phpstan-param LookbackBounds $bounds
	 *
	 * @return ConnectionRunWindow The window.
	 */
	private function window(array $runs, array $bounds): ConnectionRunWindow {
		return new ConnectionRunWindow(
			current: $this->runsBetween(runs: $runs, span: ['from' => $bounds['start'], 'to' => $bounds['end']]),
			previous: $this->runsBetween(runs: $runs, span: ['from' => $bounds['previous'], 'to' => $bounds['start']]),
			now: $bounds['end'],
			names: $this->synchronizationNames()
		);
	}//end window()

	/**
	 * The notes for every read cap that was hit, so the reader knows the report is partial.
	 *
	 * @param int $connectionCount The connections read.
	 * @param int $runCount        The runs read.
	 *
	 * @return array<int, string> The notes.
	 */
	private function capNotes(int $connectionCount, int $runCount): array {
		$notes = [];
		if ($connectionCount >= self::CONNECTION_CAP) {
			$notes[] = $this->l10n->t('%d connections shown; there are more.', [self::CONNECTION_CAP]);
		}

		if ($runCount >= self::RUN_CAP) {
			$notes[] = $this->l10n->t('%d runs shown; more ran.', [self::RUN_CAP]);
		}

		return $notes;
	}//end capNotes()

	/**
	 * Synchronization names and their source names, by synchronization id.
	 *
	 * @return array<string, array{name: string, source: string}> The names.
	 */
	private function synchronizationNames(): array {
		$sourceNames = [];
		foreach ($this->reader->rows(schemaSlug: 'source', limit: self::NAME_CAP) as $source) {
			$sourceNames[$this->values->idOf(row: $source)] = trim((string)($source['name'] ?? ''));
		}

		$names = [];
		foreach ($this->reader->rows(schemaSlug: 'synchronization', limit: self::NAME_CAP) as $sync) {
			$names[$this->values->idOf(row: $sync)] = [
				'name' => trim((string)($sync['name'] ?? '')),
				'source' => ($sourceNames[(string)($sync['sourceId'] ?? '')] ?? ''),
			];
		}

		return $names;
	}//end synchronizationNames()

	/**
	 * The runs that started in [from, to).
	 *
	 * @param array<int, array<string, mixed>> $runs The runs.
	 * @param array{from: int, to: int}        $span Unix times: from inclusive, to exclusive.
	 *
	 * @return array<int, array<string, mixed>> The runs in the window.
	 */
	private function runsBetween(array $runs, array $span): array {
		['from' => $from, 'to' => $to] = $span;

		return array_values(
			array_filter(
				$runs,
				function (array $run) use ($from, $to): bool {
					$started = $this->values->time(value: ($run['startedAt'] ?? null));
					return $started !== null && $started >= $from && $started < $to;
				}
			)
		);
	}//end runsBetween()

	/**
	 * Per synchronization: the runs, their outcomes and what they delivered.
	 *
	 * @param array<int, array<string, mixed>>                   $runs  The runs in the lookback.
	 * @param array<string, array{name: string, source: string}> $names The names.
	 *
	 * @return array<string, array<string, mixed>> The rows, by synchronization id, sorted by source and name.
	 */
	private function sourceRows(array $runs, array $names): array {
		$rows = [];
		foreach ($runs as $run) {
			$syncId = (string)($run['synchronizationId'] ?? '');
			$rows[$syncId] = $this->countRun(row: ($rows[$syncId] ?? $this->emptySourceRow(syncId: $syncId, names: $names)), run: $run);
		}

		uasort($rows, static fn (array $a, array $b): int => strcmp($a['source'] . '/' . $a['name'], $b['source'] . '/' . $b['name']));
		return $rows;
	}//end sourceRows()

	/**
	 * A source row with one more run counted: its outcome and what it delivered.
	 *
	 * @param array<string, mixed> $row The source row so far.
	 * @param array<string, mixed> $run The run.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function countRun(array $row, array $run): array {
		$row['runs']++;
		$status = (string)($run['status'] ?? '');
		if ($status === 'success') {
			$row['succeeded']++;
		}

		if ($status === 'failed') {
			$row = $this->countFailure(row: $row, run: $run);
		}

		return $this->countDelivered(row: $row, run: $run);
	}//end countRun()

	/**
	 * A source row with one more failed run; the first failure's message is kept.
	 *
	 * @param array<string, mixed> $row The source row so far.
	 * @param array<string, mixed> $run The failed run.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function countFailure(array $row, array $run): array {
		$row['failed']++;
		if ($row['message'] === '') {
			$row['message'] = trim((string)($run['message'] ?? ''));
		}

		return $row;
	}//end countFailure()

	/**
	 * A source row with a run's found, created, updated and invalid counts added and its latest finish kept.
	 *
	 * @param array<string, mixed> $row The source row so far.
	 * @param array<string, mixed> $run The run.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function countDelivered(array $row, array $run): array {
		foreach (['found', 'created', 'updated', 'invalid'] as $count) {
			$row[$count] += (int)($run[$count] ?? 0);
		}

		$finished = trim((string)($run['finishedAt'] ?? ''));
		if ($finished !== '' && strcmp($finished, $row['last']) > 0) {
			$row['last'] = $finished;
		}

		return $row;
	}//end countDelivered()

	/**
	 * A source row with nothing counted yet.
	 *
	 * @param string                                             $syncId The synchronization id.
	 * @param array<string, array{name: string, source: string}> $names  The names.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function emptySourceRow(string $syncId, array $names): array {
		return [
			'source' => ($names[$syncId]['source'] ?? ''),
			'name' => $this->values->synchronizationName(syncId: $syncId, names: $names),
			'runs' => 0,
			'succeeded' => 0,
			'failed' => 0,
			'found' => 0,
			'created' => 0,
			'updated' => 0,
			'invalid' => 0,
			'last' => '',
			'message' => '',
		];
	}//end emptySourceRow()

	/**
	 * Every connection, grouped by app, then by title.
	 *
	 * @param array<int, array<string, mixed>> $connections The connection rows.
	 *
	 * @return array<int, array<string, string>> The rows.
	 */
	private function connectionRows(array $connections): array {
		$rows = array_map(
			fn (array $connection): array => [
				'app' => (string)($connection['app'] ?? ''),
				'name' => $this->values->connectionName(connection: $connection),
				'status' => (string)($connection['status'] ?? ''),
			],
			$connections
		);
		usort($rows, static fn (array $a, array $b): int => strcmp($a['app'] . '/' . $a['name'], $b['app'] . '/' . $b['name']));
		return $rows;
	}//end connectionRows()
}//end class
