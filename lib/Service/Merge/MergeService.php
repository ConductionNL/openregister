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
use OCA\OpenRegister\Service\Survivorship\SourceRecordResolver;
use OCA\OpenRegister\Service\Survivorship\SurvivorshipResolver;
use OCA\OpenRegister\Service\Survivorship\SurvivorshipTrustLookup;
use OCA\OpenRegister\Service\Survivorship\TrustTierResolver;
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
	private const MERGE_REGISTER = 'merge-operation';

	/**
	 * Slug of the OR-owned trust-configuration register schema.
	 *
	 * @var string
	 */
	private const TRUST_CONFIGURATION_SCHEMA = 'trustConfiguration';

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
	 * Pure golden-record resolver, reused for recompute.
	 *
	 * @var SurvivorshipResolver
	 */
	private readonly SurvivorshipResolver $resolver;

	/**
	 * Pure trust-tier lookup + decay engine.
	 *
	 * @var TrustTierResolver
	 */
	private readonly TrustTierResolver $trustResolver;

	/**
	 * Mode-aware source-record resolver (embedded | reverseFk).
	 *
	 * @var SourceRecordResolver
	 */
	private readonly SourceRecordResolver $sourceRecordResolver;

	/**
	 * Dispatcher used to fire `ObjectsMergedEvent`.
	 *
	 * @var IEventDispatcher
	 */
	private readonly IEventDispatcher $eventDispatcher;

	/**
	 * Refuses a merge the caller cannot fully read.
	 *
	 * @var MergeReadabilityGuard
	 */
	private readonly MergeReadabilityGuard $readability;

	/**
	 * Per-property choices and the overrides a human decision implies.
	 *
	 * @var MergeFieldDecisions
	 */
	private readonly MergeFieldDecisions $decisions;

	/**
	 * Schema lookup and the merge / survivorship annotations.
	 *
	 * @var MergeSchemaConfig
	 */
	private readonly MergeSchemaConfig $schemaConfig;

	/**
	 * Restores the pre-merge snapshot on reversal.
	 *
	 * @var MergeSnapshotRestorer
	 */
	private readonly MergeSnapshotRestorer $snapshotRestorer;

	/**
	 * Reads and saves a merge participant in place.
	 *
	 * @var MergeObjectWrites
	 */
	private readonly MergeObjectWrites $writes;

	/**
	 * Moves reverse-FK source records onto the survivor.
	 *
	 * @var MergeReverseFkRelinker
	 */
	private readonly MergeReverseFkRelinker $reverseFk;

	/**
	 * PSR logger.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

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
		private readonly ?ReferenceRelinker $relinker=null,
	) {
		$this->resolver             = $survivorship->resolver;
		$this->trustResolver        = $survivorship->trustResolver;
		$this->sourceRecordResolver = $survivorship->sourceRecordResolver;
		$this->eventDispatcher      = $reporting->eventDispatcher;
		$this->logger               = $reporting->logger;
		$this->schemaConfig         = new MergeSchemaConfig(schemaMapper: $survivorship->schemaMapper);
		$this->decisions            = new MergeFieldDecisions(schemaConfig: $this->schemaConfig);
		$this->writes               = new MergeObjectWrites(objectService: $objectService);
		$this->reverseFk            = new MergeReverseFkRelinker(
			objectService: $objectService,
			sourceRecordResolver: $survivorship->sourceRecordResolver,
			writes: $this->writes,
			logger: $reporting->logger
		);
		$this->snapshotRestorer     = new MergeSnapshotRestorer(
			objectService: $objectService,
			writes: $this->writes,
			logger: $reporting->logger,
			engineFieldsOf: fn (ObjectEntity $entity): array => $this->engineFields(schema: $this->schemaConfig->loadSchema(object: $entity))
		);
		$this->readability          = new MergeReadabilityGuard(
			unreadable: new MergeUnreadableProperties(objectService: $objectService, propertyRbac: $propertyRbac, logger: $reporting->logger),
			audit: new MergeRefusalAudit(auditTrailMapper: $reporting->auditTrailMapper, logger: $reporting->logger)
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
		$pair       = $this->previewPair(from: $from, into: $into);
		$config     = $pair->config;
		$resolution = $this->recomputeSurvivor(pair: $pair);

		$now = new DateTimeImmutable();

		return [
			'from' => $from,
			'into' => $into,
			'postMergeGoldenRecord' => $resolution['goldenRecord'],
			'attributeProvenance' => $resolution['attributeProvenance'],
			'fieldChoices' => $this->decisions->fieldChoices(pair: $pair, goldenRecord: $resolution['goldenRecord']),
			'reversalDeadline' => $this->reversalDeadline(mergedAt: $now->format(DATE_ATOM), config: $config),
			'references' => $this->referencePreview(from: $from, into: $into),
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
	private function previewPair(string $from, string $into): MergePair {
		if ($from === $into) {
			throw new RuntimeException('Cannot merge an object into itself.');
		}

		$fromObject = $this->loadReadable(uuid: $from);
		$intoObject = $this->loadReadable(uuid: $into);
		$schema     = $this->schemaConfig->loadSchema(object: $intoObject);

		$pair = new MergePair(fromObject: $fromObject, intoObject: $intoObject, schema: $schema, config: $this->schemaConfig->getMergeConfig(schema: $schema));
		$this->readability->guardFullyReadable(pair: $pair);

		return $pair;
	}//end previewPair()

	/**
	 * The references a merge would move, by schema and count; none without a relinker.
	 *
	 * @param string $from The record that would go away.
	 * @param string $into The record that would stay.
	 *
	 * @return array<int, array{schema: string, count: int}>
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-relinks-every-reference-to-the-losing-record
	 */
	private function referencePreview(string $from, string $into): array {
		if ($this->relinker === null) {
			return [];
		}

		return $this->referencePlan(from: $from, into: $into)->references();
	}//end referencePreview()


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
		$this->guardReferenceCap(run: $run);

		$this->relink(run: $run);
		$this->relinkReferences(run: $run);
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
	 * The relinker's plan without the survivor's own fields: the merge saves the
	 * survivor from its own recomputed payload, which would overwrite a move made
	 * on it here.
	 *
	 * @param string $from The record that goes away.
	 * @param string $into The record that stays.
	 *
	 * @return ReferenceRelinkPlan
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-relinks-every-reference-to-the-losing-record
	 */
	private function referencePlan(string $from, string $into): ReferenceRelinkPlan {
		if ($this->relinker === null) {
			return new ReferenceRelinkPlan(moves: [], cap: ReferenceRelinker::DEFAULT_CAP);
		}

		$plan  = $this->relinker->plan(loserUuid: $from, survivorUuid: $into);
		$moves = array_values(array_filter($plan->moves, static fn (ReferenceMove $move): bool => $move->objectUuid !== $into));

		return new ReferenceRelinkPlan(moves: $moves, cap: $plan->cap, exceedsCap: $plan->exceedsCap);
	}//end referencePlan()

	/**
	 * Refuse a merge whose loser is referenced from more places than the relinker may move, before anything is written.
	 *
	 * @param MergeRun $run The merge.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the references exceed the cap.
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-relinks-every-reference-to-the-losing-record
	 */
	private function guardReferenceCap(MergeRun $run): void {
		if ($this->relinker === null) {
			return;
		}

		$plan = $this->referencePlan(from: $run->instruction->from, into: $run->instruction->into);
		if ($plan->exceedsCap === true) {
			throw new RuntimeException(
				sprintf(
					'"%s" is referenced from more than %s places. Merge it with a bulk job instead.',
					$run->instruction->from,
					$plan->cap
				)
			);
		}
	}//end guardReferenceCap()

	/**
	 * Move every reference to the loser that the configured relink left onto the
	 * survivor, as the merging user, and keep each move in the snapshot.
	 *
	 * Planned after the configured relink, so a move that relink made is no
	 * longer a reference to the loser and is not made twice.
	 *
	 * @param MergeRun $run The merge; its snapshot, moved and skipped references are set.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-relinks-every-reference-to-the-losing-record
	 */
	private function relinkReferences(MergeRun $run): void {
		if ($this->relinker === null) {
			return;
		}

		$plan   = $this->referencePlan(from: $run->instruction->from, into: $run->instruction->into);
		$result = $this->relinker->apply(plan: $plan, actor: (string)$run->instruction->mergedBy);

		$run->snapshot['referenceMoves'] = $result['applied'];
		$run->skippedReferences = $result['skipped'];
		$run->movedReferences   = $this->writtenReferences(plan: $plan, applied: $result['applied']);
	}//end relinkReferences()

	/**
	 * The planned reference moves the relinker actually wrote.
	 *
	 * @param ReferenceRelinkPlan             $plan    The plan.
	 * @param array<int, array<string, mixed>> $applied The applied moves: object and path.
	 *
	 * @return array<int, mixed> The written moves as references.
	 */
	private function writtenReferences(ReferenceRelinkPlan $plan, array $applied): array {
		$written = [];
		foreach ($applied as $move) {
			$written[$move['object'] . "\0" . $move['path']] = true;
		}

		$moved = array_values(
			array_filter(
				$plan->moves,
				static fn (ReferenceMove $move): bool => isset($written[$move->objectUuid . "\0" . $move->path]) === true
			)
		);

		return (new ReferenceRelinkPlan(moves: $moved, cap: $plan->cap))->references();
	}//end writtenReferences()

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
		if ($instruction->from === $instruction->into) {
			throw new RuntimeException('Cannot merge an object into itself.');
		}

		$fromObject = $this->loadReadable(uuid: $instruction->from);
		$intoObject = $this->loadReadable(uuid: $instruction->into);
		$schema     = $this->schemaConfig->loadSchema(object: $intoObject);

		$pair = new MergePair(fromObject: $fromObject, intoObject: $intoObject, schema: $schema, config: $this->schemaConfig->getMergeConfig(schema: $schema));
		$this->readability->guardFullyReadable(pair: $pair);

		$run = new MergeRun(instruction: $instruction, pair: $pair);
		$this->refuseAlreadyMerged(config: $pair->config, fromData: $run->fromData);
		$this->refuseInactiveSurvivor(config: $pair->config, intoData: $run->intoData);
		$run->snapshot = $this->buildSnapshot(from: $fromObject, into: $intoObject);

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

		$preMergeResolution = $this->recomputeSurvivor(pair: $run->pair);
		$decision           = new MergeDecision(decisions: $decisions, decidedBy: $run->instruction->mergedBy, reason: $run->instruction->reason);

		return $this->decisions->overridesFromDecisions(
			choices: $this->decisions->fieldChoices(pair: $run->pair, goldenRecord: $preMergeResolution['goldenRecord']),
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
		$survivorshipConfig = $this->schemaConfig->getSurvivorshipConfig(schema: $run->pair->schema);
		if ($this->sourceRecordResolver->isReverseFk(config: $survivorshipConfig) === true) {
			$reverseFkMoves = $this->reverseFk->relinkReverseFk(run: $run, survivorshipConfig: $this->schemaConfig->getSurvivorshipConfig(schema: $run->pair->schema));
			$run->snapshot['reverseFkMoves'] = $reverseFkMoves;
			$run->relinkedCount = count($reverseFkMoves);
			return;
		}

		$relinked           = $this->relinkSourceRecords(pair: $run->pair);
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
			operation: fn () => $this->writes->saveInPlace(object: $fromObject)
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
		$fields     = $this->engineFields(schema: $run->pair->schema);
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
	 * The fields the merge engine itself writes on a record: its merge status, golden record and provenance.
	 *
	 * A schema may declare them `readOnly` so no client can set them; the engine
	 * still stamps them, as the merging user (see {@see ReadOnlyStamp}).
	 *
	 * @param Schema|null $schema The merged records' schema.
	 *
	 * @return list<string> The field names.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-an-engine-may-stamp-the-readonly-fields-it-owns
	 */
	private function engineFields(?Schema $schema): array {
		$survivorship = $this->schemaConfig->getSurvivorshipConfig(schema: $schema);

		return [
			(string)($this->schemaConfig->getMergeConfig(schema: $schema)['statusField'] ?? self::DEFAULT_STATUS_FIELD),
			(string)($survivorship['goldenRecordField'] ?? 'goldenRecord'),
			(string)($survivorship['provenanceField'] ?? 'attributeProvenance'),
		];
	}//end engineFields()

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
		$survivorshipConfig = $this->schemaConfig->getSurvivorshipConfig(schema: $run->pair->schema);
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
		return $this->resolver->resolve(
			request: new GoldenRecordRequest(
				sourceRecords: $this->survivorSources(pair: $run->pair, intoData: $run->intoData),
				config: $survivorshipConfig,
				trust: $this->survivorTrust(pair: $run->pair),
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
		$this->logger->info(
			'OpenRegister MDM: merge executed',
			['from' => $run->instruction->from, 'into' => $run->instruction->into, 'relinked' => $run->relinkedCount, 'by' => $run->instruction->mergedBy]
		);

		$this->eventDispatcher->dispatchTyped(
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
		$operationEntity    = $this->mergeOperation(mergeOperationId: $mergeOperationId);
		$operation          = $operationEntity->getObject();
		$keptReferenceEdits = $this->snapshotRestorer->restoreSnapshot(snapshot: $this->restorableSnapshot(operation: $operation));

		// 4. Mark the operation reversed.
		$savedOperation = $this->markReversed(entity: $operationEntity, reversedBy: $reversedBy);

		$this->logger->info(
			'OpenRegister MDM: merge reversed',
			['operation' => $mergeOperationId, 'by' => $reversedBy]
		);

		$this->dispatchReversed(operation: $operation, mergeOperationId: $mergeOperationId);

		$result = $savedOperation->getObject();
		$result['id'] = $savedOperation->getUuid();
		$result['keptReferenceEdits'] = $keptReferenceEdits;

		return $result;
	}//end reverseMerge()

	/**
	 * The stored merge operation, read as a lookup.
	 *
	 * @param string $mergeOperationId The operation's uuid.
	 *
	 * @return ObjectEntity The operation.
	 *
	 * @throws RuntimeException When no such operation exists.
	 */
	private function mergeOperation(string $mergeOperationId): ObjectEntity {
		$operationEntity = (new WriteCause())->asLookup(fn () => $this->objectService->find(
			id: $mergeOperationId,
			options: new ObjectFindOptions(schema: self::MERGE_SCHEMA)
		));
		if ($operationEntity === null) {
			throw new RuntimeException('Merge operation not found.');
		}

		return $operationEntity;

	}//end mergeOperation()

	/**
	 * Announce that a merge was reversed, naming its survivor and the objects merged into it.
	 *
	 * @param array<string, mixed> $operation        The operation's payload.
	 * @param string               $mergeOperationId The operation's uuid.
	 *
	 * @return void
	 */
	private function dispatchReversed(array $operation, string $mergeOperationId): void {
		$this->eventDispatcher->dispatchTyped(
			new ObjectsMergedEvent(
				survivorUuid: (string)($operation['mergedIntoUuid'] ?? ''),
				mergedFromUuids: (array)($operation['mergedFromUuids'] ?? []),
				mergeOperationId: $mergeOperationId,
				isReversal: true
			)
		);

	}//end dispatchReversed()

	/**
	 * The pre-merge snapshot of a merge operation that may still be reversed.
	 *
	 * @param array<string, mixed> $operation The `mergeOperation` row.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When the reversal window has expired or there is nothing to restore.
	 */
	private function restorableSnapshot(array $operation): array {
		if ($this->isReversible(operation: $operation) === false) {
			throw new RuntimeException('Reversal window has expired.');
		}

		$snapshot = ($operation['preMergeSnapshot'] ?? []);
		if (is_array($snapshot) === false || empty($snapshot['objects']) === true) {
			throw new RuntimeException('Merge operation has no restorable snapshot.');
		}

		return $snapshot;
	}//end restorableSnapshot()

	/**
	 * Mark a merge operation reversed (when, by whom, no longer reversible) and persist it.
	 *
	 * @param ObjectEntity $entity     The `mergeOperation` object.
	 * @param string       $reversedBy Acting user uid.
	 *
	 * @return ObjectEntity The saved operation.
	 */
	private function markReversed(ObjectEntity $entity, string $reversedBy): ObjectEntity {
		$operation = $entity->getObject();
		$operation['reversedAt'] = (new DateTimeImmutable())->format(DATE_ATOM);
		$operation['reversedBy'] = $reversedBy;
		$operation['reversible'] = false;
		$entity->setObject($operation);

		return $this->objectService->saveObject(
			object: $entity,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: self::MERGE_REGISTER, schema: self::MERGE_SCHEMA),
				uuid: $entity->getUuid()
			)
		);
	}//end markReversed()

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
	public function isReversible(array $operation, ?string $asOf = null): bool {
		if (($operation['reversible'] ?? false) !== true) {
			return false;
		}

		$mergedAt = (string)($operation['mergedAt'] ?? '');
		if (self::isReversed(operation: $operation) === true || $mergedAt === '') {
			return false;
		}

		return self::withinReversalWindow(
			operation: $operation,
			asOf: ($asOf ?? (new DateTimeImmutable())->format(DATE_ATOM))
		);
	}//end isReversible()

	/**
	 * Whether a mergeOperation row already carries a `reversedAt`.
	 *
	 * @param array<string, mixed> $operation The mergeOperation row.
	 *
	 * @return bool True when reversedAt is set and not empty.
	 */
	private static function isReversed(array $operation): bool {
		return ($operation['reversedAt'] ?? '') !== '' && ($operation['reversedAt'] ?? null) !== null;
	}//end isReversed()

	/**
	 * The reversal window in days: the row's `reversalWindowDays` when numeric, else the default.
	 *
	 * @param array<string, mixed> $config A mergeOperation row or an `x-openregister-merge` annotation.
	 *
	 * @return int The window in days.
	 */
	private static function reversalWindowDaysOf(array $config): int {
		if (is_numeric($config['reversalWindowDays'] ?? null) === true) {
			return (int)$config['reversalWindowDays'];
		}

		return self::DEFAULT_REVERSAL_WINDOW_DAYS;
	}//end reversalWindowDaysOf()

	/**
	 * Whether `asOf` falls on or before the row's `mergedAt` plus its reversal window.
	 *
	 * @param array<string, mixed> $operation The mergeOperation row; its mergedAt is set.
	 * @param string               $asOf      The moment to judge.
	 *
	 * @return bool False also when a timestamp cannot be parsed.
	 */
	private static function withinReversalWindow(array $operation, string $asOf): bool {
		$windowDays = self::reversalWindowDaysOf(config: $operation);
		try {
			$merged   = new DateTimeImmutable((string)$operation['mergedAt']);
			$current  = new DateTimeImmutable($asOf);
			$deadline = $merged->add(new DateInterval('P' . $windowDays . 'D'));
		} catch (Exception $e) {
			return false;
		}

		return $current <= $deadline;
	}//end withinReversalWindow()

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
		$fromUuid = (string)$from->getUuid();
		$intoUuid = (string)$into->getUuid();

		$objects = [];
		foreach ([$fromUuid => $from, $intoUuid => $into] as $uuid => $entity) {
			$data = $entity->getObject();
			$objects[$uuid] = $data;
		}

		return ['objects' => $objects, 'sourceLinks' => $this->snapshotSourceLinks(from: $from)];
	}//end buildSnapshot()

	/**
	 * The losing object's source links for the snapshot; none when its schema has no source-link field.
	 *
	 * @param ObjectEntity $from The object being merged away.
	 *
	 * @return array<int|string, mixed> The source links.
	 */
	private function snapshotSourceLinks(ObjectEntity $from): array {
		$config          = $this->schemaConfig->getMergeConfig(schema: $this->schemaConfig->loadSchema(object: $from));
		$sourceLinkField = (string)($config['sourceLinkField'] ?? '');
		if ($sourceLinkField === '') {
			return [];
		}

		return $this->sourceLinksOf(from: $from, sourceLinkField: $sourceLinkField);
	}//end snapshotSourceLinks()

	/**
	 * Map each source record the losing object links in `sourceLinkField` to that object's uuid.
	 *
	 * @param ObjectEntity $from            The object being merged away.
	 * @param string       $sourceLinkField The field holding its linked source records.
	 *
	 * @return array<string, string> Source uuid to the losing object's uuid.
	 */
	private function sourceLinksOf(ObjectEntity $from, string $sourceLinkField): array {
		$raw = ($from->getObject()[$sourceLinkField] ?? []);
		if (is_array($raw) === false) {
			return [];
		}

		$fromUuid    = (string)$from->getUuid();
		$sourceLinks = [];
		foreach ($raw as $entry) {
			$sourceUuid = $this->sourceUuidOf(entry: $entry);
			if ($sourceUuid !== '') {
				$sourceLinks[$sourceUuid] = $fromUuid;
			}
		}

		return $sourceLinks;
	}//end sourceLinksOf()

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
	public function reversalDeadline(string $mergedAt, array $config = []): string {
		$windowDays = self::reversalWindowDaysOf(config: $config);

		try {
			$merged = new DateTimeImmutable($mergedAt);
		} catch (Exception $e) {
			return '';
		}

		return $merged->add(new DateInterval('P' . $windowDays . 'D'))->format('Y-m-d');
	}//end reversalDeadline()

	/**
	 * Relink the losing object's source records onto the survivor's
	 * `sourceLinkField`, returning the updated survivor payload + count.
	 *
	 * Both payloads are read as loaded; the field holding the linked source
	 * records is the merge annotation's `sourceLinkField`.
	 *
	 * @param MergePair $pair Both objects and the `x-openregister-merge` annotation.
	 *
	 * @return array{intoData: array<string, mixed>, count: int}
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.3
	 */
	private function relinkSourceRecords(MergePair $pair): array {
		$intoData        = $pair->intoObject->getObject();
		$sourceLinkField = (string)($pair->config['sourceLinkField'] ?? '');
		$fromSources     = $this->loserSourceLinks(pair: $pair, sourceLinkField: $sourceLinkField);
		if ($fromSources === null) {
			return ['intoData' => $intoData, 'count' => 0];
		}

		$intoSources = ($intoData[$sourceLinkField] ?? []);
		if (is_array($intoSources) === false) {
			$intoSources = [];
		}

		$merged = array_values(array_unique(array_merge($intoSources, $fromSources), SORT_REGULAR));
		$intoData[$sourceLinkField] = $merged;

		return ['intoData' => $intoData, 'count' => count($fromSources)];
	}//end relinkSourceRecords()

	/**
	 * The losing object's source links, or null when there is no source-link field or it holds no list.
	 *
	 * @param MergePair $pair            The pair.
	 * @param string    $sourceLinkField The merge config's source-link field.
	 *
	 * @return array<int|string, mixed>|null The links.
	 */
	private function loserSourceLinks(MergePair $pair, string $sourceLinkField): ?array {
		if ($sourceLinkField === '') {
			return null;
		}

		$fromSources = ($pair->fromObject->getObject()[$sourceLinkField] ?? []);
		if (is_array($fromSources) === false) {
			return null;
		}

		return $fromSources;
	}//end loserSourceLinks()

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
	 * Recompute the survivor's golden record over the union of both objects'
	 * linked source records, via the pure `SurvivorshipResolver`, with no
	 * per-property decisions applied.
	 *
	 * @param MergePair $pair Both objects, the resolved schema (survivorship config + trust rows)
	 *                        and the `x-openregister-merge` annotation.
	 *
	 * @return array{goldenRecord: array<string, mixed>, attributeProvenance: array<string, mixed>}
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.2
	 */
	private function recomputeSurvivor(MergePair $pair): array {
		return $this->resolver->resolve(
			request: new GoldenRecordRequest(
				sourceRecords: $this->survivorSources(pair: $pair, intoData: $pair->intoObject->getObject()),
				config: $this->schemaConfig->getSurvivorshipConfig(schema: $pair->schema),
				trust: $this->survivorTrust(pair: $pair)
			)
		);
	}//end recomputeSurvivor()

	/**
	 * The union of both masters' source records, via the mode-aware resolver.
	 *
	 * Embedded: reads each payload's `sourceLinkField`. Reverse-FK: queries
	 * each master's uuid — this is correct both for preview (the loser's
	 * sources still point at the loser) and after relink at execute time (they
	 * now point at the survivor; the loser query then yields none). A
	 * single-valued back-reference means no source is double-counted.
	 *
	 * @param MergePair            $pair     Both objects and their schema.
	 * @param array<string, mixed> $intoData The survivor payload (already relinked at execute time).
	 *
	 * @return array<int, mixed> The source records.
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.2
	 */
	private function survivorSources(MergePair $pair, array $intoData): array {
		$survivorshipConfig = $this->schemaConfig->getSurvivorshipConfig(schema: $pair->schema);

		return array_merge(
			$this->sourceRecordResolver->resolveSources(
				master: self::masterRecordOf(object: $pair->intoObject, data: $intoData),
				config: $survivorshipConfig
			),
			$this->sourceRecordResolver->resolveSources(
				master: self::masterRecordOf(object: $pair->fromObject, data: $pair->fromObject->getObject()),
				config: $survivorshipConfig
			)
		);
	}//end survivorSources()

	/**
	 * A master as the source resolver reads it: its data, uuid and register.
	 *
	 * @param ObjectEntity         $object The master object.
	 * @param array<string, mixed> $data   The data to resolve from.
	 *
	 * @return MasterRecord The master.
	 */
	private static function masterRecordOf(ObjectEntity $object, array $data): MasterRecord {
		return new MasterRecord(data: $data, uuid: (string)$object->getUuid(), register: (string)$object->getRegister());
	}//end masterRecordOf()

	/**
	 * The trust lookup the resolver ranks the pair's source records with.
	 *
	 * @param MergePair $pair The pair; its annotation, survivorship block or schema slug names the entity type.
	 *
	 * @return SurvivorshipTrustLookup
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.2
	 */
	private function survivorTrust(MergePair $pair): SurvivorshipTrustLookup {
		$survivorshipConfig = $this->schemaConfig->getSurvivorshipConfig(schema: $pair->schema);
		$entityType         = (string)(
			$pair->config['entityType'] ?? $survivorshipConfig['entityType'] ?? ($pair->schema?->getSlug() ?? '')
		);

		return new SurvivorshipTrustLookup(
			entityType: $entityType,
			trustRows: $this->loadTrustRows(entityType: $entityType),
			trustResolver: $this->trustResolver,
			asOf: new DateTimeImmutable()
		);
	}//end survivorTrust()

	/**
	 * Resolve a source-record entry's own uuid (for the snapshot's
	 * `sourceLinks` map), from either an embedded record or a plain
	 * uuid/id reference string.
	 *
	 * @param mixed $entry Source-record entry.
	 *
	 * @return string Resolved uuid, or empty when unresolvable.
	 */
	private function sourceUuidOf($entry): string {
		if (is_string($entry) === true) {
			return $entry;
		}

		if (is_array($entry) === true) {
			return (string)($entry['id'] ?? ($entry['uuid'] ?? ''));
		}

		return '';
	}//end sourceUuidOf()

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

	/**
	 * Load the candidate trust-configuration rows for an entity type via the
	 * OR-owned `trustConfiguration` register (RBAC + tenant scoped).
	 *
	 * @param string $entityType Entity type to scope the lookup.
	 *
	 * @return array<int, array<string, mixed>> Trust-configuration rows.
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.2
	 */
	private function loadTrustRows(string $entityType): array {
		if ($entityType === '') {
			return [];
		}

		$rows = [];
		foreach ($this->trustObjects(entityType: $entityType) as $object) {
			if ($object instanceof ObjectEntity) {
				$rows[] = $object->getObject();
			}
		}

		return $rows;
	}//end loadTrustRows()

	/**
	 * The trust-configuration objects of one entity type; none when they cannot be read.
	 *
	 * @param string $entityType The entity type.
	 *
	 * @return array<int, mixed> The objects found.
	 */
	private function trustObjects(string $entityType): array {
		try {
			$filters = ['schema' => self::TRUST_CONFIGURATION_SCHEMA, 'entityType' => $entityType];
			return $this->objectService->findAll(['filters' => $filters], _rbac: true, _multitenancy: true);
		} catch (Throwable) {
			return [];
		}

	}//end trustObjects()
}//end class
