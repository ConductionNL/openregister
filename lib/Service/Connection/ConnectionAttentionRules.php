<?php

/**
 * Decides which rows of the connection health report need attention.
 *
 * A row needs attention when a connection reports `error`, `unavailable` or
 * `limited`, or `simulated` on a connection that is not reported-only; when a
 * synchronization had a failed run in the lookback; when a synchronization ran
 * in the window before the lookback and not in it; or when a run has been
 * `running` for more than six hours.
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

use OCP\IL10N;

/**
 * The attention rows of a connection health report.
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-the-report-says-what-needs-attention-and-what-each-source-delivered
 */
class ConnectionAttentionRules {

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
	 * The row values every part reads.
	 *
	 * @var ConnectionRowValues
	 */
	private readonly ConnectionRowValues $values;

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n The fixed sentences.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-the-report-says-what-needs-attention-and-what-each-source-delivered
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
		$this->values = new ConnectionRowValues();
	}//end __construct()

	/**
	 * Every row that needs attention: connections, failed runs, stopped and stuck synchronizations.
	 *
	 * @param array<int, array<string, mixed>>    $connections The connection rows.
	 * @param array<string, array<string, mixed>> $sources     The per-synchronization rows.
	 * @param ConnectionRunWindow                 $window      The runs of the lookback and the window before.
	 *
	 * @return array<int, array<string, string>> The attention rows.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-the-report-says-what-needs-attention-and-what-each-source-delivered
	 */
	public function rows(array $connections, array $sources, ConnectionRunWindow $window): array {
		return array_merge(
			$this->connectionAttention(connections: $connections),
			$this->runAttention(sources: $sources),
			$this->stoppedAttention(window: $window),
			$this->stuckAttention(window: $window)
		);
	}//end rows()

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
				'name'    => $this->values->connectionName(connection: $connection),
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
					'name'    => $this->values->synchronizationName(syncId: (string)$syncId, names: $window->names),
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
		$started = $this->values->time(value: ($run['startedAt'] ?? null));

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
				'name'    => $this->values->synchronizationName(syncId: $syncId, names: $names),
				'status'  => $this->l10n->t('stuck'),
				'message' => $this->l10n->t('Still running after more than 6 hours.'),
				'since'   => (string)($run['startedAt'] ?? ''),
			]
		);
	}//end stuckRow()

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
}//end class
