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

use InvalidArgumentException;
use OCA\OpenRegister\Db\ImportPreview;
use OCA\OpenRegister\Db\ImportPreviewRow;
use OCA\OpenRegister\Kernel\Contracts\Core\Import\MatchKey;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\CauseFrame;
use OCA\OpenRegister\Service\WriteCause;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IUser;
use Throwable;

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
 * @SuppressWarnings(PHPMD.StaticAccess) ConflictPolicy, the Kernel MatchKey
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
	 * Resolves the register, the schema and the saved column mapping a preview names.
	 *
	 * @var ImportPreviewLookup
	 */
	private readonly ImportPreviewLookup $lookup;

	/**
	 * Decides one row without writing.
	 *
	 * @var ImportRowDecider
	 */
	private readonly ImportRowDecider $decider;

	/**
	 * Writes the decided rows.
	 *
	 * @var ImportBatchWriter
	 */
	private readonly ImportBatchWriter $writer;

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
		$this->lookup = new ImportPreviewLookup(targets: $targets, matching: $matching);
		$this->decider = new ImportRowDecider(matching: $matching, targets: $targets);
		$sinks = new ImportWriteSinks(objects: $targets->objectService, provenance: $matching->provenance);
		$this->writer = new ImportBatchWriter(store: $store, sinks: $sinks);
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
		$register = $this->lookup->register(value: ($params['register'] ?? null));
		$schema = $this->lookup->schema(value: ($params['schema'] ?? null));
		$policy = ConflictPolicy::resolve(policy: ($params['policy'] ?? null));
		$matchKey = MatchKey::normalise(matchKey: ($params['matchKey'] ?? null));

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
		$this->lookup->pack(packSlug: (string)$packSlug, schema: $schema);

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
		$register = $this->lookup->register(value: $preview->getRegisterId());
		$schema = $this->lookup->schema(value: $preview->getSchemaId());
		$pack = null;

		if ($preview->getPackSlug() !== null) {
			$pack = $this->lookup->pack(packSlug: $preview->getPackSlug(), schema: $schema);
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
		return (new WriteCause())->runAs(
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
		$register = $this->lookup->register(value: $preview->getRegisterId());
		$schema = $this->lookup->schema(value: $preview->getSchemaId());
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

			$this->writer->writeBatch(run: $run, batch: $batch);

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
	 * Decide one row, persist the decision and move the preview's counts.
	 *
	 * @param ImportRun $run The preview, its destination and saved mapping, if any.
	 * @param array{row: int, data: array<string, mixed>} $row The source row.
	 *
	 * @return void
	 */
	private function persistDecision(ImportRun $run, array $row): void {
		$decision = $this->decider->decide(row: $row, run: $run);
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
}//end class
