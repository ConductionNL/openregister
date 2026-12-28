<?php

/**
 * OpenRegister Harvest Pipeline Service
 *
 * Orchestrates the CKAN-style three-stage harvest pipeline (gather, fetch,
 * import) for a single sync Source. Transport is delegated to an injected
 * SourceFetcherInterface so the orchestration is unit-testable without real
 * network or database I/O; mapping reuses MappingService, persistence reuses
 * ObjectService::saveObject (which validates against the target schema), and
 * conflict resolution reuses SyncConflictResolver.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sync
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Service\Sync;

use OCA\OpenRegister\Db\Mapping;
use OCA\OpenRegister\Db\MappingMapperInterface;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Db\SyncRecord;
use OCA\OpenRegister\Db\SyncRecordInputs;
use OCA\OpenRegister\Db\SyncRecordMapperInterface;
use OCA\OpenRegister\Service\MappingService;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use Psr\Log\LoggerInterface;
use Throwable;
use RuntimeException;

/**
 * Runs the gather -> fetch -> import pipeline for one source.
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class HarvestPipelineService implements HarvestPipelineServiceInterface {

	/**
	 * Default batch size when a source does not configure one.
	 */
	public const DEFAULT_BATCH_SIZE = 50;

	/**
	 * Items one run takes when a source sets no maxItemsPerRun.
	 */
	public const DEFAULT_MAX_ITEMS_PER_RUN = 1000;

	/**
	 * The most items one run may take, whatever the source sets.
	 */
	public const MAX_ITEMS_PER_RUN = 10000;

	/**
	 * The most per-item errors a run summary lists.
	 */
	public const MAX_SUMMARY_ERRORS = 100;

	/**
	 * The import-summary counter each settled status increments.
	 *
	 * @var array<string, string>
	 */
	private const SUMMARY_KEY_BY_STATUS = [
		SyncRecordStatus::UNCHANGED => 'unchanged',
		SyncRecordStatus::CONFLICT => 'conflicts',
		SyncRecordStatus::SHADOWED => 'shadowed',
		SyncRecordStatus::REJECTED => 'rejected',
	];

	/**
	 * The status a collision decision settles an unwritten record under; anything unlisted defers to a person.
	 *
	 * @var array<string, string>
	 */
	private const UNWRITTEN_STATUS_BY_DECISION = [
		SyncConflictResolver::KEEP_LOCAL => SyncRecordStatus::SHADOWED,
		SyncConflictResolver::REJECT_SOURCE => SyncRecordStatus::REJECTED,
	];

	/**
	 * The summary counters of records the run processed, whatever their outcome.
	 *
	 * @var array<int, string>
	 */
	private const PROCESSED_KEYS = ['created', 'updated', 'unchanged', 'conflicts', 'shadowed', 'rejected'];

	/**
	 * Records what a batch fetcher gathered, and what it could not.
	 *
	 * @var HarvestBatchRecords
	 */
	private readonly HarvestBatchRecords $batchRecords;

	/**
	 * Says whether a harvested item collides with a local object, and what to do about it.
	 *
	 * @var HarvestCollisionCheck
	 */
	private readonly HarvestCollisionCheck $collisions;

	/**
	 * Writes a harvested item's object and records it IMPORTED.
	 *
	 * @var HarvestObjectWriter
	 */
	private readonly HarvestObjectWriter $writer;

	/**
	 * Constructor.
	 *
	 * @param SyncRecordMapperInterface $syncRecordMapper Per-record tracking persistence
	 * @param HarvestImportServices $importServices Mapping, persistence and conflict resolution for the import stage
	 * @param LoggerInterface $logger Logger
	 * @param HarvestHttpClient|null $http The guarded client a batch fetcher reads through (null: none; a batch run then fails)
	 */
	public function __construct(
		private readonly SyncRecordMapperInterface $syncRecordMapper,
		private readonly HarvestImportServices $importServices,
		private readonly LoggerInterface $logger,
		private readonly ?HarvestHttpClient $http = null,
	) {
		$this->batchRecords = new HarvestBatchRecords(syncRecordMapper: $syncRecordMapper, logger: $logger);
		$this->collisions   = new HarvestCollisionCheck(importServices: $importServices);
		$this->writer       = new HarvestObjectWriter(syncRecordMapper: $syncRecordMapper, importServices: $importServices);
	}//end __construct()

	/**
	 * Run the full pipeline for a source.
	 *
	 * @param HarvestRun $harvest The source to harvest, its transport, the execution id and the
	 *                            incremental checkpoint (null = full)
	 *
	 * @return array<string, mixed> Execution summary (counts + status)
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	#[\Override]
	public function run(HarvestRun $harvest): array {
		if ($harvest->fetcher instanceof IBatchSourceFetcher) {
			return $this->runBatch(harvest: $harvest, fetcher: $harvest->fetcher);
		}

		$gathered = $this->gather(harvest: $harvest);
		$fetched  = $this->fetchAll(harvest: $harvest, records: $gathered);

		return $this->import(harvest: $harvest, records: $fetched);
	}//end run()

	/**
	 * Run a whole-document fetcher: one read, no per-item request.
	 *
	 * Items past the source's maxItemsPerRun are left for the next run and make
	 * the batch incomplete. Every id the batch names in its errors keeps its
	 * last good record data under status fetch_error. After a complete batch,
	 * every record of the source whose id was neither returned nor named in an
	 * error is tombstoned; after an incomplete one nothing is.
	 *
	 * @param HarvestRun          $harvest The run.
	 * @param IBatchSourceFetcher $fetcher The run's fetcher.
	 *
	 * @return array<string, mixed> The run summary: the import counters plus tombstoned, complete and errorList.
	 *
	 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
	 */
	public function runBatch(HarvestRun $harvest, IBatchSourceFetcher $fetcher): array {
		$batch   = $this->gatherBatch(harvest: $harvest, fetcher: $fetcher);
		$fetched = $this->batchRecords->fetched(harvest: $harvest, batch: $batch);
		$this->batchRecords->recordErrors(harvest: $harvest, batch: $batch);

		$summary = $this->import(harvest: $harvest, records: $fetched);
		$summary['errors']   = ((int)$summary['errors'] + count($batch->errors));
		$summary['gathered'] = (count($batch->items) + count($batch->errorsById()));
		$summary = array_replace($summary, ['tombstoned' => 0, 'deleted' => 0], $this->tombstones(harvest: $harvest, batch: $batch));

		if ($batch->checkpoint !== null) {
			$harvest->source->setLastSyncToken($batch->checkpoint);
		}

		return $this->finishBatch(summary: $summary, batch: $batch);
	}//end runBatch()

	/**
	 * Read the whole document once, capped at the source's maxItemsPerRun.
	 *
	 * @param HarvestRun          $harvest The run.
	 * @param IBatchSourceFetcher $fetcher The run's fetcher.
	 *
	 * @return HarvestBatch
	 *
	 * @throws RuntimeException When no harvest HTTP client is configured.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) HarvestSourceRules is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function gatherBatch(HarvestRun $harvest, IBatchSourceFetcher $fetcher): HarvestBatch {
		if ($this->http === null) {
			throw new RuntimeException('A batch fetcher needs the harvest HTTP client; none is configured.');
		}

		return $fetcher->gatherItems(source: $harvest->source, since: $harvest->since, http: $this->http)
			->capped(max: HarvestSourceRules::maxItemsPerRun(source: $harvest->source));
	}//end gatherBatch()

	/**
	 * The tombstone pass's counters after a complete batch; nothing after an incomplete one.
	 *
	 * @param HarvestRun   $harvest The run.
	 * @param HarvestBatch $batch   The batch.
	 *
	 * @return array<string, mixed>
	 */
	private function tombstones(HarvestRun $harvest, HarvestBatch $batch): array {
		if ($batch->complete !== true) {
			return [];
		}

		$pass = new HarvestTombstonePass(
			records: $this->syncRecordMapper->tombstones(),
			objects: $this->importServices->objectService,
			logger: $this->logger
		);
		return $pass->apply(source: $harvest->source, seenIds: $batch->seenIds());
	}//end tombstones()

	/**
	 * Close a batch summary: completeness, the listed errors and the status, partial when incomplete.
	 *
	 * @param array<string, mixed> $summary The summary so far.
	 * @param HarvestBatch         $batch   The batch.
	 *
	 * @return array<string, mixed>
	 */
	private function finishBatch(array $summary, HarvestBatch $batch): array {
		$summary['complete']  = $batch->complete;
		$summary['errorList'] = $this->batchRecords->errorList(batch: $batch);
		$summary['status']    = $this->deriveStatus(summary: $summary);
		if ($batch->complete === false && $summary['status'] === 'success') {
			$summary['status'] = 'partial';
		}

		return $summary;
	}//end finishBatch()

	/**
	 * Gather stage: identify records and create pending tracking rows.
	 *
	 * @param HarvestRun $harvest The run: source, transport, execution id and checkpoint
	 *
	 * @return SyncRecord[] The created pending tracking rows
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	public function gather(HarvestRun $harvest): array {
		$externalIds = $harvest->fetcher->gather(source: $harvest->source, since: $harvest->since);

		$execution = SyncRecordInputs::execution(source: $harvest->source, executionId: $harvest->executionId);
		$records   = [];
		foreach ($externalIds as $externalId) {
			$records[] = $this->syncRecordMapper->createPending(execution: $execution, externalId: (string)$externalId);
		}

		$this->logger->info(
			message: sprintf('[HarvestPipeline] Gather complete: %d records identified', count($records)),
			context: ['source' => $harvest->source->getUuid(), 'execution' => $harvest->executionId]
		);

		return $records;
	}//end gather()

	/**
	 * Fetch stage: retrieve raw data for each pending record.
	 *
	 * Individual fetch failures are isolated: the record is marked
	 * fetch_error and the pipeline continues (partial-failure support).
	 *
	 * @param HarvestRun   $harvest The run: source and transport
	 * @param SyncRecord[] $records Pending records to fetch
	 *
	 * @return SyncRecord[] Records that fetched successfully
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	public function fetchAll(HarvestRun $harvest, array $records): array {
		$fetched = [];
		foreach ($records as $record) {
			try {
				$raw = $harvest->fetcher->fetch(source: $harvest->source, externalId: (string)$record->getExternalId());
				$record->setRawData($raw);
				$record->setAttempts((int)$record->getAttempts() + 1);
				$this->syncRecordMapper->transitionStatus(record: $record, newStatus: SyncRecordStatus::FETCHED);
				$fetched[] = $record;
			} catch (Throwable $e) {
				$this->markFetchFailed(record: $record, error: $e);
			}
		}//end foreach

		return $fetched;
	}//end fetchAll()

	/**
	 * Count a failed fetch as an attempt, record it as fetch_error, and say so.
	 *
	 * @param SyncRecord $record The record whose fetch failed.
	 * @param Throwable  $error  Why it failed.
	 *
	 * @return void
	 */
	private function markFetchFailed(SyncRecord $record, Throwable $error): void {
		$record->setAttempts((int)$record->getAttempts() + 1);
		$this->syncRecordMapper->recordFailure(
			record: $record,
			failure: SyncRecordInputs::failure(status: SyncRecordStatus::FETCH_ERROR, message: $error->getMessage())
		);
		$this->logger->warning(
			message: sprintf('[HarvestPipeline] Fetch failed for %s: %s', $record->getExternalId(), $error->getMessage())
		);
	}//end markFetchFailed()

	/**
	 * Import stage: map, validate, resolve conflicts and persist.
	 *
	 * @param HarvestRun   $harvest The run: source and execution id
	 * @param SyncRecord[] $records Fetched records to import
	 *
	 * @return array<string, int|string> Summary counts + overall status
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	public function import(HarvestRun $harvest, array $records): array {
		$summary = self::openSummary(executionId: $harvest->executionId, gathered: count($records));

		$target = new SourceMapping(source: $harvest->source, mapping: $this->resolveMapping(source: $harvest->source));

		foreach ($records as $record) {
			$outcome           = $this->outcomeOf(target: $target, record: $record);
			$summary[$outcome] = ((int) $summary[$outcome] + 1);
		}

		$summary['status'] = $this->deriveStatus(summary: $summary);

		$this->logCompletion(harvest: $harvest, summary: $summary);

		return $summary;
	}//end import()

	/**
	 * A run summary with every counter at zero.
	 *
	 * @param string $executionId The run's execution id
	 * @param int    $gathered    How many records were gathered
	 *
	 * @return array<string, int|string> The summary.
	 */
	private static function openSummary(string $executionId, int $gathered): array {
		return [
			'executionId' => $executionId,
			'gathered' => $gathered,
			'created' => 0,
			'updated' => 0,
			'unchanged' => 0,
			'conflicts' => 0,
			'shadowed' => 0,
			'rejected' => 0,
			'errors' => 0,
		];
	}//end openSummary()

	/**
	 * Import one record and name the counter it lands in; a failure is recorded and lands in 'errors'.
	 *
	 * @param SourceMapping $target The source and the mapping its records go through
	 * @param SyncRecord    $record The fetched record
	 *
	 * @return string The summary counter: created, updated, unchanged, conflicts or errors
	 */
	private function outcomeOf(SourceMapping $target, SyncRecord $record): string {
		try {
			return $this->importRecord(target: $target, record: $record);
		} catch (Throwable $e) {
			$this->syncRecordMapper->recordFailure(
				record: $record,
				failure: SyncRecordInputs::failure(status: SyncRecordStatus::IMPORT_ERROR, message: $e->getMessage())
			);
			$this->logger->warning(
				message: sprintf('[HarvestPipeline] Import failed for %s: %s', $record->getExternalId(), $e->getMessage())
			);
			return 'errors';
		}
	}//end outcomeOf()

	/**
	 * Log the counters of a finished import.
	 *
	 * @param HarvestRun                $harvest The run
	 * @param array<string, int|string> $summary The run summary
	 *
	 * @return void
	 */
	private function logCompletion(HarvestRun $harvest, array $summary): void {
		$this->logger->info(
			message: sprintf(
				'[HarvestPipeline] Import complete: %d created, %d updated, %d unchanged, %d conflicts, %d errors',
				$summary['created'],
				$summary['updated'],
				$summary['unchanged'],
				$summary['conflicts'],
				$summary['errors']
			),
			context: ['source' => $harvest->source->getUuid(), 'execution' => $harvest->executionId]
		);
	}//end logCompletion()

	/**
	 * Import a single fetched record and name the summary counter it increments.
	 *
	 * The D-7 decision: a record whose content is unchanged settles without a
	 * write; a first sight whose external id a local object already claims, an
	 * object edited locally since the harvest last wrote it, and an object
	 * deleted locally are collisions, settled by the source's strategy
	 * (SyncConflictResolver::strategyFor()); anything else is written.
	 *
	 * @param SourceMapping $target The source and the mapping its records go through
	 * @param SyncRecord    $record The fetched record
	 *
	 * @return string The summary counter: created, updated, unchanged, conflicts, shadowed or rejected
	 *
	 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md#requirement-collisions-are-detected-by-edit-time-and-carry-a-reason-req-haf-006
	 */
	private function importRecord(SourceMapping $target, SyncRecord $record): string {
		$item = $this->harvested(target: $target, record: $record);

		$repeated = $this->collisions->repeatedStatus(item: $item);
		if ($repeated !== null) {
			$item->record->setObjectUuid($item->trackedUuid());
			$this->settleUnwritten(item: $item, status: $repeated);
			return self::SUMMARY_KEY_BY_STATUS[$repeated];
		}

		[$reason, $localUuid] = $this->collisions->collisionOf(source: $target->source, item: $item);
		if ($reason === null) {
			return $this->writer->writeAndSettle(item: $item, target: new HarvestWriteTarget(source: $target->source, objectUuid: $localUuid));
		}

		$item->record->setConflictReason($reason);
		return $this->settleCollision(item: $item, collision: new HarvestCollision(source: $target->source, objectUuid: $localUuid));
	}//end importRecord()

	/**
	 * The resolver's decision for a collided item, by the strategy the source names for its conflict reason.
	 *
	 * @param Source          $source The source.
	 * @param HarvestedRecord $item   The collided record, its conflict reason already set.
	 *
	 * @return string The decision.
	 */
	private function collisionDecision(Source $source, HarvestedRecord $item): string {
		$resolver = $this->importServices->conflictResolver;
		$strategy = $resolver->strategyFor(
			source: $source,
			reason: (string)$item->record->getConflictReason(),
			externalId: (string)$item->record->getExternalId(),
			mapped: $item->mapped
		);

		return $resolver->resolve(strategy: $strategy, conflict: new SyncConflict(localChanged: true));
	}//end collisionDecision()

	/**
	 * Settle a collision by the strategy's decision.
	 *
	 * Apply: the local object is updated (its previous state stays a version)
	 * and the record is imported. Any other decision settles the record
	 * without a write (settleByDecision()).
	 *
	 * @param HarvestedRecord  $item      The record being imported, its conflict reason already set.
	 * @param HarvestCollision $collision The source and the local object the collision concerns.
	 *
	 * @return string The summary counter.
	 *
	 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md#requirement-a-collision-follows-the-sources-strategy-or-a-decision-table-req-haf-007
	 */
	private function settleCollision(HarvestedRecord $item, HarvestCollision $collision): string {
		$decision = $this->collisionDecision(source: $collision->source, item: $item);
		if ($decision === SyncConflictResolver::APPLY_SOURCE) {
			return $this->writer->writeAndSettle(item: $item, target: new HarvestWriteTarget(source: $collision->source, objectUuid: $collision->objectUuid));
		}

		$item->record->setObjectUuid($collision->objectUuid);
		return $this->settleByDecision(item: $item, decision: $decision);
	}//end settleCollision()

	/**
	 * Settle a collided record that the decision does not write.
	 *
	 * Keep local: shadowed, payload kept. Defer: conflict, payload kept for a
	 * person. Reject: rejected, payload cleared, never linked. Anything else
	 * defers. The record already names the local object the collision concerns.
	 *
	 * @param HarvestedRecord $item     The record being imported.
	 * @param string          $decision The resolver's decision.
	 *
	 * @return string The summary counter.
	 *
	 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md#requirement-a-collision-follows-the-sources-strategy-or-a-decision-table-req-haf-007
	 */
	private function settleByDecision(HarvestedRecord $item, string $decision): string {
		if ($decision === SyncConflictResolver::REJECT_SOURCE) {
			$item->record->setRawData(null);
			$item->record->setObjectUuid(null);
		}

		$status = (self::UNWRITTEN_STATUS_BY_DECISION[$decision] ?? SyncRecordStatus::CONFLICT);
		$this->settleUnwritten(item: $item, status: $status);
		return self::SUMMARY_KEY_BY_STATUS[$status];
	}//end settleByDecision()

	/**
	 * Map a fetched record and find the earlier tracking row for its external id.
	 *
	 * @param SourceMapping $target The source and the mapping its records go through
	 * @param SyncRecord    $record The fetched record
	 *
	 * @return HarvestedRecord The record with its mapped content, hash and earlier row
	 */
	private function harvested(SourceMapping $target, SyncRecord $record): HarvestedRecord {
		$mapped = $this->writablePayload(target: $target, record: $record);

		return new HarvestedRecord(
			record: $record,
			mapped: $mapped,
			hash: $this->contentHash(data: $mapped),
			tracked: $this->trackedFor(target: $target, record: $record)
		);
	}//end harvested()

	/**
	 * The earlier tracking row a fetched record is compared against (change detection), or null.
	 *
	 * @param SourceMapping $target The source and the mapping its records go through
	 * @param SyncRecord    $record The fetched record
	 *
	 * @return SyncRecord|null
	 */
	private function trackedFor(SourceMapping $target, SyncRecord $record): ?SyncRecord {
		$previous = $this->syncRecordMapper->findByExternalId(
			sourceId: (int)$target->source->getId(),
			externalId: (string)$record->getExternalId()
		);

		// The record of an earlier harvest, never the one being written now.
		if ($previous !== null && $previous->getId() !== $record->getId()) {
			return $previous;
		}

		return null;
	}//end trackedFor()

	/**
	 * The payload a harvest (or a use-harvested resolution) writes for a raw item:
	 * the raw item through the source's mapping, every protectedFields property
	 * removed, and the provenance properties set after mapping so the mapping
	 * cannot override them.
	 *
	 * @param SourceMapping $target The source and its mapping (null mapping: pass-through).
	 * @param SyncRecord    $record The harvested record: its raw item and external id.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md#requirement-protected-fields-and-provenance-are-never-taken-from-the-source-req-haf-008
	 */
	public function writablePayload(SourceMapping $target, SyncRecord $record): array {
		$mapped = $this->applyMapping(mapping: $target->mapping, raw: ($record->getRawData() ?? []));

		return HarvestSourceRules::guarded(
			source: $target->source,
			payload: $mapped,
			externalId: (string)$record->getExternalId()
		);
	}//end writablePayload()

	/**
	 * Settle a record that was not written.
	 *
	 * The caller has already set the local object the record names (null: none).
	 *
	 * @param HarvestedRecord $item   The record being imported.
	 * @param string          $status The new status.
	 *
	 * @return void
	 */
	private function settleUnwritten(HarvestedRecord $item, string $status): void {
		$item->record->setContentHash($item->hash);
		// No write: the last harvest write is still the one the previous record names.
		$item->record->setLastAppliedAt($item->tracked?->getLastAppliedAt());
		$this->syncRecordMapper->transitionStatus(record: $item->record, newStatus: $status);
	}//end settleUnwritten()

	/**
	 * Apply the configured mapping to a raw record (pass-through when none).
	 *
	 * @param Mapping|null $mapping The mapping entity
	 * @param array<string, mixed> $raw The raw record
	 *
	 * @return array<string, mixed> The mapped record
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	public function applyMapping(?Mapping $mapping, array $raw): array {
		if ($mapping === null) {
			return $raw;
		}

		return $this->importServices->mappingService->executeMapping(mapping: $mapping, input: $raw);
	}//end applyMapping()

	/**
	 * Deterministic content hash for change detection.
	 *
	 * @param array<string, mixed> $data The mapped record
	 *
	 * @return string A stable SHA-256 hash
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	public function contentHash(array $data): string {
		return $this->collisions->contentHash(data: $data);
	}//end contentHash()

	/**
	 * Derive the overall execution status from the summary counts.
	 *
	 * @param array<string, mixed> $summary The summary
	 *
	 * @return string success | partial | failed
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	public function deriveStatus(array $summary): string {
		$processed = 0;
		foreach (self::PROCESSED_KEYS as $key) {
			$processed += (int)($summary[$key] ?? 0);
		}

		if ((int)($summary['errors'] ?? 0) === 0) {
			return 'success';
		}

		if ($processed === 0) {
			return 'failed';
		}

		return 'partial';
	}//end deriveStatus()

	/**
	 * Resolve the configured Mapping entity for a source, if any.
	 *
	 * @param Source $source The source
	 *
	 * @return Mapping|null The mapping or null when none/unresolvable
	 */
	private function resolveMapping(Source $source): ?Mapping {
		$mappingId = $source->getMappingId();
		if ($mappingId === null) {
			return null;
		}

		try {
			return $this->importServices->mappingMapper->find($mappingId);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: sprintf('[HarvestPipeline] Mapping %d not resolvable: %s', $mappingId, $e->getMessage())
			);
			return null;
		}
	}//end resolveMapping()

}//end class
