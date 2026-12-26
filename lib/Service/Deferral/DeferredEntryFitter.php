<?php

/**
 * DeferredEntryFitter — makes one deferred listener entry fit a background job.
 *
 * Split out of ListenerDeferralService: an entry too large for a job's
 * arguments first loses its previous data, then is stored aside whole, and
 * is otherwise logged and dropped. Deciding that, and logging each outcome,
 * is its own concern beside buffering and enqueueing.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Deferral
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Deferral;

/**
 * Fits one deferred entry into a job's argument budget, or reports why it cannot.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Deferral
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-a-deferred-listener-chunk-fits-the-job-argument-limit
 */
final class DeferredEntryFitter {
	/**
	 * Constructor.
	 *
	 * @param DeferralQueueServices $queue The aside store and the logger.
	 * @param int                   $limit The job argument limit, for the log.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DeferralQueueServices $queue,
		private readonly int $limit,
	) {
	}//end __construct()

	/**
	 * An entry with its encoded length, reduced or stored aside if it must be,
	 * or null when it cannot fit a job and cannot be stored aside (logged as an
	 * error; the entry is not enqueued).
	 *
	 * @param array<string, mixed> $entry  The entry.
	 * @param JobArgumentBudget    $budget The job class (for the log) and the room an entry may take in a job.
	 *
	 * @return array{entry: array<string, mixed>, length: int}|null
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-a-deferred-listener-chunk-fits-the-job-argument-limit
	 */
	public function fit(array $entry, JobArgumentBudget $budget): ?array {
		$fitted = $this->withoutOldDataWhenTooLarge(entry: $entry, budget: $budget);
		if ($fitted['length'] <= $budget->room) {
			return $fitted;
		}

		$aside = $this->storedAside(entry: $entry, budget: $budget);
		if ($aside !== null) {
			return $aside;
		}

		$this->logOversizedEntry(fitted: $fitted, budget: $budget);
		return null;
	}//end fit()

	/**
	 * The stub of an entry stored aside whole, or null when there is no store or it fails.
	 *
	 * The whole entry is kept, previous data included, so the job runs it
	 * exactly as it would have run a small one (openregister#4707).
	 *
	 * @param array<string, mixed> $entry  The entry as it was deferred.
	 * @param JobArgumentBudget    $budget The job class (for the log) and the room an entry may take in a job.
	 *
	 * @return array{entry: array<string, mixed>, length: int}|null
	 */
	private function storedAside(array $entry, JobArgumentBudget $budget): ?array {
		if ($this->queue->aside === null) {
			return null;
		}

		try {
			$stub = $this->queue->aside->put(entry: $entry);
		} catch (\Throwable $e) {
			$this->logAsideFailure(about: ['jobClass' => $budget->jobClass, 'uuid' => (string)($entry['uuid'] ?? '')], error: $e);
			return null;
		}

		$this->logStoredAside(
			about: ['jobClass' => $budget->jobClass, 'uuid' => $stub['uuid'], 'length' => $this->jobArgumentLength(entry: $entry)]
		);

		return ['entry' => $stub, 'length' => $this->jobArgumentLength(entry: $stub)];
	}//end storedAside()

	/**
	 * Log that an entry too large for a job could not be stored aside.
	 *
	 * @param array<string, mixed> $about The job class and the entry's uuid.
	 * @param \Throwable           $error What the store threw.
	 *
	 * @return void
	 */
	private function logAsideFailure(array $about, \Throwable $error): void {
		$this->queue->logger->error(
			message: '[ListenerDeferralService] A deferred listener entry too large for a background job could not be stored aside',
			context: ['file' => __FILE__, 'line' => __LINE__, ...$about, 'error' => $error->getMessage()]
		);
	}//end logAsideFailure()

	/**
	 * Log that an entry too large for a job was stored aside.
	 *
	 * @param array<string, mixed> $about The job class, the stub's uuid and the entry's length.
	 *
	 * @return void
	 */
	private function logStoredAside(array $about): void {
		$this->queue->logger->info(
			message: '[ListenerDeferralService] A deferred listener entry was too large for a background job; '
				. 'it was stored aside and the job carries a reference',
			context: ['file' => __FILE__, 'line' => __LINE__, ...$about]
		);
	}//end logStoredAside()

	/**
	 * Log an entry that does not fit a background job's arguments even without its old data.
	 *
	 * @param array{entry: array<string, mixed>, length: int} $fitted The entry as trimmed, with its encoded length.
	 * @param JobArgumentBudget                               $budget The job class and the room left.
	 *
	 * @return void
	 */
	private function logOversizedEntry(array $fitted, JobArgumentBudget $budget): void {
		$this->queue->logger->error(
			message: '[ListenerDeferralService] A deferred listener entry is larger than a background job may carry; it was not enqueued',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'jobClass' => $budget->jobClass,
				'uuid' => (string)($fitted['entry']['uuid'] ?? ''),
				'length' => $fitted['length'],
				'limit' => $this->limit,
			]
		);
	}//end logOversizedEntry()

	/**
	 * An entry with its encoded length; an oversized entry whose previous data
	 * is the bulk loses `oldData` when that makes it fit (logged as a warning).
	 *
	 * The previous data is the bulk of a large update. Losing it beats losing
	 * the entry, but it is not free: rules that compare old against new fail
	 * closed without it and are skipped.
	 *
	 * @param array<string, mixed> $entry  The entry.
	 * @param JobArgumentBudget    $budget The job class (for the log) and the room an entry may take in a job.
	 *
	 * @return array{entry: array<string, mixed>, length: int}
	 */
	private function withoutOldDataWhenTooLarge(array $entry, JobArgumentBudget $budget): array {
		$length = $this->jobArgumentLength(entry: $entry);
		if ($length <= $budget->room || array_key_exists('oldData', $entry) === false) {
			return ['entry' => $entry, 'length' => $length];
		}

		$reduced = $entry;
		// The change set only means something beside the data it changes.
		unset($reduced['oldData'], $reduced['changes']);
		$reducedLength = $this->jobArgumentLength(entry: $reduced);
		if ($reducedLength > $budget->room) {
			return ['entry' => $entry, 'length' => $length];
		}

		$this->logOldDataDropped(entry: $entry, budget: $budget);
		return ['entry' => $reduced, 'length' => $reducedLength];
	}//end withoutOldDataWhenTooLarge()

	/**
	 * The length an entry adds to a job's arguments.
	 *
	 * Measured the way the job list measures: plain json_encode, plus the
	 * comma that joins the entry to the next.
	 *
	 * @param array<string, mixed> $entry The entry.
	 *
	 * @return int The length.
	 */
	private function jobArgumentLength(array $entry): int {
		return (strlen((string)json_encode($entry)) + 1);
	}//end jobArgumentLength()

	/**
	 * Warn that an entry was enqueued without its previous data, because with it the job would not fit.
	 *
	 * @param array<string, mixed> $entry  The entry as it was deferred, with its previous data.
	 * @param JobArgumentBudget    $budget The job class and the room left in its arguments.
	 *
	 * @return void
	 */
	private function logOldDataDropped(array $entry, JobArgumentBudget $budget): void {
		$this->queue->logger->warning(
			message: '[ListenerDeferralService] A deferred listener entry was too large for a background job; '
				. 'it was enqueued without its previous data; conditioned updated rules and '
				. 'calculatedChange rules are skipped for this object',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'jobClass' => $budget->jobClass,
				'uuid' => (string)($entry['uuid'] ?? ''),
				'length' => $this->jobArgumentLength(entry: $entry),
				'limit' => $this->limit,
			]
		);
	}//end logOldDataDropped()
}//end class
