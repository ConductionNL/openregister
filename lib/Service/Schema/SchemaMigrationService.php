<?php

/**
 * SchemaMigrationService — declarative, auditable, rollback-capable object
 * migration over a schema's population.
 *
 * Wraps the pure {@see SchemaMigrationPlanner} with persistence and the
 * standard object save pipeline:
 *
 *  - preview: apply a plan to a bounded sample, returning before/after
 *    pairs WITHOUT persisting (the planner never mutates its input);
 *  - execute (batched, driven by {@see \OCA\OpenRegister\BackgroundJob\SchemaRunJob}):
 *    for each object, apply the transform chain in memory; an object whose
 *    chain fails is recorded as a failure and left untouched (no partial
 *    write — the no-data-loss guard); a changed object is persisted through
 *    {@see \OCA\OpenRegister\Service\ObjectService::saveObject} so audit
 *    trail, content versions, events (under bulk-suppression) and
 *    system-context attribution all apply, capturing its pre/post version
 *    and a pre-migration data snapshot for rollback;
 *  - rollback: restore each touched object's pre-migration snapshot forward
 *    through the save pipeline, skipping (and reporting as a conflict) any
 *    object whose current version no longer matches the recorded
 *    post-migration version.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schema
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

namespace OCA\OpenRegister\Service\Schema;

use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\OutcomeFilter;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\SchemaRun;
use OCA\OpenRegister\Db\SchemaRunEntry;
use OCA\OpenRegister\Db\SchemaRunEntryMapperInterface;
use OCA\OpenRegister\Db\SchemaRunMapperInterface;
use OCA\OpenRegister\Exception\SchemaRunConcurrencyException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\WriteCause;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Service\Schemas\IdentityRewriteScope;


/**
 * Declarative migration engine with rollback.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The thirteenth class is WriteCause, the ambient
 *                                                  audit-cause frame its object reads run in.
 */
class SchemaMigrationService implements SchemaMigrationServiceInterface, SchemaBatchMigratorInterface {

	use SchemaRunPopulation;

	// DEFAULT_PREVIEW_SAMPLE is declared on SchemaMigrationServiceInterface.

	/**
	 * Default per-batch object count.
	 *
	 * @var int
	 */
	public const DEFAULT_BATCH = 100;

	/**
	 * The report of a migration run that has processed nothing.
	 *
	 * @var array<string, int>
	 */
	private const EMPTY_REPORT = ['migrated' => 0, 'unchanged' => 0, 'failed' => 0];

	/**
	 * The type and state a new migration run starts with.
	 *
	 * @var array<string, string>
	 */
	private const RUNNING_MIGRATION = ['type' => SchemaRun::TYPE_MIGRATION, 'state' => SchemaRun::STATE_RUNNING];

	/**
	 * Run persistence.
	 *
	 * @var SchemaRunMapperInterface
	 */
	private readonly SchemaRunMapperInterface $runMapper;

	/**
	 * Per-object run entries.
	 *
	 * @var SchemaRunEntryMapperInterface
	 */
	private readonly SchemaRunEntryMapperInterface $runEntryMapper;

	/**
	 * Schema lookup.
	 *
	 * @var SchemaMapperInterface
	 */
	private readonly SchemaMapperInterface $schemaMapper;

	/**
	 * Object read/save pipeline.
	 *
	 * @var ObjectOperationsInterface
	 */
	private readonly ObjectOperationsInterface $objectService;

	/**
	 * The `renameSchema` operation, which changes the schema rather than its objects.
	 *
	 * @var SchemaSlugRename
	 */
	private readonly SchemaSlugRename $slugRename;

	/**
	 * Constructor.
	 *
	 * @param SchemaMigrationPlanner $planner Pure transform engine.
	 * @param SchemaPopulationRuns   $runs    The run ledger, the schema lookup and the object population.
	 */
	public function __construct(
		private readonly SchemaMigrationPlanner $planner,
		SchemaPopulationRuns $runs,
	) {
		$this->runMapper      = $runs->runMapper;
		$this->runEntryMapper = $runs->runEntryMapper;
		$this->schemaMapper   = $runs->schemaMapper;
		$this->objectService  = $runs->objectService;
		$this->slugRename     = new SchemaSlugRename(runs: $runs);
	}//end __construct()

	/**
	 * Validate a migration plan structurally.
	 *
	 * @param array<int, array<string, mixed>> $plan The transform chain.
	 *
	 * @return array<int, string> Problems (empty when valid).
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function validatePlan(array $plan): array {
		if (SchemaSlugRename::isSlugRename(plan: $plan) === true) {
			return SchemaSlugRename::problems(plan: $plan);
		}

		return $this->planner->validatePlan($plan);
	}//end validatePlan()

	/**
	 * Preview a plan against a bounded sample without persisting.
	 *
	 * @param MigrationRequest $request    The schema, its register and the transform chain.
	 * @param int              $sampleSize The sample size.
	 *
	 * @return array<int, array<string, mixed>> Before/after pairs.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function previewSample(MigrationRequest $request, int $sampleSize = self::DEFAULT_PREVIEW_SAMPLE): array {
		if (SchemaSlugRename::isSlugRename(plan: $request->plan) === true) {
			// A slug rename changes no object: its preview is the one change it makes.
			return [$this->slugRename->preview(request: $request)];
		}

		$objects = $this->loadSample(request: $request, sampleSize: $sampleSize);

		return array_map(fn (ObjectEntity $object): array => $this->previewPair(object: $object, plan: $request->plan), $objects);
	}//end previewSample()

	/**
	 * Start a migration run for a migration request.
	 *
	 * @param MigrationRequest $request   The schema, register, plan and options.
	 * @param string|null      $startedBy The starting user.
	 *
	 * @return SchemaRun The created run.
	 *
	 * @throws SchemaRunConcurrencyException When an active run exists.
	 * @throws \InvalidArgumentException When the plan is invalid.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function startMigration(MigrationRequest $request, ?string $startedBy = null): SchemaRun {
		if (SchemaSlugRename::isSlugRename(plan: $request->plan) === true) {
			return $this->slugRename->run(request: $request, startedBy: $startedBy);
		}

		$this->assertValidPlan(plan: $request->plan);
		$this->assertNoActiveRun(schemaId: $request->schemaId);
		$scope = ['schemaId' => $request->schemaId, 'registerId' => $request->registerId];

		return $this->runMapper->createFromArray(
			$scope + self::RUNNING_MIGRATION + [
				'plan' => $request->plan,
				'options' => $request->options,
				'total' => $this->countPopulation(schemaId: $request->schemaId, registerId: $request->registerId),
				'startedBy' => $startedBy,
				'report' => self::EMPTY_REPORT + $this->declareRenameTargets(schemaId: $request->schemaId, plan: $request->plan),
			]
		);

	}//end startMigration()

	/**
	 * Process one batch of a migration run.
	 *
	 * @param SchemaRun $run The run.
	 * @param int $batchSize The batch size.
	 *
	 * @return bool True when more work remains.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function processBatch(SchemaRun $run, int $batchSize = self::DEFAULT_BATCH): bool {
		$schema = $this->schemaMapper->find($run->getSchemaId());
		$objects = $this->nextBatch(run: $run, batchSize: $batchSize);
		if ($objects === []) {
			$this->retireRenamedProperties(run: $run);
			return false;
		}

		$batch = new SchemaRunBatch(run: $run, schema: $schema, emptyReport: self::EMPTY_REPORT);
		foreach ($objects as $object) {
			if ($this->migrateOne(batch: $batch, object: $object) === false) {
				return $this->haltBatch(batch: $batch);
			}
		}

		return $this->saveBatch(batch: $batch);
	}//end processBatch()

	/**
	 * Roll a completed or failed migration run back.
	 *
	 * Restores each migrated object's pre-migration snapshot forward through
	 * the save pipeline, but only when the object's current version still
	 * equals the recorded post-migration version; otherwise the object is
	 * conflict-skipped and reported. A run can be rolled back only once.
	 *
	 * @param int $runId The migration run id.
	 * @param string|null $startedBy The user performing the rollback.
	 *
	 * @return SchemaRun The rollback result on the original run.
	 *
	 * @throws SchemaRunConcurrencyException When the run was already rolled back.
	 * @throws \InvalidArgumentException When the run is not a migration.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function rollback(int $runId, ?string $startedBy = null): SchemaRun {
		$run = $this->runMapper->find($runId);
		$this->assertRollbackable(run: $run, runId: $runId);
		if (SchemaSlugRename::isSlugRename(plan: ($run->getPlan() ?? [])) === true) {
			return $this->rollBackSlugRename(run: $run);
		}

		$this->restoreRenamedProperties(run: $run);
		$batch = new SchemaRunBatch(run: $run, schema: $this->schemaMapper->find($run->getSchemaId()), emptyReport: []);
		$entries = $this->runEntryMapper->findByRun(runId: $runId, filter: new OutcomeFilter(outcome: SchemaRunEntry::OUTCOME_MIGRATED));
		$tally = new SchemaRollbackTally();
		foreach ($entries as $entry) {
			$rollback        = new SchemaEntryRollbackRun();
			$rollback->batch = $batch;
			$rollback->entry = $entry;
			$rollback->tally = $tally;
			$this->rollbackOne(rollback: $rollback);
		}

		$this->markRolledBack(run: $run, tally: $tally);

		return $run;
	}//end rollback()

	/**
	 * Undo a slug rename run and persist it as rolled back.
	 *
	 * @param SchemaRun $run The slug rename run.
	 *
	 * @return SchemaRun The run.
	 *
	 * @spec openspec/changes/modelling-rename-without-loss/specs/schema-migration/spec.md#requirement-a-record-type-can-be-renamed-without-breaking-its-links
	 */
	private function rollBackSlugRename(SchemaRun $run): SchemaRun {
		$tally  = $this->slugRename->rollback(run: $run);
		$report = ($run->getReport() ?? []);
		$report['rollback'] = $tally;
		$run->setReport($report);
		$run->setState(SchemaRun::STATE_ROLLED_BACK);
		$this->runMapper->save($run);

		return $run;
	}//end rollBackSlugRename()

	/**
	 * Declare the target of each field rename on the schema before any value moves.
	 *
	 * Without it a value renamed to a name the schema does not declare has no column
	 * and is dropped on save, while the run reports it migrated.
	 *
	 * @param int                              $schemaId The schema id.
	 * @param array<int, array<string, mixed>> $plan     The transform chain.
	 *
	 * @return array<string, mixed> The report entry recording what was declared; empty when nothing was.
	 *
	 * @spec openspec/changes/modelling-rename-without-loss/specs/schema-migration/spec.md#requirement-migrations-are-reachable-from-the-schema-page
	 */
	private function declareRenameTargets(int $schemaId, array $plan): array {
		$schema   = $this->schemaMapper->find(id: $schemaId, _rbac: false, _multitenancy: false);
		$declared = PropertyRenameDeclarations::declare(properties: $schema->getProperties(), plan: $plan);
		if (PropertyRenameDeclarations::changed(record: $declared['record']) === false) {
			return [];
		}

		$schema->setProperties($declared['properties']);
		$this->schemaMapper->update($schema);

		return [PropertyRenameDeclarations::REPORT_KEY => $declared['record']];
	}//end declareRenameTargets()

	/**
	 * Drop the renamed-away properties of a run that completed without a failure.
	 *
	 * @param SchemaRun $run The finished run.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/modelling-rename-without-loss/specs/schema-migration/spec.md#requirement-migrations-are-reachable-from-the-schema-page
	 */
	private function retireRenamedProperties(SchemaRun $run): void {
		$report = ($run->getReport() ?? []);
		$record = ($report[PropertyRenameDeclarations::REPORT_KEY] ?? null);
		if ($run->getState() !== SchemaRun::STATE_COMPLETED
			|| PropertyRenameDeclarations::changed(record: $record) === false
			|| (int)($report['failed'] ?? 0) > 0
		) {
			return;
		}

		$schema = $this->schemaMapper->find(id: $run->getSchemaId(), _rbac: false, _multitenancy: false);
		$schema->setProperties(PropertyRenameDeclarations::retire(properties: $schema->getProperties(), record: $record));
		$this->schemaMapper->update($schema);
	}//end retireRenamedProperties()

	/**
	 * Put back the definitions a run's field renames changed, before its values are restored.
	 *
	 * @param SchemaRun $run The run being rolled back.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/modelling-rename-without-loss/specs/schema-migration/spec.md#requirement-migrations-are-reachable-from-the-schema-page
	 */
	private function restoreRenamedProperties(SchemaRun $run): void {
		$record = (($run->getReport() ?? [])[PropertyRenameDeclarations::REPORT_KEY] ?? null);
		if (PropertyRenameDeclarations::changed(record: $record) === false) {
			return;
		}

		$schema = $this->schemaMapper->find(id: $run->getSchemaId(), _rbac: false, _multitenancy: false);
		$schema->setProperties(PropertyRenameDeclarations::restore(properties: $schema->getProperties(), record: $record));
		$this->schemaMapper->update($schema);
	}//end restoreRenamedProperties()

	/**
	 * Add the rollback counts to the run's report and persist it as rolled back.
	 *
	 * @param SchemaRun           $run   The run.
	 * @param SchemaRollbackTally $tally The restored and conflict counts.
	 *
	 * @return void
	 */
	private function markRolledBack(SchemaRun $run, SchemaRollbackTally $tally): void {
		$report = ($run->getReport() ?? []);
		$report['rollback'] = $tally->toArray();
		$run->setReport($report);
		$run->setState(SchemaRun::STATE_ROLLED_BACK);
		$this->runMapper->save($run);

	}//end markRolledBack()

	/**
	 * Refuse an invalid plan.
	 *
	 * @param array<int, array<string, mixed>> $plan The transform chain.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the plan is invalid.
	 */
	private function assertValidPlan(array $plan): void {
		$problems = $this->planner->validatePlan($plan);
		if (count($problems) > 0) {
			throw new InvalidArgumentException(implode(' ', $problems));
		}

	}//end assertValidPlan()

	/**
	 * One before/after pair of a preview.
	 *
	 * @param ObjectEntity                     $object The sampled object.
	 * @param array<int, array<string, mixed>> $plan   The transform chain.
	 *
	 * @return array<string, mixed> The pair.
	 */
	private function previewPair(ObjectEntity $object, array $plan): array {
		$before = $object->getObject();
		$result = $this->planner->apply($before, $plan);

		return [
			'uuid' => $object->getUuid(),
			'before' => $before,
			'after' => $result->getData(),
			'changed' => $result->isChanged(),
			'failed' => $result->isFailed(),
			'error' => $result->getFailure(),
		];
	}//end previewPair()

	/**
	 * Migrate one object of a batch.
	 *
	 * @param SchemaRunBatch $batch  The batch.
	 * @param ObjectEntity   $object The object.
	 *
	 * @return bool False when the run must halt.
	 */
	private function migrateOne(SchemaRunBatch $batch, ObjectEntity $object): bool {
		$batch->reach(object: $object);
		$continue = $this->applyPlan(batch: $batch, object: $object);
		$batch->markProcessed();

		return $continue;
	}//end migrateOne()

	/**
	 * Apply the run's plan to one object in memory and persist a change.
	 *
	 * An object whose chain fails is recorded and left untouched: no partial write.
	 *
	 * @param SchemaRunBatch $batch  The batch.
	 * @param ObjectEntity   $object The object.
	 *
	 * @return bool False when the run must halt.
	 */
	private function applyPlan(SchemaRunBatch $batch, ObjectEntity $object): bool {
		$migration         = new SchemaObjectMigrationRun();
		$migration->batch  = $batch;
		$migration->object = $object;

		$result = $this->planner->apply($object->getObject(), ($batch->run->getPlan() ?? []));
		if ($result->isFailed() === true) {
			return $this->recordFailure(migration: $migration, message: $result->getFailure());
		}

		if ($result->isChanged() === false) {
			$batch->tally(key: 'unchanged');
			return true;
		}

		return $this->persist(migration: $migration, data: $result->getData());
	}//end applyPlan()

	/**
	 * Persist a changed object through the standard save pipeline.
	 *
	 * The entry keeps the pre-migration version and data for a rollback.
	 *
	 * @param SchemaObjectMigrationRun $migration The object's migration.
	 * @param array<string, mixed>     $data      The migrated data.
	 *
	 * @return bool False when the run must halt.
	 */
	private function persist(SchemaObjectMigrationRun $migration, array $data): bool {
		try {
			$write = new SchemaObjectWrite(data: $data, uuid: $migration->object->getUuid());
			$saved = $this->saveAs(batch: $migration->batch, write: $write);
			$migration->batch->tally(key: 'migrated');
			$this->recordMigrated(migration: $migration, saved: $saved);
		} catch (\Throwable $e) {
			return $this->recordFailure(migration: $migration, message: $e->getMessage());
		}

		return true;
	}//end persist()

	/**
	 * Record a migrated object with its pre/post version and pre-migration data.
	 *
	 * @param SchemaObjectMigrationRun $migration The object's migration.
	 * @param ObjectEntity             $saved     The object as it was saved.
	 *
	 * @return void
	 */
	private function recordMigrated(SchemaObjectMigrationRun $migration, ObjectEntity $saved): void {
		$object = $migration->object;
		$this->recordEntry(
			run: $migration->batch->run,
			entry: [
				'objectUuid' => $object->getUuid(),
				'outcome' => SchemaRunEntry::OUTCOME_MIGRATED,
				'preVersion' => $object->getVersion(),
				'postVersion' => $saved->getVersion(),
				'preData' => $object->getObject(),
			]
		);

	}//end recordMigrated()

	/**
	 * Record a failed object; the run halts when it stops on error.
	 *
	 * @param SchemaObjectMigrationRun $migration The object's migration.
	 * @param string|null              $message   Why it failed.
	 *
	 * @return bool False when the run must halt.
	 */
	private function recordFailure(SchemaObjectMigrationRun $migration, ?string $message): bool {
		$run = $migration->batch->run;
		$migration->batch->tally(key: 'failed');
		$this->recordEntry(
			run: $run,
			entry: ['objectUuid' => $migration->object->getUuid(), 'outcome' => SchemaRunEntry::OUTCOME_FAILED, 'message' => $message]
		);

		return ((bool)(($run->getOptions() ?? [])['stopOnError'] ?? false)) === false;
	}//end recordFailure()

	/**
	 * Save object data into the run's register and schema, without RBAC or multitenancy.
	 *
	 * @param SchemaRunBatch    $batch The batch.
	 * @param SchemaObjectWrite $write The object data and uuid.
	 *
	 * @return ObjectEntity The saved object.
	 */
	private function saveAs(SchemaRunBatch $batch, SchemaObjectWrite $write): ObjectEntity {
		// The audited migration is the one path that may rewrite identity values.
		return IdentityRewriteScope::run(
			fn (): ObjectEntity => $this->objectService->saveObject(
				object: $write->data,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: $batch->run->getRegisterId(), schema: $batch->schema),
					uuid: $write->uuid
				),
				_rbac: false,
				_multitenancy: false
			)
		);
	}//end saveAs()

	/**
	 * Refuse to roll back a run that is not a migration or was rolled back already.
	 *
	 * @param SchemaRun $run   The run.
	 * @param int       $runId The run id asked for.
	 *
	 * @return void
	 *
	 * @throws SchemaRunConcurrencyException When the run was already rolled back.
	 * @throws InvalidArgumentException When the run is not a migration.
	 */
	private function assertRollbackable(SchemaRun $run, int $runId): void {
		if ($run->getType() !== SchemaRun::TYPE_MIGRATION) {
			throw new InvalidArgumentException('Only migration runs can be rolled back.');
		}

		if ($run->getState() === SchemaRun::STATE_ROLLED_BACK) {
			throw new SchemaRunConcurrencyException(message: sprintf('Run #%d has already been rolled back.', $runId));
		}

	}//end assertRollbackable()

	/**
	 * Restore one migrated object, unless it is gone or was edited since.
	 *
	 * @param SchemaEntryRollbackRun $rollback The entry's rollback.
	 *
	 * @return void
	 */
	private function rollbackOne(SchemaEntryRollbackRun $rollback): void {
		$current  = $this->findCurrent(batch: $rollback->batch, uuid: $rollback->entry->getObjectUuid());
		$conflict = $this->rollbackConflict(current: $current, entry: $rollback->entry);
		if ($conflict !== null) {
			$rollback->tally->conflict();
			$this->recordOutcome(rollback: $rollback, outcome: [SchemaRunEntry::OUTCOME_CONFLICT, $conflict]);
			return;
		}

		$this->restore(rollback: $rollback);

	}//end rollbackOne()

	/**
	 * Save an object's pre-migration snapshot; a refused save is a conflict.
	 *
	 * @param SchemaEntryRollbackRun $rollback The entry's rollback.
	 *
	 * @return void
	 */
	private function restore(SchemaEntryRollbackRun $rollback): void {
		$entry = $rollback->entry;
		try {
			$this->saveAs(batch: $rollback->batch, write: new SchemaObjectWrite(data: ($entry->getPreData() ?? []), uuid: $entry->getObjectUuid()));
			$rollback->tally->restore();
			$this->recordOutcome(rollback: $rollback, outcome: [SchemaRunEntry::OUTCOME_RESTORED, null]);
		} catch (\Throwable $e) {
			$rollback->tally->conflict();
			$this->recordOutcome(rollback: $rollback, outcome: [SchemaRunEntry::OUTCOME_CONFLICT, $e->getMessage()]);
		}

	}//end restore()

	/**
	 * Why an object may not be restored, or null when it may.
	 *
	 * Conflict guard: an object gone, or edited by another writer since the migration, is skipped.
	 *
	 * @param ObjectEntity|null $current The object as it is now.
	 * @param SchemaRunEntry    $entry   The migrated entry.
	 *
	 * @return string|null The conflict message.
	 */
	private function rollbackConflict(?ObjectEntity $current, SchemaRunEntry $entry): ?string {
		if ($current === null) {
			return 'Object no longer exists.';
		}

		if ((string)$current->getVersion() !== (string)$entry->getPostVersion()) {
			return sprintf('Object modified after migration (current version %s).', (string)$current->getVersion());
		}

		return null;
	}//end rollbackConflict()

	/**
	 * Read an object as it is now, without RBAC or multitenancy.
	 *
	 * @param SchemaRunBatch $batch The rollback batch.
	 * @param string|null    $uuid  The object uuid.
	 *
	 * @return ObjectEntity|null The object, or null when it is gone.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) WriteCause::asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 */
	private function findCurrent(SchemaRunBatch $batch, ?string $uuid): ?ObjectEntity {
		return WriteCause::asLookup(fn () => $this->objectService->find(
			id: $uuid,
			options: new ObjectFindOptions(register: $batch->run->getRegisterId(), schema: $batch->schema),
			_rbac: false,
			_multitenancy: false
		));
	}//end findCurrent()

	/**
	 * Record a rollback per-object entry.
	 *
	 * @param SchemaEntryRollbackRun           $rollback The entry's rollback.
	 * @param array{0: string, 1: string|null} $outcome  The outcome and its message.
	 *
	 * @return void
	 */
	private function recordOutcome(SchemaEntryRollbackRun $rollback, array $outcome): void {
		$this->recordEntry(
			run: $rollback->batch->run,
			entry: ['objectUuid' => $rollback->entry->getObjectUuid(), 'outcome' => $outcome[0], 'message' => $outcome[1]]
		);

	}//end recordOutcome()

	/**
	 * Load a bounded sample of the request's objects.
	 *
	 * @param MigrationRequest $request    The schema and register to sample.
	 * @param int              $sampleSize The sample size.
	 *
	 * @return ObjectEntity[] The objects.
	 */
	private function loadSample(MigrationRequest $request, int $sampleSize): array {
		$result = $this->objectService->findAll(
			config: [
				'limit' => $sampleSize,
				'filters' => [
					'register' => $request->registerId,
					'schema' => $request->schemaId,
				],
			],
			_rbac: false,
			_multitenancy: false
		);

		return array_values(array_filter($result, static fn ($o) => $o instanceof ObjectEntity));
	}//end loadSample()
}//end class
