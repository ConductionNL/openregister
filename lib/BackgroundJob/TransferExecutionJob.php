<?php

/**
 * OpenRegister Transfer Execution Job
 *
 * Queued background job that executes one e-Depot transfer ATTEMPT for an
 * approved transfer list and orchestrates long-horizon cross-request retry
 * (archival-transfer-hardening, OR-AD-2): it loads the durable transfer
 * record, runs a single transport attempt via `EdepotTransferService`, and
 * on non-terminal failure re-enqueues itself with `attempt + 1` after an
 * exponential backoff (1 m → 8 h cap, ±10 % jitter) using the background-job
 * scheduler — never an in-process `sleep()`. After the attempt cap the
 * transfer is marked failed and the archivists are notified.
 *
 * Mirrors OR's shipped `WebhookDeliveryJob` argument convention
 * (`{..., attempt}`) and `WebhookRetryJob` durability semantics.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/edepot-durable-retry/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use OCA\OpenRegister\BackgroundJob\Support\TransferExecutionPlatform;
use OCA\OpenRegister\BackgroundJob\Support\TransferExecutionRecords;
use OCA\OpenRegister\BackgroundJob\Support\TransferExecutionTransports;
use OCA\OpenRegister\Service\Edepot\EdepotTransferAttemptInterface;
use OCA\OpenRegister\Service\Edepot\TransferAttempt;
use OCA\OpenRegister\Service\Edepot\TransferListRunInterface;
use OCA\OpenRegister\Service\Edepot\TransferListServiceInterface;
use OCA\OpenRegister\Service\Edepot\TransferRecordStoreInterface;
use OCA\OpenRegister\Service\Edepot\Transport\OpenConnectorTransportInterface;
use OCA\OpenRegister\Service\Edepot\Transport\RestApiTransportInterface;
use OCA\OpenRegister\Service\Edepot\Transport\SftpTransportInterface;
use OCA\OpenRegister\Service\Edepot\Transport\TransportInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\BackgroundJob\QueuedJob;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * Queued job executing one e-Depot transfer attempt with durable retry.
 *
 * @psalm-suppress UnusedClass
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The job composes the transfer
 *   service, the durable record store, the three transports, the scheduler,
 *   and app-config — each a distinct collaborator in the attempt/retry flow.
 *
 * @spec openspec/specs/edepot-durable-retry/spec.md
 *   (Requirement: One job run performs one transport attempt per package)
 */
class TransferExecutionJob extends QueuedJob {

	/**
	 * Base backoff in seconds (attempt 1 → 60 s).
	 *
	 * @var int
	 */
	private const BASE_BACKOFF_SECONDS = 60;

	/**
	 * Backoff cap in seconds (8 hours).
	 *
	 * @var int
	 */
	private const MAX_BACKOFF_SECONDS = 28800;

	/**
	 * Default attempt cap (≈ 2 days of coverage) when unset in app-config.
	 *
	 * @var int
	 */
	private const DEFAULT_MAX_ATTEMPTS = 10;

	/**
	 * App-config key for the attempt cap.
	 *
	 * @var string
	 */
	private const CONFIG_KEY_MAX_ATTEMPTS = 'edepot_transfer_max_attempts';

	/**
	 * The transfer service.
	 *
	 * @var EdepotTransferAttemptInterface
	 */
	private readonly EdepotTransferAttemptInterface $transferService;

	/**
	 * Durable transfer-record persistence.
	 *
	 * @var TransferRecordStoreInterface
	 */
	private readonly TransferRecordStoreInterface $transferRecords;

	/**
	 * Status machine + archivist escalation.
	 *
	 * @var TransferListRunInterface
	 */
	private readonly TransferListRunInterface $transferListService;

	/**
	 * SFTP transport.
	 *
	 * @var SftpTransportInterface
	 */
	private SftpTransportInterface $sftpTransport;

	/**
	 * REST API transport.
	 *
	 * @var RestApiTransportInterface
	 */
	private RestApiTransportInterface $restTransport;

	/**
	 * OpenConnector transport.
	 *
	 * @var OpenConnectorTransportInterface
	 */
	private OpenConnectorTransportInterface $ocTransport;

	/**
	 * Background-job scheduler (re-enqueue).
	 *
	 * @var IJobList
	 */
	private readonly IJobList $jobList;

	/**
	 * The app configuration.
	 *
	 * @var IAppConfig
	 */
	private readonly IAppConfig $appConfig;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory                $time       The time factory.
	 * @param TransferExecutionRecords    $records    The transfer service and the transfer-list stores.
	 * @param TransferExecutionTransports $transports The SFTP, REST API and OpenConnector transports.
	 * @param TransferExecutionPlatform   $platform   Scheduler, app config and logger.
	 *
	 * @spec openspec/specs/edepot-durable-retry/spec.md
	 */
	public function __construct(
		ITimeFactory $time,
		TransferExecutionRecords $records,
		TransferExecutionTransports $transports,
		TransferExecutionPlatform $platform,
	) {
		parent::__construct(time: $time);
		$this->transferService = $records->transferService;
		$this->transferRecords = $records->recordService;
		$this->transferListService = $records->listService;
		$this->assignTransports(transports: $transports);
		$this->jobList = $platform->jobList;
		$this->appConfig = $platform->appConfig;
		$this->logger = $platform->logger;
	}//end __construct()

	/**
	 * Take the SFTP, REST and Nextcloud transports.
	 *
	 * @param TransferExecutionTransports $transports The three transports.
	 *
	 * @return void
	 *
	 * @psalm-suppress InaccessibleProperty Called only from the constructor, where PHP lets the class initialise its readonly properties.
	 */
	private function assignTransports(TransferExecutionTransports $transports): void {
		$this->sftpTransport = $transports->sftpTransport;
		$this->restTransport = $transports->restTransport;
		$this->ocTransport = $transports->ocTransport;
	}//end assignTransports()

	/**
	 * Execute one transfer attempt and schedule the next on non-terminal
	 * failure (or escalate at the attempt cap).
	 *
	 * @param mixed $argument Job argument: `{transferListId, attempt}`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/edepot-durable-retry/spec.md
	 *   (Scenario: Failed attempt reschedules with backoff)
	 */
	#[\Override]
	protected function run(mixed $argument): void {
		$transferListId = $this->transferListIdOf(argument: $argument);
		if ($transferListId === null) {
			return;
		}

		$run = new TransferAttemptRun(transferListId: $transferListId, attempt: (int)($argument['attempt'] ?? 1));

		$list = $this->transferableList(transferListId: $transferListId);
		if ($list === null) {
			return;
		}

		$run->list = $list;
		$this->markInProgress(run: $run);
		$this->attempt(run: $run);

		$this->settle(run: $run);
	}//end run()

	/**
	 * The transfer list, or null (logged) when it is not found.
	 *
	 * @param string $transferListId The transfer list id.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/edepot-durable-retry/spec.md
	 */
	private function transferList(string $transferListId): ?array {
		$list = $this->transferRecords->loadTransferList($transferListId);
		if ($list === null) {
			$this->logger->error(
				message: '[TransferExecutionJob] Transfer list not found: ' . $transferListId,
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}

		return $list;
	}//end transferList()

	/**
	 * The transfer list when it exists and may be transferred, else null (logged).
	 *
	 * @param string $transferListId The transfer list id.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/edepot-proof-of-transfer/spec.md
	 */
	private function transferableList(string $transferListId): ?array {
		$list = $this->transferList(transferListId: $transferListId);
		if ($list === null || $this->isTransferable(list: $list, transferListId: $transferListId) === false) {
			return null;
		}

		return $list;
	}//end transferableList()

	/**
	 * Whether the list may be transferred: only an approved or an in-progress list is.
	 *
	 * A completed, failed, rejected or in-review list is left untouched and a warning
	 * names it, so a stray or repeated job cannot reopen it.
	 *
	 * @param array<string, mixed> $list           The loaded transfer list.
	 * @param string               $transferListId The transfer list id.
	 *
	 * @return bool True when an attempt may run.
	 *
	 * @spec openspec/specs/edepot-proof-of-transfer/spec.md
	 */
	private function isTransferable(array $list, string $transferListId): bool {
		$status = (string)($list['status'] ?? '');
		if ($status === TransferListServiceInterface::STATUS_APPROVED || $status === TransferListServiceInterface::STATUS_IN_PROGRESS) {
			return true;
		}

		$this->logger->warning(
			message: '[TransferExecutionJob] Transfer list is not approved or in progress — no attempt made',
			context: ['file' => __FILE__, 'line' => __LINE__, 'transferListId' => $transferListId, 'status' => $status]
		);

		return false;
	}//end isTransferable()

	/**
	 * The transfer list id from the job argument, or null (logged) when it is missing.
	 *
	 * @param mixed $argument Job argument: `{transferListId, attempt}`.
	 *
	 * @return string|null The transfer list id.
	 *
	 * @spec openspec/specs/edepot-durable-retry/spec.md
	 */
	private function transferListIdOf(mixed $argument): ?string {
		if (is_array($argument) === false || empty($argument['transferListId']) === true) {
			$this->logger->error(
				message: '[TransferExecutionJob] Invalid job argument: missing transferListId',
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return null;
		}

		return (string)$argument['transferListId'];
	}//end transferListIdOf()

	/**
	 * Save the list as in progress before the transport is called, so the audit trail holds the status.
	 *
	 * A list already in progress (a retry, saved by reschedule) is not written again.
	 * A failed save is logged and the attempt goes ahead.
	 *
	 * @param TransferAttemptRun $run The run; its list gets the in-progress status.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/edepot-proof-of-transfer/spec.md
	 */
	private function markInProgress(TransferAttemptRun $run): void {
		if (($run->list['status'] ?? '') === TransferListServiceInterface::STATUS_IN_PROGRESS) {
			return;
		}

		$run->list['status'] = TransferListServiceInterface::STATUS_IN_PROGRESS;
		$saved = $this->saveInProgress(list: $run->list);
		if ($saved !== []) {
			$run->list = $saved;
		}
	}//end markInProgress()

	/**
	 * Save a list that is now in progress; a failed save is logged and yields no list.
	 *
	 * The attempt goes ahead after a failed save: the list is saved again when the attempt settles.
	 *
	 * @param array<string, mixed> $list The list with the in-progress status.
	 *
	 * @return array<string, mixed> The saved list, or an empty array when the save failed or returned nothing.
	 *
	 * @spec openspec/specs/edepot-proof-of-transfer/spec.md
	 */
	private function saveInProgress(array $list): array {
		try {
			return $this->transferRecords->saveTransferList($list);
		} catch (\Throwable $e) {
			$this->logger->warning(
				message: '[TransferExecutionJob] Could not save the list as in progress: '.$e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'transferListId' => ($list['uuid'] ?? '')]
			);
			return [];
		}
	}//end saveInProgress()

	/**
	 * Run one attempt; an unexpected throw counts as a partially failed attempt.
	 *
	 * @param TransferAttemptRun $run The run; its list is replaced by the list after the attempt.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/edepot-durable-retry/spec.md
	 */
	private function attempt(TransferAttemptRun $run): void {
		try {
			$transport = $this->resolveTransport();
			$attempt   = new TransferAttempt(number: $run->attempt, transport: $transport);
			$run->list = $this->transferService->executeAttempt(transferList: $run->list, attempt: $attempt);
		} catch (\Throwable $e) {
			$this->logger->error(
				message: '[TransferExecutionJob] Attempt threw: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'transferListId' => $run->transferListId, 'attempt' => $run->attempt]
			);
			// Treat an unexpected throw as a failed attempt for retry purposes.
			$run->list['status'] = TransferListServiceInterface::STATUS_PARTIALLY_FAILED;
		}
	}//end attempt()

	/**
	 * Save a completed list, or retry / escalate a failed one.
	 *
	 * @param TransferAttemptRun $run The run, holding the list after the attempt.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/edepot-durable-retry/spec.md
	 */
	private function settle(TransferAttemptRun $run): void {
		$status = (string)($run->list['status'] ?? TransferListServiceInterface::STATUS_FAILED);

		if ($status === TransferListServiceInterface::STATUS_COMPLETED) {
			$this->complete(run: $run);
			return;
		}

		// Non-terminal failure: retry until the attempt cap, then escalate.
		$maxAttempts = $this->maxAttempts();
		if ($run->attempt >= $maxAttempts) {
			$this->escalate(run: $run, maxAttempts: $maxAttempts);
			return;
		}

		$this->reschedule(run: $run);
	}//end settle()

	/**
	 * Save a completed list and log it.
	 *
	 * @param TransferAttemptRun $run The run, holding the completed list.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/edepot-durable-retry/spec.md
	 */
	private function complete(TransferAttemptRun $run): void {
		$this->transferRecords->saveTransferList($run->list);
		$this->logger->info(
			message: '[TransferExecutionJob] Transfer completed',
			context: ['file' => __FILE__, 'line' => __LINE__, 'transferListId' => $run->transferListId, 'attempt' => $run->attempt]
		);
	}//end complete()

	/**
	 * Mark the list failed at the attempt cap and notify the archivists.
	 *
	 * @param TransferAttemptRun $run         The run, holding the list after the attempt.
	 * @param int                $maxAttempts The attempt cap.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/edepot-durable-retry/spec.md
	 */
	private function escalate(TransferAttemptRun $run, int $maxAttempts): void {
		$this->failAndNotify(list: $run->list);
		$this->logger->warning(
			message: '[TransferExecutionJob] Attempt cap reached — transfer failed, archivists notified',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'transferListId' => $run->transferListId,
				'attempt' => $run->attempt,
				'maxAttempts' => $maxAttempts,
			]
		);
	}//end escalate()

	/**
	 * Save the list as failed and notify the archivists.
	 *
	 * @param array<string, mixed> $list The list after the attempt.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/edepot-durable-retry/spec.md
	 */
	private function failAndNotify(array $list): void {
		$list['status'] = TransferListServiceInterface::STATUS_FAILED;
		$this->transferRecords->saveTransferList($list);
		$this->transferListService->notifyArchivists($list);
	}//end failAndNotify()

	/**
	 * Keep the list in progress and schedule the next attempt with backoff.
	 *
	 * @param TransferAttemptRun $run The run, holding the list after the attempt.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/edepot-durable-retry/spec.md
	 */
	private function reschedule(TransferAttemptRun $run): void {
		// Keep the list non-terminal (in_progress) between attempts so a
		// partially-failed run keeps its confirmed objects while retrying.
		$list           = $run->list;
		$list['status'] = TransferListServiceInterface::STATUS_IN_PROGRESS;
		$this->transferRecords->saveTransferList($list);

		$delay = $this->scheduleRetry(run: $run);
		$this->logRescheduled(run: $run, delay: $delay);
	}//end reschedule()

	/**
	 * Queue the next attempt after its backoff.
	 *
	 * @param TransferAttemptRun $run The failed attempt.
	 *
	 * @return int The backoff in seconds.
	 */
	private function scheduleRetry(TransferAttemptRun $run): int {
		$delay    = $this->backoffSeconds(attempt: $run->attempt);
		$runAfter = ($this->time->getTime() + $delay);
		$this->jobList->scheduleAfter(
			TransferExecutionJob::class,
			$runAfter,
			[
				'transferListId' => $run->transferListId,
				'attempt' => ($run->attempt + 1),
			]
		);

		return $delay;
	}//end scheduleRetry()

	/**
	 * Log a rescheduled attempt.
	 *
	 * @param TransferAttemptRun $run   The failed attempt.
	 * @param int                $delay The backoff in seconds.
	 *
	 * @return void
	 */
	private function logRescheduled(TransferAttemptRun $run, int $delay): void {
		$this->logger->info(
			message: '[TransferExecutionJob] Attempt failed — rescheduled',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'transferListId' => $run->transferListId,
				'attempt' => $run->attempt,
				'nextAttempt' => ($run->attempt + 1),
				'delaySeconds' => $delay,
			]
		);
	}//end logRescheduled()

	/**
	 * Exponential backoff with jitter: `min(60 * 2^(attempt-1), 28800)` ± 10 %.
	 *
	 * @param int $attempt The 1-based current attempt number.
	 *
	 * @return int The delay in seconds before the next attempt.
	 *
	 * @spec openspec/specs/edepot-durable-retry/spec.md
	 *   (Scenario: Failed attempt reschedules with backoff)
	 */
	public function backoffSeconds(int $attempt): int {
		$exponent = max(0, ($attempt - 1));
		$base = (self::BASE_BACKOFF_SECONDS * (1 << min($exponent, 20)));
		$capped = min($base, self::MAX_BACKOFF_SECONDS);

		// ±10 % jitter to avoid synchronised retries (thundering herd).
		$jitterRange = intdiv($capped, 10);
		$jitter = 0;
		if ($jitterRange > 0) {
			$jitter = random_int(($jitterRange * -1), $jitterRange);
		}

		return max(1, ($capped + $jitter));
	}//end backoffSeconds()

	/**
	 * The configured attempt cap (default 10).
	 *
	 * @return int The maximum number of attempts.
	 */
	private function maxAttempts(): int {
		$configured = (int)$this->appConfig->getValueString(
			'openregister',
			self::CONFIG_KEY_MAX_ATTEMPTS,
			(string)self::DEFAULT_MAX_ATTEMPTS
		);

		if ($configured < 1) {
			return self::DEFAULT_MAX_ATTEMPTS;
		}

		return $configured;
	}//end maxAttempts()

	/**
	 * Resolve the configured transport implementation.
	 *
	 * @return TransportInterface The transport to use.
	 *
	 * @spec openspec/specs/edepot-durable-retry/spec.md
	 *   (Requirement: One job run performs one transport attempt per package)
	 */
	private function resolveTransport(): TransportInterface {
		$transportType = $this->appConfig->getValueString('openregister', 'edepot_transport', 'rest_api');

		return match ($transportType) {
			'sftp' => $this->sftpTransport,
			'openconnector' => $this->ocTransport,
			default => $this->restTransport,
		};

	}//end resolveTransport()
}//end class
