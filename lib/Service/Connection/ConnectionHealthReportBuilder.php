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
 * `running` for more than six hours.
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
	public const STUCK_SECONDS = (6 * 3600);

	/**
	 * Connection statuses that need attention on any connection.
	 *
	 * @var array<int, string>
	 */
	private const ATTENTION_STATUSES = ['error', 'unavailable', 'limited'];

	/**
	 * The CSV columns.
	 *
	 * @var array<int, string>
	 */
	private const CSV_COLUMNS = [
		'section',
		'app',
		'source',
		'name',
		'status',
		'runs',
		'succeeded',
		'failed',
		'found',
		'created',
		'updated',
		'invalid',
		'last',
		'message',
	];

	/**
	 * The source row fields a "runs per source system" line names, in sentence order.
	 *
	 * @var array<int, string>
	 */
	private const SOURCE_LINE_FIELDS = ['source', 'name', 'runs', 'succeeded', 'failed', 'found', 'created', 'updated', 'invalid', 'last'];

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
		$window = $this->window(runs: $runs, lookbackHours: $lookbackHours, now: $now);
		$sources = $this->sourceRows(runs: $window->current, names: $window->names);

		return $this->report(
			parts: new ConnectionHealthParts(
				attention: $this->attention(connections: $connections, sources: $sources, window: $window),
				sources: $sources,
				all: $this->connectionRows(connections: $connections),
				notes: $this->capNotes(connectionCount: count($connections), runCount: count($runs))
			),
			now: $now
		);
	}//end build()

	/**
	 * The runs of the lookback and of the window of the same length before it, with their names.
	 *
	 * @param array<int, array<string, mixed>> $runs          The runs read, newest first.
	 * @param int                              $lookbackHours The lookback, in hours.
	 * @param DateTimeImmutable                $now           The end of the lookback.
	 *
	 * @return ConnectionRunWindow The window.
	 */
	private function window(array $runs, int $lookbackHours, DateTimeImmutable $now): ConnectionRunWindow {
		$windowStart = ($now->getTimestamp() - ($lookbackHours * 3600));
		$previousStart = ($windowStart - ($lookbackHours * 3600));

		return new ConnectionRunWindow(
			current: $this->runsBetween(runs: $runs, from: $windowStart, to: $now->getTimestamp()),
			previous: $this->runsBetween(runs: $runs, from: $previousStart, to: $windowStart),
			now: $now->getTimestamp(),
			names: $this->synchronizationNames()
		);
	}//end window()

	/**
	 * Every row that needs attention: connections, failed runs, stopped and stuck synchronizations.
	 *
	 * @param array<int, array<string, mixed>>    $connections The connection rows.
	 * @param array<string, array<string, mixed>> $sources     The per-synchronization rows.
	 * @param ConnectionRunWindow                 $window      The runs of the lookback and the window before.
	 *
	 * @return array<int, array<string, string>> The attention rows.
	 */
	private function attention(array $connections, array $sources, ConnectionRunWindow $window): array {
		return array_merge(
			$this->connectionAttention(connections: $connections),
			$this->runAttention(sources: $sources),
			$this->stoppedAttention(window: $window),
			$this->stuckAttention(window: $window)
		);
	}//end attention()

	/**
	 * The report of the three parts: its subject, mail lines and CSV.
	 *
	 * @param ConnectionHealthParts $parts The attention, source and connection rows, and the cap notes.
	 * @param DateTimeImmutable     $now   The report time.
	 *
	 * @return ConnectionHealthReport The report.
	 */
	private function report(ConnectionHealthParts $parts, DateTimeImmutable $now): ConnectionHealthReport {
		return new ConnectionHealthReport(
			attention: count($parts->attention),
			subject: $this->subject(attention: count($parts->attention), now: $now),
			lines: $this->lines(parts: $parts),
			csv: $this->csv(parts: $parts),
			rowCount: $parts->rowCount()
		);
	}//end report()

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
			$sourceNames[$this->idOf(row: $source)] = trim((string)($source['name'] ?? ''));
		}

		$names = [];
		foreach ($this->reader->rows(schemaSlug: 'synchronization', limit: self::NAME_CAP) as $sync) {
			$names[$this->idOf(row: $sync)] = [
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
	 * @param int                              $from Unix time, inclusive.
	 * @param int                              $to   Unix time, exclusive.
	 *
	 * @return array<int, array<string, mixed>> The runs in the window.
	 */
	private function runsBetween(array $runs, int $from, int $to): array {
		return array_values(
			array_filter(
				$runs,
				function (array $run) use ($from, $to): bool {
					$started = $this->time(value: ($run['startedAt'] ?? null));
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
			'name' => $this->synchronizationName(syncId: $syncId, names: $names),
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
	 * Connections whose status needs attention.
	 *
	 * @param array<int, array<string, mixed>> $connections The connection rows.
	 *
	 * @return array<int, array<string, string>> The attention rows.
	 */
	private function connectionAttention(array $connections): array {
		$out = [];
		foreach ($connections as $connection) {
			if ($this->connectionNeedsAttention(connection: $connection) === true) {
				$out[] = $this->connectionAttentionRow(connection: $connection);
			}
		}

		return $out;
	}//end connectionAttention()

	/**
	 * Whether a connection's status needs attention: an attention status, or simulated without saying so.
	 *
	 * @param array<string, mixed> $connection The connection row.
	 *
	 * @return bool
	 */
	private function connectionNeedsAttention(array $connection): bool {
		$status = (string)($connection['status'] ?? '');
		$simulatedNotReal = ($status === 'simulated' && ($connection['reportedOnly'] ?? false) !== true);

		return in_array($status, self::ATTENTION_STATUSES, true) === true || $simulatedNotReal === true;
	}//end connectionNeedsAttention()

	/**
	 * The attention row of a connection.
	 *
	 * @param array<string, mixed> $connection The connection row.
	 *
	 * @return array<string, string> The row.
	 */
	private function connectionAttentionRow(array $connection): array {
		return $this->attentionRow(
			row: [
				'app'     => (string)($connection['app'] ?? ''),
				'name'    => $this->connectionName(connection: $connection),
				'status'  => (string)($connection['status'] ?? ''),
				'message' => (string)($connection['statusMessage'] ?? ''),
				'since'   => (string)($connection['checkedAt'] ?? ''),
				'link'    => (string)($connection['settingsUrl'] ?? ''),
			]
		);
	}//end connectionAttentionRow()

	/**
	 * Synchronizations with a failed run in the lookback.
	 *
	 * @param array<string, array<string, mixed>> $sources The per-synchronization rows.
	 *
	 * @return array<int, array<string, string>> The attention rows.
	 */
	private function runAttention(array $sources): array {
		$out = [];
		foreach ($sources as $row) {
			if ($row['failed'] > 0) {
				$out[] = $this->failedRunsRow(row: $row);
			}
		}

		return $out;
	}//end runAttention()

	/**
	 * The attention row of a synchronization with failed runs.
	 *
	 * @param array<string, mixed> $row The per-synchronization row.
	 *
	 * @return array<string, string> The row.
	 */
	private function failedRunsRow(array $row): array {
		return $this->attentionRow(
			row: [
				'app'     => $row['source'],
				'name'    => $row['name'],
				'status'  => $this->l10n->t('%1$d of %2$d runs failed', [$row['failed'], $row['runs']]),
				'message' => $row['message'],
				'since'   => $row['last'],
			]
		);
	}//end failedRunsRow()

	/**
	 * Synchronizations that ran in the window before the lookback and not in it.
	 *
	 * @param ConnectionRunWindow $window The runs of the lookback and the window before.
	 *
	 * @return array<int, array<string, string>> The attention rows.
	 */
	private function stoppedAttention(ConnectionRunWindow $window): array {
		$out = [];
		foreach ($this->lastStartsBefore(window: $window) as $syncId => $startedAt) {
			$out[] = $this->attentionRow(
				row: [
					'app'     => ($window->names[$syncId]['source'] ?? ''),
					'name'    => $this->synchronizationName(syncId: (string)$syncId, names: $window->names),
					'status'  => $this->l10n->t('stopped running'),
					'message' => $this->l10n->t('No run in this period; the last one started at %s.', [$startedAt]),
					'since'   => $startedAt,
				]
			);
		}

		return $out;
	}//end stoppedAttention()

	/**
	 * Per synchronization that ran before the lookback and not in it: when its latest run there started.
	 *
	 * @param ConnectionRunWindow $window The runs of the lookback and the window before.
	 *
	 * @return array<string, string> The start times, by synchronization id.
	 */
	private function lastStartsBefore(ConnectionRunWindow $window): array {
		$ranNow = array_flip(array_map(static fn (array $run): string => (string)($run['synchronizationId'] ?? ''), $window->current));
		$lastBefore = [];
		foreach ($window->previous as $run) {
			$syncId = (string)($run['synchronizationId'] ?? '');
			if (isset($ranNow[$syncId]) === false && isset($lastBefore[$syncId]) === false) {
				$lastBefore[$syncId] = (string)($run['startedAt'] ?? '');
			}
		}

		return $lastBefore;
	}//end lastStartsBefore()

	/**
	 * Runs still running after six hours.
	 *
	 * @param ConnectionRunWindow $window The runs of the lookback and the time now.
	 *
	 * @return array<int, array<string, string>> The attention rows.
	 */
	private function stuckAttention(ConnectionRunWindow $window): array {
		$out = [];
		foreach ($window->current as $run) {
			if ($this->isStuck(run: $run, now: $window->now) === true) {
				$out[] = $this->stuckRow(run: $run, names: $window->names);
			}
		}

		return $out;
	}//end stuckAttention()

	/**
	 * Whether a run is still running more than six hours after it started.
	 *
	 * @param array<string, mixed> $run The run.
	 * @param int                  $now Unix time now.
	 *
	 * @return bool
	 */
	private function isStuck(array $run, int $now): bool {
		$started = $this->time(value: ($run['startedAt'] ?? null));

		return (string)($run['status'] ?? '') === 'running' && $started !== null && ($now - $started) > self::STUCK_SECONDS;
	}//end isStuck()

	/**
	 * The attention row of a stuck run.
	 *
	 * @param array<string, mixed>                               $run   The run.
	 * @param array<string, array{name: string, source: string}> $names The names.
	 *
	 * @return array<string, string> The row.
	 */
	private function stuckRow(array $run, array $names): array {
		$syncId = (string)($run['synchronizationId'] ?? '');

		return $this->attentionRow(
			row: [
				'app'     => ($names[$syncId]['source'] ?? ''),
				'name'    => $this->synchronizationName(syncId: $syncId, names: $names),
				'status'  => $this->l10n->t('stuck'),
				'message' => $this->l10n->t('Still running after more than 6 hours.'),
				'since'   => (string)($run['startedAt'] ?? ''),
			]
		);
	}//end stuckRow()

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
				'name' => $this->connectionName(connection: $connection),
				'status' => (string)($connection['status'] ?? ''),
			],
			$connections
		);
		usort($rows, static fn (array $a, array $b): int => strcmp($a['app'] . '/' . $a['name'], $b['app'] . '/' . $b['name']));
		return $rows;
	}//end connectionRows()

	/**
	 * One attention row, in the report's column order.
	 *
	 * @param array{app: string, name: string, status: string, message: string, since: string, link?: string} $row The
	 *        app (or the source system for a synchronization), the connection or synchronization, the status or
	 *        failure, the message, since when, and where to act (none when absent).
	 *
	 * @return array<string, string> The row.
	 */
	private function attentionRow(array $row): array {
		return [
			'app'     => $row['app'],
			'name'    => $row['name'],
			'status'  => $row['status'],
			'message' => trim($row['message']),
			'since'   => $row['since'],
			'link'    => ($row['link'] ?? ''),
		];
	}//end attentionRow()

	/**
	 * The mail subject.
	 *
	 * @param int               $attention How many rows need attention.
	 * @param DateTimeImmutable $now       The report time.
	 *
	 * @return string The subject.
	 */
	private function subject(int $attention, DateTimeImmutable $now): string {
		$date = $now->format('Y-m-d');
		if ($attention === 0) {
			return $this->l10n->t('Connection report %s: all clear', [$date]);
		}

		return $this->l10n->t('Connection report %1$s: %2$d need attention', [$date, $attention]);
	}//end subject()

	/**
	 * The mail body lines: what needs attention, runs per source system, all connections.
	 *
	 * @param ConnectionHealthParts $parts The attention, source and connection rows, and the cap notes.
	 *
	 * @return array<int, string> The lines.
	 */
	private function lines(ConnectionHealthParts $parts): array {
		$lines = array_merge(
			$this->attentionLines(attention: $parts->attention),
			$this->sourceLines(sources: $parts->sources),
			[$this->l10n->t('All connections')]
		);
		foreach ($parts->all as $row) {
			$lines[] = sprintf('%s: %s (%s)', $row['app'], $row['name'], $row['status']);
		}

		return array_merge($lines, $parts->notes);
	}//end lines()

	/**
	 * The "needs attention" heading and one line per attention row.
	 *
	 * @param array<int, array<string, string>> $attention The attention rows.
	 *
	 * @return array<int, string> The lines.
	 */
	private function attentionLines(array $attention): array {
		$lines = [$this->l10n->t('Needs attention')];
		if ($attention === []) {
			$lines[] = $this->l10n->t('Nothing needs attention.');
		}

		foreach ($attention as $row) {
			$lines[] = trim(
				sprintf('%s: %s. %s %s %s', $this->label(app: $row['app'], name: $row['name']), $row['status'], $row['message'], $row['since'], $row['link'])
			);
		}

		return $lines;
	}//end attentionLines()

	/**
	 * The "runs per source system" heading and one line per synchronization.
	 *
	 * @param array<string, array<string, mixed>> $sources The per-synchronization rows.
	 *
	 * @return array<int, string> The lines.
	 */
	private function sourceLines(array $sources): array {
		$lines = [$this->l10n->t('Runs per source system')];
		if ($sources === []) {
			$lines[] = $this->l10n->t('No scheduled pulls ran in this period.');
		}

		foreach ($sources as $row) {
			$lines[] = $this->sourceLine(row: $row);
		}

		return $lines;
	}//end sourceLines()

	/**
	 * One "runs per source system" line.
	 *
	 * @param array<string, mixed> $row The per-synchronization row.
	 *
	 * @return string The line.
	 */
	private function sourceLine(array $row): string {
		return $this->l10n->t(
			'%1$s / %2$s: %3$d runs, %4$d succeeded, %5$d failed, %6$d found, %7$d created, %8$d updated, %9$d invalid, '
			. 'last finished %10$s.',
			array_map(static fn (string $field): mixed => $row[$field], self::SOURCE_LINE_FIELDS)
		);
	}//end sourceLine()

	/**
	 * The CSV attachment: a byte order mark, a header and the rows of the three parts.
	 *
	 * @param ConnectionHealthParts $parts The attention, source and connection rows.
	 *
	 * @return string The CSV.
	 */
	private function csv(ConnectionHealthParts $parts): string {
		$rows = array_merge([self::CSV_COLUMNS], array_map(fn (array $row): array => $this->attentionCsvRow(row: $row), $parts->attention));
		foreach ($parts->sources as $row) {
			$rows[] = $this->csvRow(cells: array_merge($row, ['section' => 'runs']));
		}

		foreach ($parts->all as $row) {
			$rows[] = $this->csvRow(cells: array_merge($row, ['section' => 'connections']));
		}

		return $this->encodeCsv(rows: $rows);
	}//end csv()

	/**
	 * The CSV row of one attention row.
	 *
	 * @param array<string, string> $row The attention row.
	 *
	 * @return array<int, string> The CSV row.
	 */
	private function attentionCsvRow(array $row): array {
		return $this->csvRow(
			cells: [
				'section' => 'attention',
				'app' => $row['app'],
				'name' => $row['name'],
				'status' => $row['status'],
				'last' => $row['since'],
				'message' => $row['message'],
			]
		);
	}//end attentionCsvRow()

	/**
	 * Encode rows as CSV text behind a UTF-8 byte order mark, so spreadsheets read the accents.
	 *
	 * @param array<int, array<int, string>> $rows The header and data rows.
	 *
	 * @return string The CSV.
	 */
	private function encodeCsv(array $rows): string {
		$handle = fopen('php://temp', 'r+');
		foreach ($rows as $row) {
			fputcsv($handle, $row, ',', '"', '');
		}

		rewind($handle);
		$csv = (string)stream_get_contents($handle);
		fclose($handle);

		return "\xEF\xBB\xBF" . $csv;
	}//end encodeCsv()

	/**
	 * One CSV row in column order, every text cell formula-safe.
	 *
	 * @param array<string, mixed> $cells The cells by column.
	 *
	 * @return array<int, string> The row.
	 */
	private function csvRow(array $cells): array {
		$row = [];
		foreach (self::CSV_COLUMNS as $column) {
			$row[] = $this->formulaSafe(value: (string)($cells[$column] ?? ''));
		}

		return $row;
	}//end csvRow()

	/**
	 * Prefix a cell a spreadsheet would read as a formula.
	 *
	 * @param string $value The cell.
	 *
	 * @return string The safe cell.
	 */
	private function formulaSafe(string $value): string {
		if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) === true) {
			return "'" . $value;
		}

		return $value;
	}//end formulaSafe()

	/**
	 * `app / name`, or the name alone when there is no app or source.
	 *
	 * @param string $app  The app or source system.
	 * @param string $name The connection or synchronization.
	 *
	 * @return string The label.
	 */
	private function label(string $app, string $name): string {
		if ($app === '') {
			return $name;
		}

		return $app . ' / ' . $name;
	}//end label()

	/**
	 * A synchronization's name, else its id.
	 *
	 * @param string                                             $syncId The synchronization id.
	 * @param array<string, array{name: string, source: string}> $names  The names.
	 *
	 * @return string The name.
	 */
	private function synchronizationName(string $syncId, array $names): string {
		$name = ($names[$syncId]['name'] ?? '');
		if ($name === '') {
			return $syncId;
		}

		return $name;
	}//end synchronizationName()

	/**
	 * A connection's display name.
	 *
	 * @param array<string, mixed> $connection The connection row.
	 *
	 * @return string The title, else its key.
	 */
	private function connectionName(array $connection): string {
		$title = trim((string)($connection['title'] ?? ''));
		if ($title !== '') {
			return $title;
		}

		return (string)($connection['key'] ?? '');
	}//end connectionName()

	/**
	 * A row's id: `id`, else `@self.id`, else `uuid`.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string The id.
	 */
	private function idOf(array $row): string {
		return (string)($row['id'] ?? $row['@self']['id'] ?? $row['uuid'] ?? '');
	}//end idOf()

	/**
	 * A time value as Unix time.
	 *
	 * @param mixed $value The value.
	 *
	 * @return int|null The time, or null when empty or unreadable.
	 */
	private function time(mixed $value): ?int {
		$text = trim((string)$value);
		if ($text === '') {
			return null;
		}

		$time = strtotime($text);
		if ($time === false) {
			return null;
		}

		return $time;
	}//end time()
}//end class
