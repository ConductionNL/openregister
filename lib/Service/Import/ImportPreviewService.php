<?php

/**
 * The previewed import: decide every row, write none, then apply what was
 * decided.
 *
 * A preview produced by a different code path than the write is a preview
 * that can be wrong, so there is one path here and it runs twice: once in a
 * mode that decides and commits nothing, and once that applies the decisions
 * it kept (D-1). Between the two, the operator reads how many rows would be
 * created, updated, skipped and refused, and why each refusal was refused.
 *
 * The decisive steps are the import path's own. A saved column mapping is
 * applied by {@see \OCA\OpenRegister\Service\MigrationPack\MappingEngine},
 * the row becomes an object through
 * {@see \OCA\OpenRegister\Service\ImportService::transformCsvRow()},
 * it is validated by {@see \OCA\OpenRegister\Service\Object\ValidateObject}
 * and written by {@see \OCA\OpenRegister\Service\ObjectService::saveObjects()}.
 * What this service adds is the step that was missing: the decision, taken
 * against a declared conflict policy and a declared match key, kept, shown,
 * and only then applied.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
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
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

use DateTime;
use InvalidArgumentException;
use OCA\OpenRegister\Db\ImportPreview;
use OCA\OpenRegister\Db\ImportPreviewRow;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\CauseFrame;
use OCA\OpenRegister\Service\WriteCause;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IUser;
use Throwable;
use OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\BulkBatchDefaults;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;

/**
 * Previews an import, then commits the preview.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The preview stands where
 * the reader, the mapping, the validator, the match lookup and the write path
 * meet. Splitting it would put the decision in one class and the reason for
 * the decision in another.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Same reason, counted a
 * second way. Two lifecycles over one record, each with its own refusals.
 * @SuppressWarnings(PHPMD.ExcessiveParameterList) Every dependency is one the
 * preview must share with the write path, which is the point: a preview that
 * resolved its own mapping or its own validator would describe an import
 * nobody runs.
 * @SuppressWarnings(PHPMD.StaticAccess) ConflictPolicy, MatchResolver's key
 * normaliser and SchemaMappingCheck are pure functions of their arguments.
 * Injecting them would let a caller substitute the rule that says a row
 * matching two objects is refused.
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
 */
class ImportPreviewService implements ImportPreviewServiceInterface {

	/**
	 * How many rows one commit batch writes.
	 *
	 * @var int
	 */
	public const COMMIT_BATCH = 100;

	/**
	 * How often the preview's progress counters are flushed while it walks.
	 *
	 * @var int
	 */
	private const PROGRESS_EVERY = 50;

	/**
	 * Constructor.
	 *
	 * @param ImportPreviewStore $store The preview and row persistence, the file reader and the logger.
	 * @param ImportPreviewMatching $matching The match lookup, the saved column mapping and the row transform.
	 * @param ImportPreviewTargets $targets The register and schema lookups, schema validation and the write path.
	 */
	public function __construct(
		private readonly ImportPreviewStore $store,
		private readonly ImportPreviewMatching $matching,
		private readonly ImportPreviewTargets $targets,
	) {
	}//end __construct()

	/**
	 * Create the preview record. Nothing is decided and nothing is written
	 * yet: this only fixes what the preview is of.
	 *
	 * @param array<string, mixed> $params Preview parameters: register, schema,
	 *                                     filePath, sourceName, format, policy,
	 *                                     matchKey, packSlug.
	 * @param IUser|null $currentUser The actor.
	 *
	 * @return ImportPreview The created preview, in state pending.
	 *
	 * @throws InvalidArgumentException When a parameter is missing or unknown.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
	 */
	#[\Override]
	public function createPreview(array $params, ?IUser $currentUser = null): ImportPreview {
		$source = $this->sourceOf(params: $params);
		$settings = $this->previewSettings(params: $params);

		return $this->store->previewMapper->createFromArray(
			data: [
				...$settings,
				...$source,
				'state' => ImportPreview::STATE_PENDING,
				'createdBy' => $currentUser?->getUID(),
			]
		);
	}//end createPreview()

	/**
	 * The source fields of a new preview: its name, format, hash and path.
	 *
	 * @param array<string, mixed> $params The preview parameters.
	 *
	 * @return array{sourceName: string, sourceFormat: string, sourceHash: string, sourcePath: string}
	 *
	 * @throws InvalidArgumentException When the file is missing or its format is unknown.
	 */
	private function sourceOf(array $params): array {
		$filePath = ImportSourceCheck::requireFile(params: $params);
		$sourceName = (string)($params['sourceName'] ?? basename($filePath));

		return [
			'sourceName' => $sourceName,
			'sourceFormat' => $this->sourceFormat(params: $params, sourceName: $sourceName),
			'sourceHash' => $this->store->reader->hash(filePath: $filePath),
			'sourcePath' => $filePath,
		];
	}//end sourceOf()

	/**
	 * The checked destination and matching settings of a new preview.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return array<string, mixed> registerId, schemaId, packSlug, policy, matchKey and causeRun.
	 *
	 * @throws InvalidArgumentException When a setting is missing or refused.
	 */
	private function previewSettings(array $params): array {
		$register = $this->resolveRegister(value: ($params['register'] ?? null));
		$schema = $this->resolveSchema(value: ($params['schema'] ?? null));
		$policy = ConflictPolicy::resolve(policy: ($params['policy'] ?? null));
		$matchKey = MatchResolver::normaliseKey(matchKey: ($params['matchKey'] ?? null));

		return [
			'registerId' => $register->getId(),
			'schemaId' => $schema->getId(),
			'packSlug' => $this->checkedPackSlug(packSlug: ($params['packSlug'] ?? null), schema: $schema),
			'policy' => $policy,
			'matchKey' => $matchKey,
			'causeRun' => $this->checkedCauseRun(causeRun: ($params['causeRun'] ?? null)),
		];
	}//end previewSettings()

	/**
	 * The run a retry names as its cause, checked to exist.
	 *
	 * A retry is a new run that names the original and never changes it
	 * (D-6). The caller decides the caller may read the original; this only
	 * refuses a cause that names no run, so a retry cannot point at nothing.
	 *
	 * @param mixed $causeRun The original run's uuid, or null for a first load.
	 *
	 * @return string|null The uuid, or null when none is named.
	 *
	 * @throws InvalidArgumentException When the uuid names no run.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-failed-rows-of-an-import-are-exportable-and-retryable-req-rcn-006
	 */
	private function checkedCauseRun(mixed $causeRun): ?string {
		if ($causeRun === null || $causeRun === '') {
			return null;
		}

		try {
			return (string)$this->store->previewMapper->findByUuid(uuid: (string)$causeRun)->getUuid();
		} catch (DoesNotExistException) {
			throw new InvalidArgumentException('The import run "'.(string)$causeRun.'" a retry names does not exist.');
		}
	}//end checkedCauseRun()

	/**
	 * The declared source format, or the one the source name implies.
	 *
	 * @param array<string, mixed> $params The preview parameters.
	 * @param string $sourceName The source's name.
	 *
	 * @return mixed The format.
	 *
	 * @throws InvalidArgumentException When no format is declared or implied.
	 */
	private function sourceFormat(array $params, string $sourceName): mixed {
		$format = ($params['format'] ?? $this->store->reader->formatFromName(fileName: $sourceName));

		if ($format === null) {
			throw new InvalidArgumentException(
				'The source format could not be determined from "'.$sourceName.'". Pass format as one of: '
				.implode(', ', SourceRowReader::FORMATS).'.'
			);
		}

		return $format;
	}//end sourceFormat()

	/**
	 * The saved column mapping a preview names, checked against the schema.
	 *
	 * @param mixed $packSlug The declared mapping slug; an empty string is none.
	 * @param Schema $schema The target schema.
	 *
	 * @return mixed The slug, or null when none is named.
	 *
	 * @throws InvalidArgumentException When the mapping is unknown or does not fit the schema.
	 */
	private function checkedPackSlug(mixed $packSlug, Schema $schema): mixed {
		if ($packSlug === '' || $packSlug === null) {
			return null;
		}

		// Resolving it here rather than at run time means an unknown
		// mapping is refused before a preview record exists to poll.
		$this->resolvePack(packSlug: (string)$packSlug, schema: $schema);

		return $packSlug;
	}//end checkedPackSlug()

	/**
	 * Decide every row of a pending preview, and write nothing.
	 *
	 * @param ImportPreview $preview The pending preview.
	 *
	 * @return ImportPreview The preview, in state previewed.
	 *
	 * @throws InvalidArgumentException When the source can no longer be read.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
	 */
	#[\Override]
	public function runPreview(ImportPreview $preview): ImportPreview {
		$preview->setState(ImportPreview::STATE_PREVIEWING);
		$this->store->previewMapper->persist(preview: $preview);

		try {
			return $this->decideAll(preview: $preview);
		} catch (Throwable $exception) {
			$this->markFailed(preview: $preview, exception: $exception);

			throw $exception;
		} finally {
			// The decisions are kept, the file is not: a staged copy of a
			// municipal migration file sitting in the temp directory after the
			// preview is done is data nobody asked to keep.
			$this->releaseSource(preview: $preview);
		}//end try
	}//end runPreview()

	/**
	 * Read the source, decide every row, and store the preview as previewed with its report.
	 *
	 * @param ImportPreview $preview The preview, in state previewing.
	 *
	 * @return ImportPreview The preview, in state previewed.
	 *
	 * @throws InvalidArgumentException When the source can no longer be read.
	 */
	private function decideAll(ImportPreview $preview): ImportPreview {
		$run = $this->previewRun(preview: $preview);
		$rows = $this->store->reader->read(
			filePath: (string)$preview->getSourcePath(),
			format: (string)$preview->getSourceFormat()
		);

		$this->restartCounts(preview: $preview, total: count($rows));
		$this->decideRows(run: $run, rows: $rows);

		$preview->setState(ImportPreview::STATE_PREVIEWED);
		$preview->setReport($this->buildReport(preview: $preview));

		return $this->store->previewMapper->persist(preview: $preview);
	}//end decideAll()

	/**
	 * The run a preview decides its rows in: its register, schema and column mapping.
	 *
	 * @param ImportPreview $preview The preview.
	 *
	 * @return ImportRun The run.
	 */
	private function previewRun(ImportPreview $preview): ImportRun {
		$register = $this->resolveRegister(value: $preview->getRegisterId());
		$schema = $this->resolveSchema(value: $preview->getSchemaId());
		$pack = null;

		if ($preview->getPackSlug() !== null) {
			$pack = $this->resolvePack(packSlug: $preview->getPackSlug(), schema: $schema);
		}

		return new ImportRun(
			preview: $preview,
			destination: new ImportDestination(register: $register, schema: $schema),
			pack: $pack
		);
	}//end previewRun()

	/**
	 * Drop a preview's earlier decisions and zero its counters for a new pass.
	 *
	 * Re-deciding a preview replaces its decisions rather than adding a
	 * second set beside them.
	 *
	 * @param ImportPreview $preview The preview.
	 * @param int           $total   The number of rows in the source.
	 *
	 * @return void
	 */
	private function restartCounts(ImportPreview $preview, int $total): void {
		$this->store->rowMapper->deleteByPreview(previewId: (int)$preview->getId());

		$preview->setTotal($total);
		$preview->setProcessed(0);
		$preview->setToCreate(0);
		$preview->setToUpdate(0);
		$preview->setToSkip(0);
		$preview->setToRefuse(0);
		$this->store->previewMapper->persist(preview: $preview);
	}//end restartCounts()

	/**
	 * Decide and persist every source row, flushing progress as it goes.
	 *
	 * @param ImportRun                         $run  The run.
	 * @param array<int, array<string, mixed>> $rows The source rows.
	 *
	 * @return void
	 */
	private function decideRows(ImportRun $run, array $rows): void {
		foreach ($rows as $index => $row) {
			$this->persistDecision(run: $run, row: $row);
			$run->preview->setProcessed($index + 1);

			if ((($index + 1) % self::PROGRESS_EVERY) === 0) {
				$this->flushProgress(preview: $run->preview);
			}
		}
	}//end decideRows()

	/**
	 * Mark a preview failed with the error that stopped it.
	 *
	 * @param ImportPreview $preview   The preview.
	 * @param Throwable     $exception What went wrong.
	 *
	 * @return void
	 */
	private function markFailed(ImportPreview $preview, Throwable $exception): void {
		$preview->setState(ImportPreview::STATE_FAILED);
		$preview->setReport(['error' => $exception->getMessage()]);
		$this->store->previewMapper->persist(preview: $preview);
	}//end markFailed()

	/**
	 * Remove a staged copy of the source, and forget where it was.
	 *
	 * @param ImportPreview $preview The preview.
	 *
	 * @return void
	 */
	private function releaseSource(ImportPreview $preview): void {
		$path = $preview->getSourcePath();

		if ($this->store->reader->isStaged(filePath: $path) === false) {
			return;
		}

		// NOSEMGREP: php.lang.security.unlink-use.unlink-use -- The path is a copy this app staged in the temp dir; only a staged path is removed.
		if (is_file((string)$path) === true && unlink((string)$path) === false) {
			$this->store->logger->warning(
				message: '[ImportPreviewService] The staged source could not be removed',
				context: ['previewId' => $preview->getId()]
			);
		}

		$preview->setSourcePath(null);
		$this->store->previewMapper->persist(preview: $preview);
	}//end releaseSource()

	/**
	 * Create and run a preview in one call.
	 *
	 * @param array<string, mixed> $params Preview parameters.
	 * @param IUser|null $currentUser The actor.
	 *
	 * @return ImportPreview The preview, in state previewed.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
	 */
	#[\Override]
	public function preview(array $params, ?IUser $currentUser = null): ImportPreview {
		return $this->runPreview(preview: $this->createPreview(params: $params, currentUser: $currentUser));
	}//end preview()

	/**
	 * Apply the decisions a preview made.
	 *
	 * The source hash is required, not optional: a commit that cannot say
	 * which file it is committing cannot claim the decisions still describe
	 * it. A hash that differs from the preview's is refused with nothing
	 * written (D-1).
	 *
	 * @param ImportPreview $preview The previewed preview.
	 * @param ImportCommit  $commit  The sha256 of the file being committed, and the actor.
	 *
	 * @return ImportPreview The preview, in state committed.
	 *
	 * @throws ImportPreviewRefusedException When the state or the hash refuses the commit.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
	 */
	#[\Override]
	public function commit(ImportPreview $preview, ImportCommit $commit): ImportPreview {
		$this->assertCommittable(preview: $preview, sourceHash: $commit->sourceHash);
		$run = $this->commitRun(preview: $preview, currentUser: $commit->currentUser);

		// The writes of a run are caused by that run: every audit entry the
		// commit produces names the import and this run's uuid (REQ-RCN-006).
		return WriteCause::runAs(
			frame: new CauseFrame(cause: WriteCause::IMPORT, run: $preview->getUuid()),
			operation: fn (): ImportPreview => $this->applyDecisions(run: $run)
		);
	}//end commit()

	/**
	 * The run a commit writes: the preview, its resolved destination and the actor.
	 *
	 * @param ImportPreview $preview The previewed preview.
	 * @param IUser|null $currentUser The actor.
	 *
	 * @return ImportRun The run.
	 *
	 * @throws InvalidArgumentException When the register or schema no longer resolves.
	 */
	private function commitRun(ImportPreview $preview, ?IUser $currentUser): ImportRun {
		$register = $this->resolveRegister(value: $preview->getRegisterId());
		$schema = $this->resolveSchema(value: $preview->getSchemaId());
		return new ImportRun(
			preview: $preview,
			destination: new ImportDestination(register: $register, schema: $schema),
			currentUser: $currentUser
		);
	}//end commitRun()

	/**
	 * Write every decided row of a committable preview and record the outcome on it.
	 *
	 * @param ImportRun $run The preview being committed, its destination and actor.
	 *
	 * @return ImportPreview The preview, in state committed.
	 *
	 * @throws Throwable When the write fails; the preview is left failed.
	 */
	private function applyDecisions(ImportRun $run): ImportPreview {
		$preview = $run->preview;
		$preview->setState(ImportPreview::STATE_COMMITTING);
		$this->store->previewMapper->persist(preview: $preview);

		try {
			$this->writePendingBatches(run: $run);

			$preview->setState(ImportPreview::STATE_COMMITTED);
			$preview->setReport($this->buildReport(preview: $preview));

			return $this->store->previewMapper->persist(preview: $preview);
		} catch (Throwable $exception) {
			$this->markFailed(preview: $preview, exception: $exception);

			throw $exception;
		}
	}//end applyDecisions()

	/**
	 * Write every pending row, one batch at a time, flushing the counts after each.
	 *
	 * @param ImportRun $run The preview being committed, its destination and actor.
	 *
	 * @return void
	 */
	private function writePendingBatches(ImportRun $run): void {
		$preview = $run->preview;
		while (true) {
			$batch = $this->store->rowMapper->findPendingWrites(
				previewId: (int)$preview->getId(),
				limit: self::COMMIT_BATCH
			);

			if ($batch === []) {
				return;
			}

			$this->writeBatch(run: $run, batch: $batch);

			$this->flushProgress(preview: $preview);
		}
	}//end writePendingBatches()

	/**
	 * Store the preview's progress and hand it to the bulk job tracking the phase.
	 *
	 * @param ImportPreview $preview The preview, mid-phase.
	 *
	 * @return void
	 *
	 * @throws ImportCancelledException When the tracked bulk job was cancelled.
	 */
	private function flushProgress(ImportPreview $preview): void {
		$this->store->previewMapper->persist(preview: $preview);
		$this->store->tracker?->progress(preview: $preview);
	}//end flushProgress()

	/**
	 * Refuse a commit that cannot honestly run.
	 *
	 * @param ImportPreview $preview The preview.
	 * @param string|null $sourceHash The hash the caller offered.
	 *
	 * @return void
	 *
	 * @throws ImportPreviewRefusedException When the commit is refused.
	 */
	private function assertCommittable(ImportPreview $preview, ?string $sourceHash): void {
		if ($preview->isCommittable() === false) {
			throw new ImportPreviewRefusedException(
				sprintf('This import is in state "%s". Only a completed preview can be committed.', (string)$preview->getState())
			);
		}

		ImportSourceCheck::assertSameSource(preview: $preview, sourceHash: $sourceHash);
	}//end assertCommittable()

	/**
	 * Write one batch of decided rows.
	 *
	 * @param ImportRun $run The preview being committed, its destination and actor.
	 * @param array<int, ImportPreviewRow> $batch The rows to write.
	 *
	 * @return void
	 */
	private function writeBatch(ImportRun $run, array $batch): void {
		if ($this->writeBulk(run: $run, batch: $batch) === true) {
			return;
		}

		foreach ($batch as $row) {
			$this->writeRow(run: $run, row: $row);
		}
	}//end writeBatch()

	/**
	 * Write a batch in one bulk save, and stamp each row's outcome.
	 *
	 * @param ImportRun $run The preview being committed, its destination and actor.
	 * @param array<int, ImportPreviewRow> $batch The rows to write.
	 *
	 * @return bool True when every row got its outcome; false when the batch
	 *              must be walked row by row instead.
	 */
	private function writeBulk(ImportRun $run, array $batch): bool {
		try {
			return $this->saveBatch(run: $run, batch: $batch);
		} catch (Throwable $exception) {
			// A batch that threw says nothing about which row was at fault, and
			// a per-row outcome is the whole point of a previewed import. Walk
			// the batch one row at a time so every row gets its own verdict.
			$this->store->logger->warning(
				message: '[ImportPreviewService] Batch write failed, isolating rows: '.$exception->getMessage(),
				context: ['previewId' => $run->preview->getId()]
			);
		}

		return false;
	}//end writeBulk()

	/**
	 * Save a batch in one call and stamp its rows when the result names the refused ones.
	 *
	 * @param ImportRun                    $run   The run.
	 * @param array<int, ImportPreviewRow> $batch The rows to write.
	 *
	 * @return bool True when every row got its outcome, false when the batch must be walked row by row.
	 */
	private function saveBatch(ImportRun $run, array $batch): bool {
		$result = $this->bulkSave(run: $run, batch: $batch);

		$refused = $this->refusalsIn(batch: $batch, invalid: ($result['invalid'] ?? []));
		if ($refused === null) {
			return false;
		}

		$this->stampRefusedRows(preview: $run->preview, rows: $this->withRefusalReasons(batch: $batch, refused: $refused));
		$this->stampApplied(preview: $run->preview, rows: array_diff_key($batch, $refused));

		return true;
	}//end saveBatch()

	/**
	 * Save a batch's payloads in one call, without validation or events.
	 *
	 * @param ImportRun                    $run   The run, for its destination.
	 * @param array<int, ImportPreviewRow> $batch The rows to write.
	 *
	 * @return array The bulk save result.
	 */
	private function bulkSave(ImportRun $run, array $batch): array {
		$destination = $run->destination;
		return $this->targets->objectService->saveObjects(
			objects: ImportRowPayload::payloadsOf(batch: $batch),
			options: new BulkSaveOptions(
				defaults: new BulkBatchDefaults(register: $destination->register, schema: $destination->schema),
				validation: false,
				events: false
			)
		);
	}//end bulkSave()

	/**
	 * The refused rows of a bulk save, each carrying the reason it was refused.
	 *
	 * @param array<int, ImportPreviewRow> $batch The rows sent.
	 * @param array<int, string> $refused The reason per refused row, keyed like the batch.
	 *
	 * @return array<int, ImportPreviewRow> The refused rows, in refusal order.
	 */
	private function withRefusalReasons(array $batch, array $refused): array {
		$rows = [];
		foreach ($refused as $key => $reason) {
			$batch[$key]->setReason('The write failed: '.$reason);
			$rows[] = $batch[$key];
		}

		return $rows;
	}//end withRefusalReasons()

	/**
	 * Stamp the refused rows of a bulk save as failed.
	 *
	 * @param ImportPreview $preview The preview being committed.
	 * @param array<int, ImportPreviewRow> $rows The refused rows, reasons set.
	 *
	 * @return void
	 */
	private function stampRefusedRows(ImportPreview $preview, array $rows): void {
		foreach ($rows as $row) {
			$this->stampFailed(preview: $preview, row: $row);
		}
	}//end stampRefusedRows()

	/**
	 * Write one decided row, and record its own outcome.
	 *
	 * @param ImportRun $run The preview being committed, its destination and actor.
	 * @param ImportPreviewRow $row The row.
	 *
	 * @return void
	 */
	private function writeRow(ImportRun $run, ImportPreviewRow $row): void {
		try {
			$this->targets->objectService->saveObject(object: ($row->getPayload() ?? []), options: $this->rowSaveOptions(run: $run));
			$this->stampApplied(preview: $run->preview, rows: [$row]);
		} catch (Throwable $exception) {
			$row->setReason('The write failed: '.$exception->getMessage());
			$this->stampFailed(preview: $run->preview, row: $row);
		}
	}//end writeRow()

	/**
	 * The save options for one row of a run: its destination, no validation, its actor.
	 *
	 * @param ImportRun $run The run.
	 *
	 * @return ObjectSaveOptions The options.
	 */
	private function rowSaveOptions(ImportRun $run): ObjectSaveOptions {
		return new ObjectSaveOptions(
			target: new ObjectFindTarget(register: $run->destination->register, schema: $run->destination->schema),
			policy: new SavePolicy(validation: false),
			actor: new SaveActor(currentUser: $run->currentUser)
		);
	}//end rowSaveOptions()

	/**
	 * The reason per batch row that the bulk save refused.
	 *
	 * @param array<int, ImportPreviewRow> $batch   The rows sent.
	 * @param array<int, mixed>            $invalid The refused items of the save result.
	 *
	 * @return array<int, string>|null The reasons, keyed like the batch, or null when a
	 *                                 refusal matches no row, so no row can be stamped as written.
	 */
	private function refusalsIn(array $batch, array $invalid): ?array {
		$refused = [];
		foreach ($invalid as $item) {
			$key = ImportRowPayload::batchKeyOf(batch: $batch, object: ($item['object'] ?? $item));
			if ($key === null) {
				$this->store->logger->warning(message: '[ImportPreviewService] A refused row matches no row of its batch');
				return null;
			}

			$refused[$key] = (string)($item['error'] ?? 'Validation failed');
		}

		return $refused;
	}//end refusalsIn()

	/**
	 * Stamp a row that was not written, with the reason it already carries.
	 *
	 * @param ImportPreview    $preview The preview being committed.
	 * @param ImportPreviewRow $row     The row.
	 *
	 * @return void
	 */
	private function stampFailed(ImportPreview $preview, ImportPreviewRow $row): void {
		$row->setAppliedAt(new DateTime());
		$row->setOutcome(ImportPreviewRow::OUTCOME_FAILED);
		$this->store->rowMapper->persist(row: $row);
		$preview->setFailed(($preview->getFailed() + 1));
	}//end stampFailed()

	/**
	 * Stamp rows as written, which is what a retry reads.
	 *
	 * @param ImportPreview $preview The preview being committed.
	 * @param array<int, ImportPreviewRow> $rows The rows that were written.
	 *
	 * @return void
	 */
	private function stampApplied(ImportPreview $preview, array $rows): void {
		$now = new DateTime();

		foreach ($rows as $row) {
			$row->setAppliedAt($now);
			$row->setOutcome(ImportPreviewRow::OUTCOME_WRITTEN);
			if ($row->getTargetUuid() === null) {
				// A create row's uuid was fixed at preview time on its payload;
				// naming it on the row makes the created object reachable from it.
				$row->setTargetUuid(ImportRowPayload::idOf(object: ($row->getPayload() ?? [])));
			}

			$this->matching->provenance?->remember(preview: $preview, row: $row);
			$this->store->rowMapper->persist(row: $row);
		}

		$preview->setApplied(($preview->getApplied() + count($rows)));
	}//end stampApplied()

	/**
	 * Decide one row: map it, transform it, validate it, match it, and apply
	 * the policy. Nothing here writes.
	 *
	 * @param array{row: int, data: array<string, mixed>} $row The source row.
	 * @param ImportRun $run The preview, its destination and saved mapping, if any.
	 *
	 * @return array{decision: string, reason: string|null, targetUuid: string|null,
	 *               candidates: array<int, string>, payload: array<string, mixed>} The decision.
	 *
	 */
	private function decideRow(array $row, ImportRun $run): array {
		[$data, $provenance] = Provenance::split(data: $row['data']);
		$pack = $run->pack;

		if ($pack !== null) {
			$mapped = $this->matching->mappingEngine->mapRow(pack: $pack, sourceRow: $data, rowNumber: $row['row']);

			if (($mapped['errors'] ?? []) !== []) {
				return ImportRowPayload::refusal(reason: ImportRowPayload::mappingRefusal(errors: $mapped['errors']));
			}

			$data = $mapped['data'];
		}

		return $this->decideMappedRow(data: $data, run: $run, provenance: $provenance);
	}//end decideRow()

	/**
	 * Decide a row after its column mapping: transform it and validate it.
	 *
	 * @param array<string, mixed> $data The (mapped) source row data.
	 * @param ImportRun $run The preview and its destination.
	 * @param Provenance|null $provenance The migration record's provenance, if the row is one.
	 *
	 * @return array{decision: string, reason: string|null, targetUuid: string|null,
	 *               candidates: array<int, string>, payload: array<string, mixed>} The decision.
	 */
	private function decideMappedRow(array $data, ImportRun $run, ?Provenance $provenance=null): array {
		$destination = $run->destination;
		try {
			$object = $this->matching->importService->transformCsvRow(
				rowData: $data,
				target: new RowImportTarget(table: new RegisterSchema(register: $destination->register, schema: $destination->schema))
			);
		} catch (Throwable $exception) {
			return ImportRowPayload::refusal(reason: 'The row could not be mapped onto the schema: '.$exception->getMessage());
		}

		return ($this->validationRefusal(object: $object, schema: $destination->schema)
			?? $this->decideValidObject(object: $object, run: $run, provenance: $provenance));
	}//end decideMappedRow()

	/**
	 * The refusal for a mapped object that does not validate, or null when it does.
	 *
	 * @param array<string, mixed> $object The mapped object.
	 * @param Schema               $schema The destination schema.
	 *
	 * @return array<string, mixed>|null The refusal decision.
	 */
	private function validationRefusal(array $object, Schema $schema): ?array {
		$validation = $this->targets->validateObject->validate(object: $object, schema: $schema);
		if ($validation->isValid() === true) {
			return null;
		}

		return ImportRowPayload::refusal(
			reason: 'The row does not validate against the schema: '
				.$this->targets->validateObject->generateErrorMessage(result: $validation),
			payload: $object
		);
	}//end validationRefusal()

	/**
	 * Decide a valid object: match it, and apply the policy.
	 *
	 * @param array<string, mixed> $object The transformed, valid object.
	 * @param ImportRun $run The preview and its destination.
	 * @param Provenance|null $provenance The migration record's provenance, if the row is one.
	 *
	 * @return array{decision: string, reason: string|null, targetUuid: string|null,
	 *               candidates: array<int, string>, payload: array<string, mixed>} The decision.
	 */
	private function decideValidObject(array $object, ImportRun $run, ?Provenance $provenance=null): array {
		try {
			$candidates = $this->candidatesOf(object: $object, run: $run, provenance: $provenance);
		} catch (MatchLookupFailedException $exception) {
			return ImportRowPayload::refusal(reason: $exception->getMessage(), payload: $object);
		}

		$decision = ConflictPolicy::decide(policy: (string)$run->preview->getPolicy(), candidates: $candidates);

		return [
			'decision' => $decision['decision'],
			'reason' => $decision['reason'],
			'targetUuid' => $decision['targetUuid'],
			'candidates' => $candidates,
			'payload' => ImportRowPayload::withTargetId(object: $object, decision: $decision),
		];
	}//end decideValidObject()

	/**
	 * The objects a row matches: on its provenance under the reserved key, else on the declared key.
	 *
	 * A migration record of a kind without a stable key (`matchable: false`)
	 * matches nothing, so it is only ever created (#4167).
	 *
	 * @param array<string, mixed> $object     The transformed, valid object.
	 * @param ImportRun            $run        The preview and its destination.
	 * @param Provenance|null      $provenance The migration record's provenance, if the row is one.
	 *
	 * @return array<int, string> The matching uuids.
	 *
	 * @throws MatchLookupFailedException When the lookup cannot run, or a provenance match has no provenance.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-migration-record-is-matched-on-its-provenance
	 */
	private function candidatesOf(array $object, ImportRun $run, ?Provenance $provenance): array {
		if ($provenance !== null && $provenance->matchable === false) {
			return [];
		}

		if (($run->preview->getMatchKey() ?? []) === [Provenance::MATCH_KEY]) {
			return $this->provenanceCandidates(run: $run, provenance: $provenance);
		}

		return $this->keyCandidates(object: $object, run: $run);
	}//end candidatesOf()

	/**
	 * The objects a row matches on the preview's declared match key, in the destination table.
	 *
	 * @param array<string, mixed> $object The transformed, valid object.
	 * @param ImportRun            $run    The preview and its destination.
	 *
	 * @return array<int, string> The matching uuids.
	 *
	 * @throws MatchLookupFailedException When the lookup cannot run.
	 */
	private function keyCandidates(array $object, ImportRun $run): array {
		return $this->matching->matchResolver->matchesOf(
			query: new MatchQuery(
				object: $object,
				matchKey: ($run->preview->getMatchKey() ?? []),
				table: new RegisterSchema(register: $run->destination->register, schema: $run->destination->schema)
			)
		);
	}//end keyCandidates()

	/**
	 * The candidates the provenance ledger names for a row matched on @provenance.
	 *
	 * @param ImportRun       $run        The run.
	 * @param Provenance|null $provenance The row's migration record.
	 *
	 * @return array<int, string> The candidate uuids.
	 *
	 * @throws MatchLookupFailedException When the ledger is missing or the record cannot be matched.
	 */
	private function provenanceCandidates(ImportRun $run, ?Provenance $provenance): array {
		if ($this->matching->provenance === null) {
			throw new MatchLookupFailedException('The provenance ledger is not available.');
		}

		$candidates = $this->matching->provenance->candidatesFor(preview: $run->preview, provenance: $provenance);
		if ($candidates === null) {
			throw new MatchLookupFailedException('The match key @provenance needs a migration record with a provider and a source identifier.');
		}

		return $candidates;
	}//end provenanceCandidates()

	/**
	 * Decide one row, persist the decision and move the preview's counts.
	 *
	 * @param ImportRun $run The preview, its destination and saved mapping, if any.
	 * @param array{row: int, data: array<string, mixed>} $row The source row.
	 *
	 * @return void
	 */
	private function persistDecision(ImportRun $run, array $row): void {
		$decision = $this->decideRow(row: $row, run: $run);
		$preview = $run->preview;

		$entity = new ImportPreviewRow();
		$entity->setPreviewId((int)$preview->getId());
		$entity->setSourceRow((int)$row['row']);
		$entity->setDecision((string)$decision['decision']);
		$entity->setReason($decision['reason']);
		$entity->setTargetUuid($decision['targetUuid']);
		$entity->setCandidates($decision['candidates']);
		$entity->setPayload($decision['payload']);
		$entity->setSource($row['data']);

		$this->store->rowMapper->persist(row: $entity);
		$this->countDecision(preview: $preview, decision: (string)$decision['decision']);
	}//end persistDecision()

	/**
	 * Add one row's decision to the preview's counters.
	 *
	 * @param ImportPreview $preview  The preview.
	 * @param string        $decision The row's decision.
	 *
	 * @return void
	 */
	private function countDecision(ImportPreview $preview, string $decision): void {
		match ($decision) {
			ImportPreviewRow::DECISION_CREATE => $preview->setToCreate(($preview->getToCreate() + 1)),
			ImportPreviewRow::DECISION_UPDATE => $preview->setToUpdate(($preview->getToUpdate() + 1)),
			ImportPreviewRow::DECISION_SKIP => $preview->setToSkip(($preview->getToSkip() + 1)),
			default => $preview->setToRefuse(($preview->getToRefuse() + 1)),
		};
	}//end countDecision()

	/**
	 * The summary an operator reads, with every refusal's reason.
	 *
	 * @param ImportPreview $preview The preview.
	 *
	 * @return array<string, mixed> The report.
	 */
	private function buildReport(ImportPreview $preview): array {
		return [
			'policy' => $preview->getPolicy(),
			'matchKey' => ($preview->getMatchKey() ?? []),
			'counts' => [
				'created' => $preview->getToCreate(),
				'updated' => $preview->getToUpdate(),
				'skipped' => $preview->getToSkip(),
				'refused' => $preview->getToRefuse(),
			],
			'applied' => $preview->getApplied(),
			'failed' => $preview->getFailed(),
			'refusals' => $this->refusalsOf(preview: $preview),
		];
	}//end buildReport()

	/**
	 * The refused rows of a preview, each with its reason and candidates.
	 *
	 * @param ImportPreview $preview The preview.
	 *
	 * @return array<int, array<string, mixed>> The refusals, in row order.
	 */
	private function refusalsOf(ImportPreview $preview): array {
		$refusals = [];
		foreach ($this->store->rowMapper->findByPreview(
			previewId: (int)$preview->getId(),
			query: ListQuery::unbounded(filters: ['decision' => ImportPreviewRow::DECISION_REFUSE])
		) as $row) {
			$refusals[] = [
				'row' => $row->getSourceRow(),
				'reason' => $row->getReason(),
				'candidates' => ($row->getCandidates() ?? []),
			];
		}

		return $refusals;
	}//end refusalsOf()

	/**
	 * Resolve a register by id, uuid or slug.
	 *
	 * @param mixed $value The register reference.
	 *
	 * @return Register The register.
	 *
	 * @throws InvalidArgumentException When it resolves to nothing.
	 */
	private function resolveRegister(mixed $value): Register {
		if ($value instanceof Register) {
			return $value;
		}

		if ($value === null || $value === '') {
			throw new InvalidArgumentException('A register is required to preview an import.');
		}

		try {
			return $this->targets->registers->find($value);
		} catch (DoesNotExistException $exception) {
			throw new InvalidArgumentException('Register "'.(string)$value.'" was not found.', 0, $exception);
		}
	}//end resolveRegister()

	/**
	 * Resolve a schema by id, uuid or slug.
	 *
	 * @param mixed $value The schema reference.
	 *
	 * @return Schema The schema.
	 *
	 * @throws InvalidArgumentException When it resolves to nothing.
	 */
	private function resolveSchema(mixed $value): Schema {
		if ($value instanceof Schema) {
			return $value;
		}

		if ($value === null || $value === '') {
			throw new InvalidArgumentException('A schema is required to preview an import.');
		}

		try {
			return $this->targets->schemas->find($value);
		} catch (DoesNotExistException $exception) {
			throw new InvalidArgumentException('Schema "'.(string)$value.'" was not found.', 0, $exception);
		}
	}//end resolveSchema()

	/**
	 * Resolve a saved column mapping, and refuse one that names a property
	 * the schema does not have.
	 *
	 * @param string $packSlug The mapping's slug.
	 * @param Schema $schema The schema it is applied against.
	 *
	 * @return array<string, mixed> The mapping definition.
	 *
	 * @throws InvalidArgumentException When the mapping is unknown or does not fit the schema.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
	 */
	private function resolvePack(string $packSlug, Schema $schema): array {
		$definition = $this->packDefinition(packSlug: $packSlug);
		$unknown = SchemaMappingCheck::unknownTargets(definition: $definition, schema: $schema);

		if ($unknown !== []) {
			$noun = 'properties';
			if (count($unknown) === 1) {
				$noun = 'a property';
			}

			throw new InvalidArgumentException(
				'Column mapping "'.$packSlug.'" maps onto '.$noun
				.' the schema does not have: '.implode(', ', $unknown).'.'
			);
		}

		return $definition;
	}//end resolvePack()

	/**
	 * The definition of a stored column mapping.
	 *
	 * @param string $packSlug The mapping's slug.
	 *
	 * @return array<string, mixed> The definition.
	 *
	 * @throws InvalidArgumentException When no mapping has this slug.
	 */
	private function packDefinition(string $packSlug): array {
		try {
			return $this->matching->packService->findByPackSlug(packSlug: $packSlug)->getDefinitionArray();
		} catch (DoesNotExistException $exception) {
			throw new InvalidArgumentException('Column mapping "'.$packSlug.'" was not found.', 0, $exception);
		}
	}//end packDefinition()
}//end class
