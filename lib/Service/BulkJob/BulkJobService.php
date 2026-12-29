<?php

/**
 * The lifecycle of a bulk action job: create, commit, cancel, retry.
 *
 * A bulk action over four hundred statutory cases is unrecoverable when it
 * is a client-side loop. Here it is one named job: previewed before it
 * commits, run in the background with progress, reporting a per-object
 * outcome, cancellable, and carrying the reason the operator typed.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\BulkJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\BulkJob;

use InvalidArgumentException;
use OCA\OpenRegister\BackgroundJob\ProcessesJobHandlesInterface;
use OCA\OpenRegister\BulkAction\BulkActionInterface;
use OCA\OpenRegister\Db\BulkJob;
use OCA\OpenRegister\Db\BulkJobMember;
use OCA\OpenRegister\Db\IdCursor;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\OutcomeFilter;
use OCA\OpenRegister\Db\QueryPage;
use OCA\OpenRegister\Exception\BulkJobRefusedException;

/**
 * Class BulkJobService
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The lifecycle is the seam
 * between the action catalogue, the selection, the queue and the job record.
 */
class BulkJobService implements BulkJobServiceInterface {

	/**
	 * The app id every config key is stored under.
	 *
	 * @var string
	 */
	private const APP_ID = 'openregister';

	/**
	 * The instance ceiling on the largest selection one job may carry.
	 *
	 * @var string
	 */
	public const CEILING_KEY = 'bulk_job_max_selection';

	/**
	 * The default ceiling when the instance names none.
	 *
	 * @var int
	 */
	public const CEILING_DEFAULT = 1000;

	/**
	 * The instance ceiling on how much undo data one job may store.
	 *
	 * In bytes of encoded prior and applied values across every member. The
	 * bound is explicit because an unbounded undo buffer is a second copy of
	 * the register (D-2).
	 *
	 * @var string
	 */
	public const UNDO_CEILING_KEY = 'bulk_job_max_undo_bytes';

	/**
	 * The default undo ceiling: one mebibyte.
	 *
	 * @var int
	 */
	public const UNDO_CEILING_DEFAULT = 1048576;

	/**
	 * How many members one background batch walks.
	 *
	 * @var string
	 */
	public const BATCH_SIZE_KEY = 'bulk_job_batch_size';

	/**
	 * The default batch size.
	 *
	 * @var int
	 */
	public const BATCH_SIZE_DEFAULT = 25;

	/**
	 * The rules that need neither the store nor the queue.
	 *
	 * @var BulkJobRules
	 */
	private readonly BulkJobRules $rules;


	/**
	 * Constructor.
	 *
	 * @param BulkJobStore $store The job and member tables, the background queue and the log.
	 * @param BulkJobActions $actions The action catalogue, the selection resolver and the executor.
	 * @param BulkJobEnvironment $environment The object service for the job's actor, the actor lookup and the instance settings.
	 */
	public function __construct(
		private readonly BulkJobStore $store,
		private readonly BulkJobActions $actions,
		private readonly BulkJobEnvironment $environment,
	) {
		$this->rules = new BulkJobRules();
	}//end __construct()

	/**
	 * The largest selection one job may carry on this instance.
	 *
	 * @return int The ceiling.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	#[\Override]
	public function getCeiling(): int {
		$ceiling = $this->environment->appConfig->getValueInt(self::APP_ID, self::CEILING_KEY, self::CEILING_DEFAULT);

		if ($ceiling < 1) {
			return self::CEILING_DEFAULT;
		}

		return $ceiling;
	}//end getCeiling()

	/**
	 * How many members one background batch walks.
	 *
	 * @return int The batch size.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	#[\Override]
	public function getBatchSize(): int {
		$size = $this->environment->appConfig->getValueInt(self::APP_ID, self::BATCH_SIZE_KEY, self::BATCH_SIZE_DEFAULT);

		if ($size < 1) {
			return self::BATCH_SIZE_DEFAULT;
		}

		return $size;
	}//end getBatchSize()

	/**
	 * How much undo data one job may store on this instance, in bytes.
	 *
	 * @return int The ceiling.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	#[\Override]
	public function getUndoCeiling(): int {
		$ceiling = $this->environment->appConfig->getValueInt(self::APP_ID, self::UNDO_CEILING_KEY, self::UNDO_CEILING_DEFAULT);

		if ($ceiling < 1) {
			return self::UNDO_CEILING_DEFAULT;
		}

		return $ceiling;
	}//end getUndoCeiling()

	/**
	 * The action a job runs: its id and its parameters.
	 *
	 * @param string               $actionId   The action to run.
	 * @param array<string, mixed> $parameters The action's parameters.
	 *
	 * @return BulkJobActionCall The call.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	#[\Override]
	public function actionCall(string $actionId, array $parameters): BulkJobActionCall {
		return new BulkJobActionCall(actionId: $actionId, parameters: $parameters);
	}//end actionCall()

	/**
	 * The objects a job runs on: the criteria, and the register and schema they live in.
	 *
	 * @param array<string, mixed> $criteria   Either `{"ids": [...]}` or `{"query": {...}}`.
	 * @param int|null             $registerId The register the selection lives in.
	 * @param int|null             $schemaId   The schema the selection lives in.
	 *
	 * @return BulkJobSelection The selection.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	#[\Override]
	public function selection(array $criteria, ?int $registerId, ?int $schemaId): BulkJobSelection {
		return new BulkJobSelection(criteria: $criteria, registerId: $registerId, schemaId: $schemaId);
	}//end selection()

	/**
	 * Create a job from what the operator asked for, rehearse it, and write nothing.
	 *
	 * @param BulkJobRequest $request The action, the selection, the actor and the reason.
	 *
	 * @return BulkJob The previewed job.
	 *
	 * @throws InvalidArgumentException When the action, its parameters or the
	 *                                  register and schema do not resolve.
	 * @throws BulkJobRefusedException When the ceiling or a guard refuses the selection.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	#[\Override]
	public function createFromRequest(BulkJobRequest $request): BulkJob {
		return $this->preview(request: $request);
	}//end createFromRequest()

	/**
	 * Resolve, guard and rehearse a request, and write the previewed job.
	 *
	 * @param BulkJobRequest $request What the operator asked for.
	 *
	 * @return BulkJob The previewed job.
	 *
	 * @throws InvalidArgumentException When the action, its parameters or the
	 *                                  register and schema do not resolve.
	 * @throws BulkJobRefusedException When the ceiling or a guard refuses the selection.
	 */
	private function preview(BulkJobRequest $request): BulkJob {
		$action   = $this->validatedAction(request: $request);
		$resolved = $this->resolveWithinCeiling(selection: $request->selection);
		$objects  = $this->rehearse(action: $action, request: $request, uuids: $resolved->uuids);
		$row      = array_merge($this->rules->previewRow(request: $request, resolved: $resolved), $this->rules->reversalFields(action: $action));

		$pass = new BulkJobPass(
			job: $this->store->jobMapper->createFromArray($row),
			action: $action,
			actor: $this->environment->userManager->get($request->actorUid),
			objects: $objects
		);

		return $this->writePreview(pass: $pass, uuids: $resolved->uuids);
	}//end preview()

	/**
	 * The requested action, once its parameters and the job's scope pass.
	 *
	 * @param BulkJobRequest $request What the operator asked for.
	 *
	 * @return BulkActionInterface The action.
	 *
	 * @throws InvalidArgumentException When the action or its parameters do not resolve.
	 * @throws BulkJobRefusedException When the job names no register and schema.
	 */
	private function validatedAction(BulkJobRequest $request): BulkActionInterface {
		$action = $this->actions->registry->get(id: $request->call->actionId);
		$action->validateParameters(parameters: $request->call->parameters);
		$this->guards()->assertScope(registerId: $request->selection->registerId, schemaId: $request->selection->schemaId);

		return $action;
	}//end validatedAction()

	/**
	 * Resolve a selection and refuse it when it is larger than the ceiling.
	 *
	 * @param BulkJobSelection $selection The caller's selection.
	 *
	 * @return ResolvedSelection The resolved selection.
	 *
	 * @throws BulkJobRefusedException When the selection is above the ceiling.
	 */
	private function resolveWithinCeiling(BulkJobSelection $selection): ResolvedSelection {
		$ceiling  = $this->getCeiling();
		$resolved = $this->resolve(selection: $selection, ceiling: $ceiling);

		$this->guards()->assertCeiling(count: count($resolved->uuids), ceiling: $ceiling);

		return $resolved;
	}//end resolveWithinCeiling()

	/**
	 * Hydrate the selection and run the action's guards and the undo ceiling over it.
	 *
	 * @param BulkActionInterface $action  The action.
	 * @param BulkJobRequest      $request What the operator asked for.
	 * @param string[]            $uuids   The resolved uuids.
	 *
	 * @return array<string, ObjectEntity> The hydrated selection, keyed by uuid.
	 *
	 * @throws BulkJobRefusedException When a guard or the undo ceiling refuses the selection.
	 */
	private function rehearse(BulkActionInterface $action, BulkJobRequest $request, array $uuids): array {
		$objects = $this->actions->resolver->hydrate(uuids: $uuids, scope: $request->selection);
		$this->actions->executor->assertGuards(action: $action, objects: $objects);
		$this->guards()->assertUndoCeiling(job: new RehearsedJob(action: $action, objects: $objects, parameters: $request->call->parameters));

		return $objects;
	}//end rehearse()

	/**
	 * Write the previewed members of a new job and save its counts.
	 *
	 * @param BulkJobPass $pass  The new job, its action, actor and hydrated selection.
	 * @param string[]    $uuids The resolved uuids.
	 *
	 * @return BulkJob The previewed job.
	 */
	private function writePreview(BulkJobPass $pass, array $uuids): BulkJob {
		$this->actions->executor->writePreviewMembers(pass: $pass, uuids: $uuids);

		// The cursor is still zero, so refreshCounts reports nothing walked
		// while reporting what the rehearsal found.
		$this->actions->executor->refreshCounts(job: $pass->job);

		return $this->store->jobMapper->save($pass->job);
	}//end writePreview()

	/**
	 * Which kind a selection is and the uuids it stands for.
	 *
	 * @param BulkJobSelection $selection The caller's selection.
	 * @param int              $ceiling   The largest selection a job may carry.
	 *
	 * @return ResolvedSelection The resolved selection.
	 *
	 * @throws InvalidArgumentException When the selection is neither an id list nor a query.
	 */
	private function resolve(BulkJobSelection $selection, int $ceiling): ResolvedSelection {
		$kind  = $this->rules->selectionTypeOf(selection: $selection->criteria);
		$uuids = match ($kind) {
			BulkJob::SELECTION_IDS => $this->actions->resolver->idsOf(criteria: $selection->criteria),
			default => $this->actions->resolver->queryUuids(selection: $selection, ceiling: $ceiling),
		};

		return new ResolvedSelection(selection: $selection, kind: $kind, uuids: $uuids);
	}//end resolve()

	/**
	 * Commit a previewed job: re-resolve, report the delta, queue the work.
	 *
	 * @param BulkJob $job The previewed job.
	 * @param string|null $justification A reason given at commit time.
	 *
	 * @return BulkJob The running job.
	 *
	 * @throws BulkJobRefusedException When the action needs a reason and has none.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	#[\Override]
	public function commit(BulkJob $job, ?string $justification = null): BulkJob {
		if ($justification !== null && trim($justification) !== '') {
			$job->setJustification($justification);
		}

		$action = $this->actions->registry->get(id: (string)$job->getAction());
		$this->guards()->assertJustification(action: $action, job: $job);

		if ($job->getSelectionType() === BulkJob::SELECTION_QUERY) {
			$this->reconcileQuerySelection(job: $job, action: $action);
		}

		$job->setCursor(0);

		return $this->run(job: $job);
	}//end commit()

	/**
	 * Ask a running job to stop before its next object.
	 *
	 * @param BulkJob $job The job to cancel.
	 *
	 * @return BulkJob The job, cancelling or cancelled.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	#[\Override]
	public function cancel(BulkJob $job): BulkJob {
		// A stalled job has no runner left to complete the `cancelling`
		// handshake, so it is cancelled straight through (#3975 finding 5).
		if ((new BulkJobStall())->isStalled(job: $job) === true) {
			$job->setState(BulkJob::STATE_CANCELLED);

			return $this->store->jobMapper->save($job);
		}

		if ($job->getState() === BulkJob::STATE_RUNNING) {
			$job->setState(BulkJob::STATE_CANCELLING);

			return $this->store->jobMapper->save($job);
		}

		// A previewed job has never run and a paused one has no batch in
		// flight, so neither needs the `cancelling` handshake: there is no
		// runner to notice it. Cancelling straight through matters because
		// the alternative is returning the job unchanged, which reads on the
		// console as a cancel that worked and did nothing.
		if (in_array($job->getState(), [BulkJob::STATE_PREVIEWED, BulkJob::STATE_PAUSED], true) === true) {
			$job->setState(BulkJob::STATE_CANCELLED);

			return $this->store->jobMapper->save($job);
		}

		return $job;
	}//end cancel()

	/**
	 * Hold a running job where it stands, keeping its cursor.
	 *
	 * The batch already in flight finishes; the runner then reads a state
	 * that is not `running` and does not re-enqueue itself, which is what
	 * makes the pause hold rather than merely being recorded. Nothing is
	 * rolled back, so resuming carries on at the same member.
	 *
	 * A pause is not a cancel: the members that were never walked stay
	 * pending, and the job keeps its place in `ACTIVE_STATES`.
	 *
	 * @param BulkJob $job The running job.
	 *
	 * @return BulkJob The paused job.
	 *
	 * @throws BulkJobRefusedException When the job is not running.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-a-run-is-started-again-from-the-console-once-req-aoc-002
	 */
	#[\Override]
	public function pause(BulkJob $job): BulkJob {
		$this->rules->assertPausable(job: $job);
		$job->setState(BulkJob::STATE_PAUSED);

		return $this->store->jobMapper->save($job);
	}//end pause()

	/**
	 * Set a paused job running again from the member it stopped at.
	 *
	 * The cursor is left alone on purpose: a resume continues, it does not
	 * restart, so an applied member is never walked twice. Re-enqueueing is
	 * the half that matters, because pausing took the job out of the queue by
	 * letting the runner fall through without adding itself back.
	 *
	 * @param BulkJob $job The paused job.
	 *
	 * @return BulkJob The running job.
	 *
	 * @throws BulkJobRefusedException When the job is not paused.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-a-run-is-started-again-from-the-console-once-req-aoc-002
	 */
	#[\Override]
	public function resume(BulkJob $job): BulkJob {
		if ($job->getState() !== BulkJob::STATE_PAUSED) {
			throw new BulkJobRefusedException(
				message: 'Only a paused job can be resumed. This one is '.$job->getState().'.',
				reason: 'not-resumable',
				details: ['state' => $job->getState()]
			);
		}

		return $this->run(job: $job);
	}//end resume()

	/**
	 * Retry a job that stopped part way, without repeating a member.
	 *
	 * A running job that has stalled (see BulkJobStall) counts as stopped.
	 *
	 * @param BulkJob $job The stopped job.
	 *
	 * @return BulkJob The running job.
	 *
	 * @throws BulkJobRefusedException When the job has nothing to retry.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	#[\Override]
	public function retry(BulkJob $job): BulkJob {
		$stalled = (new BulkJobStall())->isStalled(job: $job);

		$this->rules->assertStopped(job: $job, stalled: $stalled);
		$this->assertMembersRemain(job: $job);

		$job->setReport($this->rules->retryReport(job: $job, stalled: $stalled));
		$job->setCursor(0);

		return $this->run(job: $job);
	}//end retry()

	/**
	 * Refuse a retry of a job whose every member has been applied.
	 *
	 * @param BulkJob $job The job.
	 *
	 * @return void
	 *
	 * @throws BulkJobRefusedException When no member is pending.
	 */
	private function assertMembersRemain(BulkJob $job): void {
		$remaining = $this->store->memberMapper->findPendingBatch(jobId: (int)$job->getId(), cursor: new IdCursor(afterId: 0, limit: 1));

		if ($remaining === []) {
			throw new BulkJobRefusedException(
				message: 'Every member of this job has already been applied, so there is nothing to retry.',
				reason: 'nothing-to-retry',
				details: ['applied' => $job->getApplied()]
			);
		}
	}//end assertMembersRemain()

	/**
	 * Set a job running, save it and queue its runner.
	 *
	 * @param BulkJob $job The job to run.
	 *
	 * @return BulkJob The saved, running job.
	 */
	private function run(BulkJob $job): BulkJob {
		$job->setState(BulkJob::STATE_RUNNING);
		$saved = $this->store->jobMapper->save($job);

		$this->store->jobList->add(ProcessesJobHandlesInterface::BULK_JOB_RUNNER, ['job_id' => $saved->getId()]);

		return $saved;
	}//end run()

	/**
	 * Walk one batch of a running job, as the actor who created it.
	 *
	 * @param BulkJob $job The running job.
	 * @param int $batchSize How many members to walk.
	 *
	 * @return bool True when members remain.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	#[\Override]
	public function processBatch(BulkJob $job, int $batchSize): bool {
		$actor = $this->environment->userManager->get((string)$job->getStartedBy());

		if ($actor === null) {
			$this->failWithoutActor(job: $job);

			return false;
		}

		return $this->environment->objectService->runAs(
			$actor,
			fn (): bool => $this->actions->executor->processBatch(job: $job, batchSize: $batchSize)
		);
	}//end processBatch()

	/**
	 * Fail a job whose creating account no longer exists, saying why.
	 *
	 * @param BulkJob $job The job.
	 *
	 * @return void
	 */
	private function failWithoutActor(BulkJob $job): void {
		$this->store->logger->error(
			message: '[BulkJobService] The job\'s actor no longer exists',
			context: ['job' => $job->getUuid(), 'actor' => $job->getStartedBy()]
		);

		$job->setState(BulkJob::STATE_FAILED);
		$report = ($job->getReport() ?? []);
		$report['fatal'] = 'the account that created this job no longer exists';
		$job->setReport($report);
		$this->store->jobMapper->save($job);
	}//end failWithoutActor()

	/**
	 * A page of a job's per-object outcomes.
	 *
	 * @param BulkJob $job The job.
	 * @param OutcomeFilter|null $filter The outcome to keep (any when null) and the page; the first 100 when null.
	 *
	 * @return BulkJobMember[] The members.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	#[\Override]
	public function members(BulkJob $job, ?OutcomeFilter $filter=null): array {
		$filter ??= new OutcomeFilter(outcome: null, page: new QueryPage(limit: 100, offset: 0));
		return $this->store->memberMapper->findByJob(jobId: (int)$job->getId(), filter: $filter);
	}//end members()

	/**
	 * Re-resolve a query selection and report what changed since creation.
	 *
	 * @param BulkJob $job The job being committed.
	 * @param BulkActionInterface $action The action.
	 *
	 * @return void
	 */
	private function reconcileQuerySelection(BulkJob $job, BulkActionInterface $action): void {
		$selection = new BulkJobSelection(criteria: ($job->getSelection() ?? []), registerId: $job->getRegisterId(), schemaId: $job->getSchemaId());
		$current   = $this->actions->resolver->queryUuids(selection: $selection, ceiling: $this->getCeiling());
		$added     = $this->recordDelta(job: $job, current: $current);

		if ($added === []) {
			return;
		}

		$pass = new BulkJobPass(
			job: $job,
			action: $action,
			objects: $this->actions->resolver->hydrate(uuids: $added, scope: $selection),
			actor: $this->environment->userManager->get((string)$job->getStartedBy())
		);
		$this->addMembers(pass: $pass, uuids: $added);
	}//end reconcileQuerySelection()

	/**
	 * Report how a query selection changed between creation and commit.
	 *
	 * @param BulkJob  $job     The job being committed.
	 * @param string[] $current The uuids the query matches now.
	 *
	 * @return string[] The uuids that joined the selection since creation.
	 */
	private function recordDelta(BulkJob $job, array $current): array {
		$known = $this->store->memberMapper->findUuidsByJob(jobId: (int)$job->getId());
		$added = array_values(array_diff($current, $known));
		$gone  = array_values(array_diff($known, $current));

		$report          = ($job->getReport() ?? []);
		$report['delta'] = [
			'countAtCreation' => $job->getTotal(),
			'countAtCommit' => count($current),
			'added' => count($added),
			'removed' => count($gone),
		];
		$job->setReport($report);

		return $added;
	}//end recordDelta()

	/**
	 * Write the members that joined a query selection and count them in.
	 *
	 * @param BulkJobPass $pass  The job, its action, actor and the hydrated additions.
	 * @param string[]    $uuids The added uuids.
	 *
	 * @return void
	 */
	private function addMembers(BulkJobPass $pass, array $uuids): void {
		$this->actions->executor->writeAddedMembers(pass: $pass, uuids: $uuids);

		$pass->job->setTotal(($pass->job->getTotal() + count($uuids)));
	}//end addMembers()

	/**
	 * The refusals a job has to get past, built with this instance's ceiling.
	 *
	 * @return BulkJobGuards The guards.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	private function guards(): BulkJobGuards {
		return new BulkJobGuards(undoCeiling: $this->getUndoCeiling());
	}//end guards()

}//end class
