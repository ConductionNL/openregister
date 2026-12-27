<?php

/**
 * OpenRegister MergeService
 *
 * Entity-type-agnostic, reversible merge engine (ADR-045 follow-on #B).
 * Generalises pipelinq's `OCA\Pipelinq\Service\Mdm\MergeService`, dropping its
 * hardcoded `MasterEntityService`/`SyncQueueService` in favour of the OR-owned
 * `SurvivorshipResolver` (golden-record recompute) and an `ObjectsMergedEvent`
 * (propagation). Config is read from the schema's `x-openregister-merge`
 * annotation. Every object read/write goes through `ObjectService` (RBAC +
 * tenant scoped, audited).
 *
 * `previewMerge` is side-effect-free. `merge` is one server-authoritative
 * unit of work: snapshot -> relink -> recompute -> status flip -> persist
 * mergeOperation -> dispatch event. `reverseMerge` restores the snapshot
 * within `reversalWindowDays`, best-effort per source-record link (an
 * unresolvable record is skipped, not aborted — mirrors pipelinq).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Merge
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Merge;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\MergeInstruction;
use DateInterval;
use DateTimeImmutable;
use Exception;
use RuntimeException;
use Throwable;
use OCA\OpenRegister\Kernel\Contracts\ObjectMergerInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Event\ObjectsMergedEvent;
use OCA\OpenRegister\Exception\MergeDecisionException;
use OCA\OpenRegister\Exception\MergeNotFullyReadableException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\ReadOnlyStamp;
use OCA\OpenRegister\Service\Survivorship\MasterRecord;
use OCA\OpenRegister\Service\Survivorship\GoldenRecordRequest;
use OCA\OpenRegister\Service\Survivorship\SurvivorshipResolver;
use OCA\OpenRegister\Service\Survivorship\SurvivorshipTrustLookup;
use OCA\OpenRegister\Service\WriteCause;
use OCP\EventDispatcher\IEventDispatcher;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;

/**
 * Server-authoritative, reversible merge engine driven by
 * `x-openregister-merge` and reusing `SurvivorshipResolver`.
 *
 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)     1,336 lines against a
 *   threshold of 1,000. The growth is the per-property choice, the readability
 *   refusal and the helpers they need, and it lands here for the same reason
 *   the complexity below does: a merge that a human decided and a merge the
 *   resolver computed have to be ONE path, or the screen and the write can
 *   disagree about what survived. A second class would be a second path.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) The class owns the full
 *   reversible-merge lifecycle (preview / execute / reverse / snapshot /
 *   recompute) as one server-authoritative unit of work per the spec; splitting
 *   it across services would scatter a single transactional contract and make
 *   the atomicity guarantee harder to audit, mirroring pipelinq's precedent.
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Reuses the existing
 *   survivorship collaborators (ObjectService, SchemaMapper,
 *   SurvivorshipResolver, TrustTierResolver) plus the event dispatcher and
 *   logger, per ADR-011 reuse — introducing a facade purely to hide the
 *   dependency count would add indirection without reducing coupling.
 */
class MergeService implements ObjectMergerInterface {

	/**
	 * Slug of the OR-owned merge-operation register schema.
	 *
	 * @var string
	 */
	public const MERGE_SCHEMA = 'mergeOperation';

	/**
	 * Slug of the OR-owned merge-operation register.
	 *
	 * @var string
	 */
	private const MERGE_REGISTER = MergeOperationRecord::MERGE_REGISTER;

	/**
	 * Fallback reversal window (days) when the annotation omits `reversalWindowDays`.
	 *
	 * @var int
	 */
	public const DEFAULT_REVERSAL_WINDOW_DAYS = 30;

	/**
	 * Default field the merge status is read from when the annotation omits `statusField`.
	 *
	 * @var string
	 */
	private const DEFAULT_STATUS_FIELD = MergeSchemaConfig::DEFAULT_STATUS_FIELD;

	/**
	 * Default value marking the surviving object.
	 *
	 * @var string
	 */
	private const DEFAULT_SURVIVOR_STATUS = 'active';

	/**
	 * Default value marking a merged-away object.
	 *
	 * @var string
	 */
	private const DEFAULT_MERGED_STATUS = 'merged-into-other';

	/**
	 * Audit action recorded on both objects when a merge is refused because
	 * the caller cannot read everything it would touch.
	 *
	 * @var string
	 */
	public const MERGE_REFUSED_ACTION = MergeRefusalAudit::ACTION;

	/**
	 * Refuses a merge the caller cannot fully read.
	 *
	 * @var MergeReadabilityGuard
	 */
	private readonly MergeReadabilityGuard $readability;

	/**
	 * The assembled collaborators.
	 *
	 * @var MergeParts
	 */
	private readonly MergeParts $parts;

	/**
	 * Plans and applies the move of every other reference.
	 *
	 * @var MergeReferences
	 */
	private readonly MergeReferences $references;

	/**
	 * Wire collaborators.
	 *
	 * @param ObjectOperationsInterface $objectService Object read/write path (RBAC + tenant scoped).
	 * @param PropertyRbacHandler $propertyRbac Field-level security, to refuse a merge the caller cannot fully see.
	 * @param MergeSurvivorshipServices $survivorship Schema lookup and the survivorship, trust-tier and source-record resolvers.
	 * @param MergeReportingServices $reporting Event dispatcher, audit writer and logger.
	 * @param ReferenceRelinker|null    $relinker     Moves every other reference to the loser onto the survivor; null keeps only the configured relink.
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
	 * @spec openspec/changes/archive/2026-10-05-mdm-reverse-fk-source-resolution/tasks.md#3.1
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
		PropertyRbacHandler $propertyRbac,
		MergeSurvivorshipServices $survivorship,
		MergeReportingServices $reporting,
		?ReferenceRelinker $relinker=null,
	) {
		$store = new MergeObjectWrites(objectService: $objectService, reporting: $reporting);
		$this->parts      = new MergeParts(store: $store, survivorship: $survivorship);
		$this->references = new MergeReferences(relinker: $relinker);
		$this->readability = new MergeReadabilityGuard(
			unreadable: new MergeUnreadableProperties(store: $store, propertyRbac: $propertyRbac),
			audit: new MergeRefusalAudit(reporting: $reporting)
		);
	}//end __construct()

	/**
	 * Preview a merge with NO side effects: no object, mergeOperation, or
	 * event is written. Returns the projected survivor golden record +
	 * provenance (via `SurvivorshipResolver` over the union of both objects'
	 * linked source records) and the reversal deadline.
	 *
	 * @param string $from Uuid of the object that would be merged away.
	 * @param string $into Uuid of the object that would survive.
	 *
	 * @return array<string, mixed> Preview payload.
	 *
	 * @throws RuntimeException When the uuids are equal or either object is unreadable.
	 * @throws MergeNotFullyReadableException When either object carries a property the caller may not read.
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.2
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-preview-offers-the-choice-per-property-and-execution-applies-the-choice-req-dmd-001
	 */
	#[\Override]
	public function previewMerge(string $from, string $into): array {
		$pair       = $this->pairOf(from: $from, into: $into);
		$config     = $pair->config;
		$resolution = $this->parts->golden->recomputeSurvivor(pair: $pair);

		$now = new DateTimeImmutable();

		return [
			'from' => $from,
			'into' => $into,
			'postMergeGoldenRecord' => $resolution['goldenRecord'],
			'attributeProvenance' => $resolution['attributeProvenance'],
			'fieldChoices' => $this->parts->decisions->fieldChoices(pair: $pair, goldenRecord: $resolution['goldenRecord']),
			'reversalDeadline' => $this->reversalDeadline(mergedAt: $now->format(DATE_ATOM), config: $config),
			'references' => $this->references->referencePreview(from: $from, into: $into),
		];
	}//end previewMerge()

	/**
	 * The pair a preview reads: both objects readable to the caller, under the survivor's schema.
	 *
	 * @param string $from UUID of the object that would be merged away.
	 * @param string $into UUID of the object that would survive.
	 *
	 * @return MergePair The pair.
	 *
	 * @throws RuntimeException                When an object is merged into itself or cannot be read.
	 * @throws MergeNotFullyReadableException When either object carries an unreadable property.
	 */
	private function pairOf(string $from, string $into): MergePair {
		if ($from === $into) {
			throw new RuntimeException('Cannot merge an object into itself.');
		}

		$pair = $this->buildPair(
			fromObject: $this->loadReadable(uuid: $from),
			intoObject: $this->loadReadable(uuid: $into)
		);
		$this->readability->guardFullyReadable(pair: $pair);

		return $pair;
	}//end pairOf()

	/**
	 * Build the pair from two loaded objects, with the survivor's schema and merge config.
	 *
	 * @param ObjectEntity $fromObject The object that would be merged away.
	 * @param ObjectEntity $intoObject The object that would survive.
	 *
	 * @return MergePair The pair.
	 */
	private function buildPair(ObjectEntity $fromObject, ObjectEntity $intoObject): MergePair {
		$schema = $this->parts->schemaConfig->loadSchema(object: $intoObject);

		return new MergePair(
			fromObject: $fromObject,
			intoObject: $intoObject,
			schema: $schema,
			config: $this->parts->schemaConfig->getMergeConfig(schema: $schema)
		);
	}//end buildPair()


	/**
	 * Execute a merge (server-authoritative), in order: snapshot both objects,
	 * relink the losing object's source records onto the survivor, mark the
	 * loser merged, recompute and save the survivor, persist a
	 * `mergeOperation` row, and dispatch `ObjectsMergedEvent`.
	 *
	 * @param MergeInstruction          $instruction Which object merges into which, why and by whom.
	 * @param array<string, mixed>|null $decisions   Per-property choices (`property => 'from' | 'into'`);
	 *                                               null applies the resolver's proposal unchanged.
	 *
	 * @return array<string, mixed> The persisted `mergeOperation` row.
	 *
	 * @throws RuntimeException When self-merge, already-merged, or the survivor is not active.
	 * @throws MergeDecisionException When the decision map does not describe the preview it approves.
	 * @throws MergeNotFullyReadableException When either object carries a property the caller may not read.
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.3
	 */
	#[\Override]
	public function merge(MergeInstruction $instruction, ?array $decisions = null): array {
		$run            = $this->startMerge(instruction: $instruction);
		$run->overrides = $this->decidedOverrides(run: $run, decisions: $decisions);
		$this->references->guardReferenceCap(run: $run);

		$this->relink(run: $run);
		$this->references->relinkReferences(run: $run);
		$this->markMerged(run: $run);
		$this->saveSurvivor(run: $run);

		$savedOperation = $this->persistOperation(run: $run, decisions: $decisions);
		$this->announceMerge(run: $run, operation: $savedOperation);

		return $this->mergeResult(run: $run, savedOperation: $savedOperation);
	}//end merge()

	/**
	 * What a merge answers: the saved operation with its id and the references it moved and skipped.
	 *
	 * @param MergeRun     $run            The merge.
	 * @param ObjectEntity $savedOperation The saved operation.
	 *
	 * @return array<string, mixed> The operation data.
	 */
	private function mergeResult(MergeRun $run, ObjectEntity $savedOperation): array {
		$operationData       = $savedOperation->getObject();
		$operationData['id'] = $savedOperation->getUuid();
		$operationData['references'] = $run->movedReferences;
		$operationData['skippedReferences'] = $run->skippedReferences;

		return $operationData;
	}//end mergeResult()

	/**
	 * Load and guard both objects, refuse a merge that may not run, and snapshot the pair.
	 *
	 * @param MergeInstruction $instruction Which object merges into which.
	 *
	 * @return MergeRun The run, with both payloads and the pre-merge snapshot.
	 *
	 * @throws RuntimeException When self-merge, already-merged, or the survivor is not active.
	 * @throws MergeNotFullyReadableException When either object carries a property the caller may not read.
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.3
	 */
	private function startMerge(MergeInstruction $instruction): MergeRun {
		$pair = $this->pairOf(from: $instruction->from, into: $instruction->into);

		$run = new MergeRun(instruction: $instruction, pair: $pair);
		$this->refuseAlreadyMerged(config: $pair->config, fromData: $run->fromData);
		$this->refuseInactiveSurvivor(config: $pair->config, intoData: $run->intoData);
		$run->snapshot = $this->parts->sourceLinks->buildSnapshot(from: $pair->fromObject, into: $pair->intoObject);

		return $run;
	}//end startMerge()

	/**
	 * The resolver overrides a decision map stands for, or null without one.
	 *
	 * A decision map is turned into resolver OVERRIDES, which is the whole
	 * of design D-1: `SurvivorshipResolver::resolve()` has
	 * always taken an `$overrides` argument and nothing ever passed one, so
	 * the human's choice rides the mechanism that already existed rather
	 * than a second execution path beside it. The overrides are also
	 * written onto the survivor's own payload, so the record and its golden
	 * record agree about what survived.
	 *
	 * @param MergeRun                  $run       The merge, its pair and its instruction.
	 * @param array<string, mixed>|null $decisions Per-property choices, or null.
	 *
	 * @return array<string, mixed>|null The overrides.
	 *
	 * @throws MergeDecisionException When the decision map does not describe the preview it approves.
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.3
	 */
	private function decidedOverrides(MergeRun $run, ?array $decisions): ?array {
		if ($decisions === null) {
			return null;
		}

		$preMergeResolution = $this->parts->golden->recomputeSurvivor(pair: $run->pair);
		$decision           = new MergeDecision(decisions: $decisions, decidedBy: $run->instruction->mergedBy, reason: $run->instruction->reason);

		return $this->parts->decisions->overridesFromDecisions(
			choices: $this->parts->decisions->fieldChoices(pair: $run->pair, goldenRecord: $preMergeResolution['goldenRecord']),
			decision: $decision
		);
	}//end decidedOverrides()

	/**
	 * Relink the losing object's source records onto the survivor.
	 *
	 * Reverse-FK: rewrite each losing source object's back-reference to the
	 * survivor uuid (persisted), recording the moves for reversal. Embedded:
	 * merge the loser's `sourceLinkField` array onto the survivor payload.
	 *
	 * @param MergeRun $run The merge; its snapshot, survivor payload and count are updated.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.3
	 */
	private function relink(MergeRun $run): void {
		$survivorshipConfig = $this->parts->schemaConfig->getSurvivorshipConfig(schema: $run->pair->schema);
		if ($this->parts->reverseFk->isReverseFk(config: $survivorshipConfig) === true) {
			$reverseFkMoves = $this->parts->reverseFk->relinkReverseFk(run: $run, survivorshipConfig: $survivorshipConfig);
			$run->snapshot['reverseFkMoves'] = $reverseFkMoves;
			$run->relinkedCount = count($reverseFkMoves);
			return;
		}

		$relinked           = $this->parts->sourceLinks->relinkSourceRecords(pair: $run->pair);
		$run->intoData      = $relinked['intoData'];
		$run->relinkedCount = $relinked['count'];
	}//end relink()

	/**
	 * Mark the losing object as merged and save it.
	 *
	 * @param MergeRun $run The merge; its losing payload is updated.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.3
	 */
	private function markMerged(MergeRun $run): void {
		$fromObject  = $run->pair->fromObject;
		$statusField = $run->setting(key: 'statusField', default: self::DEFAULT_STATUS_FIELD);
		$run->fromData[$statusField] = $run->setting(key: 'mergedStatus', default: self::DEFAULT_MERGED_STATUS);
		$fromObject->setObject($run->fromData);
		(new ReadOnlyStamp(
			uuid: (string)$fromObject->getUuid(),
			properties: [$statusField]
		))->around(
			operation: fn () => $this->parts->store->saveInPlace(object: $fromObject)
		);
	}//end markMerged()

	/**
	 * Recompute the survivor over the combined source set, mark it active and save it.
	 *
	 * @param MergeRun $run The merge; its survivor payload and saved survivor are updated.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.3
	 */
	private function saveSurvivor(MergeRun $run): void {
		$intoObject = $run->pair->intoObject;
		$intoObject->setObject($this->survivorPayload(run: $run));
		$fields     = $this->parts->schemaConfig->engineFields(schema: $run->pair->schema);
		$run->survivor = (new ReadOnlyStamp(uuid: (string)$intoObject->getUuid(), properties: $fields))->around(
			operation: fn (): ObjectEntity => $this->objectService->saveObject(
				object: $intoObject,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: $intoObject->getRegister(), schema: $intoObject->getSchema()),
					uuid: $intoObject->getUuid()
				)
			)
		);
	}//end saveSurvivor()

	/**
	 * The survivor's payload with the decided overrides, the golden record, its provenance and the active status.
	 *
	 * @param MergeRun $run The merge; its survivor payload is updated.
	 *
	 * @return array<string, mixed> The survivor's payload.
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.3
	 */
	private function survivorPayload(MergeRun $run): array {
		$survivorshipConfig = $this->parts->schemaConfig->getSurvivorshipConfig(schema: $run->pair->schema);
		$resolution         = $this->resolveSurvivor(run: $run, survivorshipConfig: $survivorshipConfig);

		foreach (($run->overrides ?? []) as $property => $override) {
			$run->intoData[$property] = $override['value'];
		}

		$run->intoData[(string)($survivorshipConfig['goldenRecordField'] ?? 'goldenRecord')]        = $resolution['goldenRecord'];
		$run->intoData[(string)($survivorshipConfig['provenanceField'] ?? 'attributeProvenance')] = $resolution['attributeProvenance'];
		$run->intoData[$run->setting(key: 'statusField', default: self::DEFAULT_STATUS_FIELD)]   = $run->setting(
			key: 'survivorStatus',
			default: self::DEFAULT_SURVIVOR_STATUS
		);

		return $run->intoData;
	}//end survivorPayload()

	/**
	 * The golden record and provenance the resolver makes of both objects' sources.
	 *
	 * @param MergeRun             $run                The merge.
	 * @param array<string, mixed> $survivorshipConfig The `x-openregister-survivorship` block.
	 *
	 * @return array<string, mixed> The resolution.
	 */
	private function resolveSurvivor(MergeRun $run, array $survivorshipConfig): array {
		return $this->parts->survivorship->resolver->resolve(
			request: new GoldenRecordRequest(
				sourceRecords: $this->parts->golden->survivorSources(pair: $run->pair, intoData: $run->intoData),
				config: $survivorshipConfig,
				trust: $this->parts->golden->survivorTrust(pair: $run->pair),
				overrides: $run->overrides
			)
		);
	}//end resolveSurvivor()

	/**
	 * Persist the merge-operation row with the pre-merge snapshot.
	 *
	 * The decisions go ON the operation row, so a reversal and an audit both
	 * read what a person actually chose rather than re-deriving it.
	 *
	 * @param MergeRun                  $run       The merge.
	 * @param array<string, mixed>|null $decisions Per-property choices, or null.
	 *
	 * @return ObjectEntity The saved operation.
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.3
	 */
	private function persistOperation(MergeRun $run, ?array $decisions): ObjectEntity {
		return $this->objectService->saveObject(
			object: $this->operationRecord(run: $run, decisions: $decisions),
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: self::MERGE_REGISTER, schema: self::MERGE_SCHEMA)
			)
		);
	}//end persistOperation()

	/**
	 * The merge-operation row: both uuids, the reason, the snapshot and any decisions.
	 *
	 * @param MergeRun                  $run       The merge.
	 * @param array<string, mixed>|null $decisions Per-property choices, or null.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function operationRecord(MergeRun $run, ?array $decisions): array {
		$mergeOperation = [
			'mergedIntoUuid' => $run->instruction->into,
			'mergedFromUuids' => [$run->instruction->from],
			'reason' => $run->instruction->reason,
			'preMergeSnapshot' => $run->snapshot,
			'reversible' => true,
			'mergedAt' => (new DateTimeImmutable())->format(DATE_ATOM),
		];
		if ($decisions !== null) {
			$mergeOperation['fieldDecisions'] = $decisions;
		}

		return $mergeOperation;
	}//end operationRecord()

	/**
	 * Log the merge and dispatch the propagation event (no app-specific sync queue).
	 *
	 * @param MergeRun     $run       The merge, with its saved survivor.
	 * @param ObjectEntity $operation The saved merge operation.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.3
	 */
	private function announceMerge(MergeRun $run, ObjectEntity $operation): void {
		$this->parts->store->reporting->logger->info(
			'OpenRegister MDM: merge executed',
			['from' => $run->instruction->from, 'into' => $run->instruction->into, 'relinked' => $run->relinkedCount, 'by' => $run->instruction->mergedBy]
		);

		$this->parts->store->reporting->eventDispatcher->dispatchTyped(
			new ObjectsMergedEvent(
				survivorUuid: (string)$run->survivor?->getUuid(),
				mergedFromUuids: [$run->instruction->from],
				mergeOperationId: (string)$operation->getUuid(),
				isReversal: false
			)
		);
	}//end announceMerge()

	/**
	 * Refuse a merge whose losing object has already been merged into another.
	 *
	 * @param array<string, mixed> $config   The `x-openregister-merge` annotation (its `statusField` and `mergedStatus`).
	 * @param array<string, mixed> $fromData The losing object's payload.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the losing object already carries the merged status.
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.3
	 */
	private function refuseAlreadyMerged(array $config, array $fromData): void {
		$statusField  = (string)($config['statusField'] ?? self::DEFAULT_STATUS_FIELD);
		$mergedStatus = (string)($config['mergedStatus'] ?? self::DEFAULT_MERGED_STATUS);
		if ((string)($fromData[$statusField] ?? '') === $mergedStatus) {
			throw new RuntimeException('Source object has already been merged into another object.');
		}
	}//end refuseAlreadyMerged()

	/**
	 * Refuse a merge into an object that is not active.
	 *
	 * @param array<string, mixed> $config   The `x-openregister-merge` annotation (its `statusField` and `survivorStatus`).
	 * @param array<string, mixed> $intoData The surviving object's payload; no status counts as active.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the survivor carries a status other than the survivor status.
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.3
	 */
	private function refuseInactiveSurvivor(array $config, array $intoData): void {
		$statusField    = (string)($config['statusField'] ?? self::DEFAULT_STATUS_FIELD);
		$survivorStatus = (string)($config['survivorStatus'] ?? self::DEFAULT_SURVIVOR_STATUS);
		if ((string)($intoData[$statusField] ?? $survivorStatus) !== $survivorStatus) {
			throw new RuntimeException('Target object is not active and cannot receive a merge.');
		}
	}//end refuseInactiveSurvivor()

	/**
	 * Reverse a merge within the reversal window: restore both objects from
	 * `preMergeSnapshot` (golden record, provenance, status, source links),
	 * mark the operation reversed, and dispatch a reversal `ObjectsMergedEvent`.
	 * Rejected outside the window with no mutation.
	 *
	 * @param string $mergeOperationId Uuid of the `mergeOperation` row.
	 * @param string $reversedBy Acting user uid.
	 *
	 * @return array<string, mixed> The updated `mergeOperation` row.
	 *
	 * @throws RuntimeException When the operation is missing or no longer reversible.
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When the object store has no operation with this id.
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller may not read or write an object the reversal restores.
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.4
	 *
	 */
	#[\Override]
	public function reverseMerge(string $mergeOperationId, string $reversedBy): array {
		$operationEntity    = $this->parts->operations->mergeOperation(mergeOperationId: $mergeOperationId);
		$operation          = $operationEntity->getObject();
		$keptReferenceEdits = $this->parts->snapshotRestorer->restoreSnapshot(snapshot: $this->parts->reversal->restorableSnapshot(operation: $operation));

		// 4. Mark the operation reversed.
		$savedOperation = $this->parts->operations->markReversed(entity: $operationEntity, reversedBy: $reversedBy);

		$this->parts->store->reporting->logger->info(
			'OpenRegister MDM: merge reversed',
			['operation' => $mergeOperationId, 'by' => $reversedBy]
		);

		$this->parts->operations->dispatchReversed(operation: $operation, mergeOperationId: $mergeOperationId);

		$result = $savedOperation->getObject();
		$result['id'] = $savedOperation->getUuid();
		$result['keptReferenceEdits'] = $keptReferenceEdits;

		return $result;
	}//end reverseMerge()

	/**
	 * Determine whether a `mergeOperation` is still reversible: `reversible`
	 * is true, `reversedAt` is unset, and the elapsed time since `mergedAt`
	 * does not exceed `reversalWindowDays`.
	 *
	 * @param array<string, mixed> $operation The mergeOperation row.
	 * @param string|null $asOf As-of timestamp (null = now).
	 *
	 * @return bool True when reversible and within the window.
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.4
	 */
	public function isReversible(array $operation, ?string $asOf=null): bool {
		return $this->parts->reversal->isReversible(operation: $operation, asOf: $asOf);
	}//end isReversible()

	/**
	 * Compute the reversal deadline from a merge timestamp using the
	 * annotation's `reversalWindowDays` (falling back to the service
	 * constant), returned as an ISO date string.
	 *
	 * @param string $mergedAt Merge timestamp.
	 * @param array<string, mixed> $config `x-openregister-merge` annotation.
	 *
	 * @return string Reversal deadline (ISO date), or empty on parse error.
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
	 */
	public function reversalDeadline(string $mergedAt, array $config=[]): string {
		return $this->parts->reversal->reversalDeadline(mergedAt: $mergedAt, config: $config);
	}//end reversalDeadline()

	/**
	 * Build the pre-merge snapshot for both objects (pure — no I/O beyond the
	 * data already resolved on the passed-in entities): golden record,
	 * provenance, status, and the losing object's linked source-record owner.
	 *
	 * @param ObjectEntity $from The object being merged away.
	 * @param ObjectEntity $into The surviving object.
	 *
	 * @return array<string, mixed> The snapshot.
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
	 */
		public function buildSnapshot(ObjectEntity $from, ObjectEntity $into): array {
		return $this->parts->sourceLinks->buildSnapshot(from: $from, into: $into);
	}//end buildSnapshot()

	/**
	 * Normalise OpenRegister's stored `YYYY-MM-DD HH:MM:SS` date-time strings
	 * back to ISO-8601 (`...T...+00:00`) before an object is re-saved. OR
	 * stores date-time values in a space-separated form that its OWN schema
	 * validation later rejects against the `date-time` format on a
	 * getObject → mutate → saveObject round-trip; a reverse-FK relink / recompute
	 * only mutates one field but re-persists the whole object, so it must
	 * normalise the untouched date fields or the save fails. Recurses into
	 * nested arrays; leaves all non-date strings untouched.
	 *
	 * Delegates to {@see RoundTripDates::normalise()}.
	 *
	 * @param array<string, mixed> $data Object payload.
	 *
	 * @return array<string, mixed> Payload with space-format dates converted to ISO.
	 *
	 * @spec openspec/changes/archive/2026-10-05-mdm-reverse-fk-source-resolution/tasks.md#3.2
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	public static function normaliseRoundTripDates(array $data): array {
		return RoundTripDates::normalise(data: $data);
	}//end normaliseRoundTripDates()

	/**
	 * Load a readable object by uuid, RBAC + tenant scoped.
	 *
	 * @param string $uuid Object uuid.
	 *
	 * @return ObjectEntity The resolved object.
	 *
	 * @throws RuntimeException When the object cannot be found/read.
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.2
	 *
	 */
	private function loadReadable(string $uuid): ObjectEntity {
		try {
			$object = (new WriteCause())->asLookup(fn () => $this->objectService->find(id: $uuid, _rbac: true, _multitenancy: true));
		} catch (Throwable $e) {
			throw new RuntimeException(sprintf('Object "%s" is not readable: %s', $uuid, $e->getMessage()));
		}

		if ($object === null) {
			throw new RuntimeException(sprintf('Object "%s" was not found.', $uuid));
		}

		return $object;
	}//end loadReadable()

}//end class
