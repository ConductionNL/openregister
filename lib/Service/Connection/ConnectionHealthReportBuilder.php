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
	 * Renders the report's subject, lines and CSV.
	 *
	 * @var ConnectionHealthRendering
	 */
	private readonly ConnectionHealthRendering $rendering;

	/**
	 * Counts the runs per source system and names the synchronizations.
	 *
	 * @var ConnectionSourceRows
	 */
	private readonly ConnectionSourceRows $sources;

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
		$this->rendering = new ConnectionHealthRendering(l10n: $l10n);
		$this->sources   = new ConnectionSourceRows();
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
		$sources = $this->sources->sourceRows(runs: $window->current, names: $window->names);

		return $this->rendering->render(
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
					'name'    => $this->sources->synchronizationName(syncId: (string)$syncId, names: $window->names),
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
				'name'    => $this->sources->synchronizationName(syncId: $syncId, names: $names),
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
