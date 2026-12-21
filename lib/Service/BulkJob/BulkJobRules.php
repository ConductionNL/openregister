<?php

/**
 * The pure rules of the bulk job lifecycle: which selection a job holds, what may be paused or retried, and the rows it stores.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\BulkJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/bulk-action-jobs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\BulkJob;

use DateTime;
use InvalidArgumentException;
use OCA\OpenRegister\BulkAction\BulkActionInterface;
use OCA\OpenRegister\BulkAction\ReversibleBulkActionInterface;
use OCA\OpenRegister\Db\BulkJob;
use OCA\OpenRegister\Exception\BulkJobRefusedException;

/**
 * Rules of the bulk job lifecycle that need neither the store nor the queue.
 *
 * @spec openspec/specs/bulk-action-jobs/spec.md
 */
class BulkJobRules {

	/**
	 * Which selection a job holds: a list of ids or a query, never both and never neither.
	 *
	 * @param array<string, mixed> $selection The stored selection criteria.
	 *
	 * @return string One of BulkJob::SELECTION_IDS and BulkJob::SELECTION_QUERY.
	 *
	 * @throws InvalidArgumentException When the selection holds both or neither.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	public function selectionTypeOf(array $selection): string {
		$hasIds = $this->holdsList(selection: $selection, key: 'ids');
		$hasQuery = $this->holdsList(selection: $selection, key: 'query');

		if ($hasIds === true && $hasQuery === true) {
			throw $this->ambiguousSelection();
		}

		if ($hasIds === false && $hasQuery === false) {
			throw $this->emptySelection();
		}

		return match ($hasIds) {
			true => BulkJob::SELECTION_IDS,
			default => BulkJob::SELECTION_QUERY,
		};
	}//end selectionTypeOf()

	/**
	 * Refuse to pause a job that is not running or that walks its own rows.
	 *
	 * @param BulkJob $job The job to pause.
	 *
	 * @return void
	 *
	 * @throws BulkJobRefusedException When the job cannot be paused.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	public function assertPausable(BulkJob $job): void {
		if ($job->getState() !== BulkJob::STATE_RUNNING) {
			throw $this->notPausable(job: $job, message: 'Only a running job can be paused. This one is '.$job->getState().'.');
		}

		// An import or instance set job walks its own rows; nothing would resume it.
		if (in_array($job->getSelectionType(), [BulkJob::SELECTION_FILE_ROWS, BulkJob::SELECTION_INSTANCE_SET], true) === true) {
			throw $this->notPausable(job: $job, message: 'An import job cannot be paused. Cancel it and run the import again.');
		}
	}//end assertPausable()

	/**
	 * Whether the selection carries the key as an array.
	 *
	 * @param array<string, mixed> $selection The selection.
	 * @param string               $key       `ids` or `query`.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	private function holdsList(array $selection, string $key): bool {
		return (isset($selection[$key]) === true && is_array($selection[$key]) === true);
	}//end holdsList()

	/**
	 * The refusal of a selection that is both a list of ids and a query.
	 *
	 * @return InvalidArgumentException
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	private function ambiguousSelection(): InvalidArgumentException {
		return new InvalidArgumentException(
			'A selection is either a list of ids or a query, never both. Send one of the two.'
		);
	}//end ambiguousSelection()

	/**
	 * The refusal of a selection that is neither a list of ids nor a query.
	 *
	 * @return InvalidArgumentException
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	private function emptySelection(): InvalidArgumentException {
		return new InvalidArgumentException(
			'A selection needs either an ids array or a query object, so the job can say which of the two it holds.'
		);
	}//end emptySelection()

	/**
	 * The refusal of a pause, naming the job's state.
	 *
	 * @param BulkJob $job     The job that cannot be paused.
	 * @param string  $message Why not.
	 *
	 * @return BulkJobRefusedException The refusal.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	private function notPausable(BulkJob $job, string $message): BulkJobRefusedException {
		return new BulkJobRefusedException(
			message: $message,
			reason: 'not-pausable',
			details: ['state' => $job->getState()]
		);
	}//end notPausable()

	/**
	 * Refuse a retry of a job that has not stopped.
	 *
	 * @param BulkJob $job     The job.
	 * @param bool    $stalled Whether the job is running but stalled, which counts as stopped.
	 *
	 * @return void
	 *
	 * @throws BulkJobRefusedException When the job is still running or was never committed.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	public function assertStopped(BulkJob $job, bool $stalled): void {
		$retryable = [BulkJob::STATE_FAILED, BulkJob::STATE_CANCELLED, BulkJob::STATE_COMPLETED];

		if (in_array($job->getState(), $retryable, true) === false && $stalled === false) {
			throw new BulkJobRefusedException(
				message: 'Only a job that has stopped can be retried. This one is '.$job->getState().'.',
				reason: 'not-retryable',
				details: ['state' => $job->getState()]
			);
		}
	}//end assertStopped()

	/**
	 * The job's report with this retry counted.
	 *
	 * @param BulkJob $job     The job being retried.
	 * @param bool    $stalled Whether its runner died mid-run.
	 *
	 * @return array<string, mixed> The report.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	public function retryReport(BulkJob $job, bool $stalled): array {
		$report = ($job->getReport() ?? []);
		$report['retries'] = ((int)($report['retries'] ?? 0) + 1);
		if ($stalled === true) {
			// The worker died mid-run: say so, so the retry does not read as
			// a second runner racing the first (#3975 finding 5).
			$report['stalledRunsRecovered'] = ((int)($report['stalledRunsRecovered'] ?? 0) + 1);
		}

		$report['skippedAsAlreadyApplied'] = $job->getApplied();

		return $report;
	}//end retryReport()

	/**
	 * The previewed job row, up to its reversal fields.
	 *
	 * @param BulkJobRequest    $request  What the operator asked for.
	 * @param ResolvedSelection $resolved The selection's kind and uuids.
	 *
	 * @return array<string, mixed> The row.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	public function previewRow(BulkJobRequest $request, ResolvedSelection $resolved): array {
		return [
			'action' => $request->call->actionId,
			'parameters' => $request->call->parameters,
			'selectionType' => $resolved->kind,
			'selection' => $resolved->stored(),
			'registerId' => $request->selection->registerId,
			'schemaId' => $request->selection->schemaId,
			'justification' => $request->justification,
			'state' => BulkJob::STATE_PREVIEWED,
			'total' => count($resolved->uuids),
			'report' => ['selection' => ['kind' => $resolved->kind, 'countAtCreation' => count($resolved->uuids)]],
			'startedBy' => $request->actorUid,
		];
	}//end previewRow()

	/**
	 * The reversal window of a reversible action and its provisional deadline.
	 *
	 * Provisional: the preview has to be able to NAME the window before the
	 * job commits, and the executor re-stamps this the moment the job stops
	 * writing.
	 *
	 * @param BulkActionInterface $action The action.
	 *
	 * @return array{reversalWindow: int|null, reversibleUntil: DateTime|null} Both null for an irreversible action.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	public function reversalFields(BulkActionInterface $action): array {
		if (($action instanceof ReversibleBulkActionInterface) === false) {
			return ['reversalWindow' => null, 'reversibleUntil' => null];
		}

		$window = $action->getReversalWindow();

		return [
			'reversalWindow' => $window,
			'reversibleUntil' => (new DateTime())->modify('+'.$window.' seconds'),
		];
	}//end reversalFields()

}//end class
