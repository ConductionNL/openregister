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

use OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization;
use DateInterval;
use DateTimeImmutable;
use Exception;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\MergeInstruction;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Service\PropertyAccessRequest;
use OCA\OpenRegister\Service\SchemaProperty;
use OCA\OpenRegister\Kernel\Contracts\ObjectMergerInterface;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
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
use RuntimeException;
use Throwable;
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
	private const DEFAULT_STATUS_FIELD = 'status';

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
	public const MERGE_REFUSED_ACTION = 'merge.refused';

	/**
	 * Schema lookup for the merge + survivorship annotations.
	 *
	 * @var SchemaMapperInterface
	 */
	private readonly SchemaMapperInterface $schemaMapper;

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
	 * Audit writer for a refused merge attempt.
	 *
	 * @var AuditTrailMapperInterface
	 */
	private readonly AuditTrailMapperInterface $auditTrailMapper;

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
		private readonly PropertyRbacHandler $propertyRbac,
		MergeSurvivorshipServices $survivorship,
		MergeReportingServices $reporting,
		private readonly ?ReferenceRelinker $relinker=null,
	) {
		$this->schemaMapper         = $survivorship->schemaMapper;
		$this->resolver             = $survivorship->resolver;
		$this->trustResolver        = $survivorship->trustResolver;
		$this->sourceRecordResolver = $survivorship->sourceRecordResolver;
		$this->eventDispatcher      = $reporting->eventDispatcher;
		$this->auditTrailMapper     = $reporting->auditTrailMapper;
		$this->logger               = $reporting->logger;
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
			'fieldChoices' => $this->fieldChoices(pair: $pair, goldenRecord: $resolution['goldenRecord']),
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
		$schema     = $this->loadSchema(object: $intoObject);

		$pair = new MergePair(fromObject: $fromObject, intoObject: $intoObject, schema: $schema, config: $this->getMergeConfig(schema: $schema));
		$this->guardFullyReadable(pair: $pair);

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
		$schema     = $this->loadSchema(object: $intoObject);

		$pair = new MergePair(fromObject: $fromObject, intoObject: $intoObject, schema: $schema, config: $this->getMergeConfig(schema: $schema));
		$this->guardFullyReadable(pair: $pair);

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

		return $this->overridesFromDecisions(
			choices: $this->fieldChoices(pair: $run->pair, goldenRecord: $preMergeResolution['goldenRecord']),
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
		$survivorshipConfig = $this->getSurvivorshipConfig(schema: $run->pair->schema);
		if ($this->sourceRecordResolver->isReverseFk(config: $survivorshipConfig) === true) {
			$reverseFkMoves = $this->relinkReverseFk(run: $run);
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
	 * @SuppressWarnings(PHPMD.StaticAccess) ReadOnlyStamp::run() is a scope frame like WriteCause; there is no instance to inject.
	 */
	private function markMerged(MergeRun $run): void {
		$fromObject  = $run->pair->fromObject;
		$statusField = $run->setting(key: 'statusField', default: self::DEFAULT_STATUS_FIELD);
		$run->fromData[$statusField] = $run->setting(key: 'mergedStatus', default: self::DEFAULT_MERGED_STATUS);
		$fromObject->setObject($run->fromData);
		ReadOnlyStamp::run(
			uuid: (string)$fromObject->getUuid(),
			properties: [$statusField],
			operation: fn () => $this->saveInPlace(object: $fromObject)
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
	 * @SuppressWarnings(PHPMD.StaticAccess) ReadOnlyStamp::run() is a scope frame like WriteCause; there is no instance to inject.
	 */
	private function saveSurvivor(MergeRun $run): void {
		$intoObject = $run->pair->intoObject;
		$intoObject->setObject($this->survivorPayload(run: $run));
		$run->survivor = ReadOnlyStamp::run(
			uuid: (string)$intoObject->getUuid(),
			properties: $this->engineFields(schema: $run->pair->schema),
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
		$survivorship = $this->getSurvivorshipConfig(schema: $schema);

		return [
			(string)($this->getMergeConfig(schema: $schema)['statusField'] ?? self::DEFAULT_STATUS_FIELD),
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
		$survivorshipConfig = $this->getSurvivorshipConfig(schema: $run->pair->schema);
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
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 */
	#[\Override]
	public function reverseMerge(string $mergeOperationId, string $reversedBy): array {
		$operationEntity    = $this->mergeOperation(mergeOperationId: $mergeOperationId);
		$operation          = $operationEntity->getObject();
		$keptReferenceEdits = $this->restoreSnapshot(snapshot: $this->restorableSnapshot(operation: $operation));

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
	 * Put a merge's pre-merge snapshot back: reverse-FK moves, moved references,
	 * each object's state and the embedded source-record links, in that order.
	 *
	 * @param array<string, mixed> $snapshot The operation's preMergeSnapshot.
	 *
	 * @return array<int, array{object: string, path: string}> The references a later edit kept.
	 */
	private function restoreSnapshot(array $snapshot): array {
		// 1. Reverse-FK: restore each moved source object's back-reference to
		// its pre-merge master FIRST, so restoring the master payloads below
		// recomputes each golden record over the correct (restored) source set.
		$this->restoreReverseFkMoves(moves: ($snapshot['reverseFkMoves'] ?? []));

		// Put back every reference the relinker moved, where the field still
		// holds what the merge wrote; a later edit wins and is reported.
		$keptReferenceEdits = $this->restoreReferenceMoves(moves: ($snapshot['referenceMoves'] ?? []));

		// 2. Restore each object's golden record, provenance and status (best-effort).
		foreach ($snapshot['objects'] as $uuid => $state) {
			$this->restoreObjectState(uuid: (string)$uuid, state: $state);
		}

		// 3. Restore embedded source-record linkages (best-effort — skip unresolvable records).
		foreach (($snapshot['sourceLinks'] ?? []) as $sourceUuid => $link) {
			$this->restoreSourceLink(sourceUuid: (string)$sourceUuid, link: $link);
		}

		return $keptReferenceEdits;
	}//end restoreSnapshot()

	/**
	 * Restore every reverse-FK move of a snapshot; entries that are not arrays are skipped.
	 *
	 * @param array<int, mixed> $moves The snapshot's reverseFkMoves.
	 *
	 * @return void
	 */
	private function restoreReverseFkMoves(array $moves): void {
		foreach ($moves as $move) {
			if (is_array($move) === true) {
				$this->restoreReverseFkMove(move: $move);
			}
		}
	}//end restoreReverseFkMoves()

	/**
	 * Put back every moved reference of a snapshot, collecting the ones a later edit kept.
	 *
	 * @param array<int, mixed> $moves The snapshot's referenceMoves.
	 *
	 * @return array<int, array{object: string, path: string}> The references a later edit kept.
	 */
	private function restoreReferenceMoves(array $moves): array {
		$kept = [];
		foreach ($moves as $move) {
			if (is_array($move) === true && $this->restoreReferenceMove(move: $move) === false) {
				$kept[] = ['object' => (string)($move['object'] ?? ''), 'path' => (string)($move['path'] ?? '')];
			}
		}

		return $kept;
	}//end restoreReferenceMoves()

	/**
	 * Put one moved reference back, when its field still holds what the merge wrote.
	 *
	 * @param array<string, mixed> $move The snapshot move: object, path, before and after.
	 *
	 * @return bool True when restored or nothing was left to restore; false when the field was edited since, or the restore failed.
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-relinks-every-reference-to-the-losing-record
	 */
	private function restoreReferenceMove(array $move): bool {
		$objectUuid = (string)($move['object'] ?? '');
		$path       = (string)($move['path'] ?? '');
		if ($objectUuid === '' || $path === '') {
			return true;
		}

		try {
			return $this->putReferenceBack(move: $move);
		} catch (Throwable $e) {
			$this->logger->warning(
				sprintf('Merge reversal could not restore reference "%s" on "%s": %s', $path, $objectUuid, $e->getMessage())
			);
			return false;
		}
	}//end restoreReferenceMove()

	/**
	 * Write a moved reference's `before` value back to its object, unless the field no
	 * longer holds the merge's `after` value.
	 *
	 * @param array<string, mixed> $move The snapshot move: object, path, before and after; object and path are set.
	 *
	 * @return bool False when the object is gone or the field was edited since the merge.
	 */
	private function putReferenceBack(array $move): bool {
		$entity = $this->findForWrite(uuid: (string)$move['object']);
		if ($entity === null) {
			return false;
		}

		$data = $entity->getObject();
		if ($this->isEditedSinceMerge(data: $data, move: $move) === true) {
			return false;
		}

		$data = self::normaliseRoundTripDates(data: $data);
		$data[(string)$move['path']] = ($move['before'] ?? null);
		$entity->setObject($data);
		$this->saveInPlace(object: $entity);

		return true;
	}//end putReferenceBack()

	/**
	 * Whether the moved field no longer holds what the merge wrote; logged, since the reversal keeps it.
	 *
	 * @param array<string, mixed> $data The object's current data.
	 * @param array<string, mixed> $move The snapshot move: object, path, before and after.
	 *
	 * @return bool True when the field was edited after the merge.
	 */
	private function isEditedSinceMerge(array $data, array $move): bool {
		$path = (string)$move['path'];
		if (($data[$path] ?? null) === ($move['after'] ?? null)) {
			return false;
		}

		$this->logger->info(
			sprintf('Merge reversal kept "%s" on "%s": it was edited after the merge.', $path, (string)$move['object'])
		);
		return true;
	}//end isEditedSinceMerge()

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
		$config          = $this->getMergeConfig(schema: $this->loadSchema(object: $from));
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
	 * Reverse-FK relink: rewrite each of the losing master's source objects'
	 * back-reference field to the surviving master's uuid (a persisted write
	 * per source object), returning the list of moves for the reversal
	 * snapshot. Unresolvable/failed writes are logged and skipped.
	 *
	 * The survivorship config (carrying the reverse-FK `sourceLink`) is the
	 * pair's schema's; the losing master's register is the source register
	 * when the annotation omits one (the magic-table query needs it).
	 *
	 * @param MergeRun $run The merge: the pair, and both master references as the caller gave them.
	 *
	 * @return array<int, array{sourceUuid: string, referenceField: string, prior: string}>
	 *
	 * @spec openspec/changes/archive/2026-10-05-mdm-reverse-fk-source-resolution/tasks.md#3.2
	 */
	private function relinkReverseFk(MergeRun $run): array {
		$survivorshipConfig = $this->getSurvivorshipConfig(schema: $run->pair->schema);
		$descriptor         = $this->sourceRecordResolver->reverseFkDescriptor(config: $survivorshipConfig);
		if ($descriptor === null) {
			return [];
		}

		$moves = [];
		foreach ($this->heldReverseFkSources(run: $run, descriptor: $descriptor) as $object) {
			$move = $this->repointSource(run: $run, object: $object, referenceField: $descriptor['referenceField']);
			if ($move !== null) {
				$moves[] = $move;
			}
		}

		return $moves;
	}//end relinkReverseFk()

	/**
	 * Point one source object's back-reference at the survivor and save it.
	 *
	 * @param MergeRun     $run            The merge.
	 * @param ObjectEntity $object         The source object.
	 * @param string       $referenceField Its back-reference field.
	 *
	 * @return array{sourceUuid: string, referenceField: string, prior: string}|null The move, or null when the save failed.
	 */
	private function repointSource(MergeRun $run, ObjectEntity $object, string $referenceField): ?array {
		$data = self::normaliseRoundTripDates(data: $object->getObject());
		$data[$referenceField] = $run->instruction->into;
		$object->setObject($data);
		if ($this->saveMovedSource(object: $object) === false) {
			return null;
		}

		return [
			'sourceUuid' => (string)$object->getUuid(),
			'referenceField' => $referenceField,
			'prior' => $run->instruction->from,
		];
	}//end repointSource()

	/**
	 * The reverse-FK sources whose back-reference still holds the losing master.
	 *
	 * @param MergeRun                                                                    $run        The merge.
	 * @param array{sourceSchema: string, referenceField: string, sourceRegister: string} $descriptor The reverse-FK descriptor.
	 *
	 * @return list<ObjectEntity> The sources to move.
	 */
	private function heldReverseFkSources(MergeRun $run, array $descriptor): array {
		return array_values(
			array_filter(
				$this->reverseFkSources(run: $run, descriptor: $descriptor),
				static fn (mixed $object): bool => self::referenceHeldBy(
					object: $object,
					field: $descriptor['referenceField']
				) === $run->instruction->from
			)
		);

	}//end heldReverseFkSources()

	/**
	 * The value a candidate's back-reference field holds.
	 *
	 * @param mixed  $object The candidate.
	 * @param string $field  The back-reference field.
	 *
	 * @return string|null The field as a string, or null when the candidate is no ObjectEntity.
	 */
	private static function referenceHeldBy(mixed $object, string $field): ?string {
		if (($object instanceof ObjectEntity) === false) {
			return null;
		}

		return (string)($object->getObject()[$field] ?? '');
	}//end referenceHeldBy()

	/**
	 * The source objects whose reverse-FK field points at the losing master; none when the
	 * query fails (logged).
	 *
	 * The losing master's register is the source register when the annotation omits one
	 * (the magic-table query needs it).
	 *
	 * @param MergeRun                                                                    $run        The merge.
	 * @param array{sourceSchema: string, referenceField: string, sourceRegister: string} $descriptor The reverse-FK descriptor.
	 *
	 * @return array<int, mixed>
	 */
	private function reverseFkSources(MergeRun $run, array $descriptor): array {
		$fromUuid = $run->instruction->from;
		$filters  = $this->reverseFkFilters(run: $run, descriptor: $descriptor);

		try {
			return $this->objectService->findAll(['filters' => $filters], _rbac: true, _multitenancy: true);
		} catch (Throwable $e) {
			$this->logger->warning(
				sprintf('Reverse-FK relink could not query sources for master "%s": %s', $fromUuid, $e->getMessage())
			);
			return [];
		}
	}//end reverseFkSources()

	/**
	 * The filters that find the losing master's source objects: their schema, register and back-reference.
	 *
	 * @param MergeRun                                                                    $run        The merge.
	 * @param array{sourceSchema: string, referenceField: string, sourceRegister: string} $descriptor The reverse-FK descriptor.
	 *
	 * @return array<string, mixed> The filters.
	 */
	private function reverseFkFilters(MergeRun $run, array $descriptor): array {
		$sourceRegister = $descriptor['sourceRegister'];
		if ($sourceRegister === '') {
			$sourceRegister = (string)$run->pair->fromObject->getRegister();
		}

		$filters = [
			'schema' => $this->sourceRecordResolver->schemaQueryFilter(ref: $descriptor['sourceSchema'], register: $sourceRegister),
			$descriptor['referenceField'] => $run->instruction->from,
		];
		if ($sourceRegister !== '') {
			$filters['register'] = $sourceRegister;
		}

		return $filters;
	}//end reverseFkFilters()

	/**
	 * Persist a source object whose reverse-FK field now points at the surviving master;
	 * false when the write fails (logged).
	 *
	 * @param ObjectEntity $object The source object.
	 *
	 * @return bool
	 */
	private function saveMovedSource(ObjectEntity $object): bool {
		try {
			$this->saveInPlace(object: $object);
			return true;
		} catch (Throwable $e) {
			$this->logger->warning(
				sprintf('Reverse-FK relink could not move source "%s": %s', (string)$object->getUuid(), $e->getMessage())
			);
			return false;
		}
	}//end saveMovedSource()

	/**
	 * An object read for a merge write, as a lookup under RBAC and multitenancy; null when it is gone.
	 *
	 * @param string $uuid The object.
	 *
	 * @return ObjectEntity|null The object.
	 */
	private function findForWrite(string $uuid): ?ObjectEntity {
		return (new WriteCause())->asLookup(fn () => $this->objectService->find(id: $uuid, _rbac: true, _multitenancy: true));

	}//end findForWrite()

	/**
	 * Save an object back at its own register, schema and uuid.
	 *
	 * @param ObjectEntity $object The changed object.
	 *
	 * @return ObjectEntity The saved object.
	 */
	private function saveInPlace(ObjectEntity $object): ObjectEntity {
		return $this->objectService->saveObject(
			object: $object,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $object->getRegister(), schema: $object->getSchema()),
				uuid: $object->getUuid()
			)
		);

	}//end saveInPlace()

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
				config: $this->getSurvivorshipConfig(schema: $pair->schema),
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
		$survivorshipConfig = $this->getSurvivorshipConfig(schema: $pair->schema);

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
		$survivorshipConfig = $this->getSurvivorshipConfig(schema: $pair->schema);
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
	 * Best-effort restoration of one object's snapshot state. Unresolvable
	 * objects are skipped rather than aborting the whole reversal.
	 *
	 * @param string $uuid Object uuid to restore.
	 * @param array<string, mixed> $state Snapshot state (full pre-merge payload).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.4
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 */
	private function restoreObjectState(string $uuid, array $state): void {
		try {
			$this->writeObjectState(uuid: $uuid, state: $state);
		} catch (Throwable $e) {
			$this->logger->warning(
				sprintf('Merge reversal could not restore object "%s": %s', $uuid, $e->getMessage())
			);
		}
	}//end restoreObjectState()

	/**
	 * Write a pre-merge state back onto an object that still exists, stamped by the engine.
	 *
	 * @param string               $uuid  The object.
	 * @param array<string, mixed> $state Its pre-merge data.
	 *
	 * @return void
	 */
	private function writeObjectState(string $uuid, array $state): void {
		$entity = $this->findForWrite(uuid: $uuid);
		if ($entity === null) {
			return;
		}

		$entity->setObject($state);
		ReadOnlyStamp::run(
			uuid: (string)$entity->getUuid(),
			properties: $this->engineFields(schema: $this->loadSchema(object: $entity)),
			operation: fn (): ObjectEntity => $this->saveInPlace(object: $entity)
		);
	}//end writeObjectState()

	/**
	 * Best-effort restoration of one source-record's owner link. Unresolvable
	 * or moved records are skipped rather than aborting the reversal.
	 *
	 * @param string $sourceUuid Source-record uuid.
	 * @param mixed $link Snapshot owner reference (the prior owner uuid).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.4
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 */
	private function restoreSourceLink(string $sourceUuid, $link): void {
		try {
			$entity = (new WriteCause())->asLookup(fn () => $this->objectService->find(id: $sourceUuid, _rbac: true, _multitenancy: true));
			if ($entity === null) {
				return;
			}

			$this->logger->debug(
				sprintf('Merge reversal: source "%s" prior owner "%s" (best-effort log only).', $sourceUuid, (string)$link)
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				sprintf('Merge reversal could not resolve source record "%s": %s', $sourceUuid, $e->getMessage())
			);
		}
	}//end restoreSourceLink()

	/**
	 * Reverse-FK reversal: rewrite one moved source object's back-reference
	 * field back to its pre-merge master uuid. Best-effort — an unresolvable
	 * source or a failed write is logged and skipped rather than aborting the
	 * whole reversal.
	 *
	 * @param array{sourceUuid?: string, referenceField?: string, prior?: string} $move Recorded move.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-05-mdm-reverse-fk-source-resolution/tasks.md#3.3
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 */
	private function restoreReverseFkMove(array $move): void {
		$sourceUuid = (string)($move['sourceUuid'] ?? '');
		if ($sourceUuid === '' || (string)($move['referenceField'] ?? '') === '') {
			return;
		}

		try {
			$this->writePriorReference(sourceUuid: $sourceUuid, move: $move);
		} catch (Throwable $e) {
			$this->logger->warning(
				sprintf('Merge reversal could not restore source back-reference "%s": %s', $sourceUuid, $e->getMessage())
			);
		}
	}//end restoreReverseFkMove()

	/**
	 * Point a moved source's back-reference at its prior target again; a source that is gone is left alone.
	 *
	 * @param string               $sourceUuid The moved source.
	 * @param array<string, mixed> $move       The recorded move: referenceField and prior.
	 *
	 * @return void
	 */
	private function writePriorReference(string $sourceUuid, array $move): void {
		$entity = $this->findForWrite(uuid: $sourceUuid);
		if ($entity === null) {
			return;
		}

		$data = self::normaliseRoundTripDates(data: $entity->getObject());
		$data[(string)$move['referenceField']] = (string)($move['prior'] ?? '');
		$entity->setObject($data);
		$this->saveInPlace(object: $entity);

	}//end writePriorReference()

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
	 * Refuse a merge whose objects carry properties the caller may not read.
	 *
	 * THE FAILURE THIS CLOSES IS SILENT. `loadReadable()` reads through the
	 * rendering path, and rendering STRIPS properties field-level security says
	 * the caller may not read. So before this guard a handler without the
	 * medical domain could merge two client records and the medical field
	 * simply was not in the payload the merge worked from: no error, no
	 * warning, and a domain quietly decided by somebody who could not see it.
	 *
	 * The check therefore reads the objects UNRENDERED — row-level RBAC still
	 * applies, so an object the caller cannot open at all is still refused
	 * upstream — and compares what they actually carry against what the caller
	 * may read. The refusal names the properties and never their values.
	 *
	 * @param MergePair $pair The object that would be merged away, the one that
	 *                        would survive, and the schema both are read under.
	 *
	 * @return void
	 *
	 * @throws MergeNotFullyReadableException When either object carries an unreadable property.
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-is-refused-when-the-merger-cannot-read-everything-being-merged-req-dmd-002
	 */
	private function guardFullyReadable(MergePair $pair): void {
		$schema = $pair->schema;
		if ($schema === null || (new PropertyAuthorization())->hasAny(properties: $schema->getProperties()) === false) {
			return;
		}

		$unreadable = $this->unreadableInPair(pair: $pair, schema: $schema);
		if (count($unreadable) === 0) {
			return;
		}

		// Recorded on BOTH objects: a supervisor looking at either record has
		// to be able to see that somebody tried to merge it and was refused,
		// and an attempt recorded only on the loser is invisible from the one
		// that survived.
		$this->auditAttemptedMerge(pair: $pair, properties: $unreadable);

		throw new MergeNotFullyReadableException(
			message: sprintf('This merge touches properties you may not read: %s.', implode(', ', $unreadable)),
			properties: $unreadable
		);
	}//end guardFullyReadable()

	/**
	 * The properties either object of the pair carries that the caller may not read, sorted and unique.
	 *
	 * @param MergePair $pair   The pair.
	 * @param Schema    $schema The schema both are read under.
	 *
	 * @return array<int, string> Property names, never values.
	 */
	private function unreadableInPair(MergePair $pair, Schema $schema): array {
		$unreadable = array_merge(
			$this->unreadablePropertiesOf(object: $pair->fromObject, schema: $schema),
			$this->unreadablePropertiesOf(object: $pair->intoObject, schema: $schema)
		);

		$unreadable = array_values(array_unique($unreadable));
		sort($unreadable, SORT_STRING);

		return $unreadable;
	}//end unreadableInPair()

	/**
	 * The properties one object carries that the caller may not read.
	 *
	 * @param ObjectEntity $object The object to inspect.
	 * @param Schema $schema The schema it is read under.
	 *
	 * @return array<int, string> Property names, never values.
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-is-refused-when-the-merger-cannot-read-everything-being-merged-req-dmd-002
	 */
	private function unreadablePropertiesOf(ObjectEntity $object, Schema $schema): array {
		$raw = $this->loadUnrendered(uuid: (string)$object->getUuid());
		if ($raw === null) {
			return [];
		}

		return $this->unreadablePropertiesOfRaw(raw: $raw, schema: $schema);
	}//end unreadablePropertiesOf()

	/**
	 * The properties an unrendered object carries that the caller may not read.
	 *
	 * @param ObjectEntity $raw    The object as stored, unrendered.
	 * @param Schema       $schema The schema it is read under.
	 *
	 * @return array<int, string> Property names, never values.
	 */
	private function unreadablePropertiesOfRaw(ObjectEntity $raw, Schema $schema): array {
		$data   = $raw->getObject();
		$record = $raw->getMatchEnvelope();

		$unreadable = [];
		foreach (self::namedProperties(data: $data) as $property) {
			if ($this->propertyRbac->canReadProperty(
				property: new SchemaProperty(schema: $schema, name: $property),
				request: new PropertyAccessRequest(object: $record)
			) === false) {
				$unreadable[] = $property;
			}
		}

		return $unreadable;
	}//end unreadablePropertiesOfRaw()

	/**
	 * The non-empty string keys of a payload, in order.
	 *
	 * @param array<mixed> $data The payload.
	 *
	 * @return array<int, string> Its property names.
	 */
	private static function namedProperties(array $data): array {
		$names = [];
		foreach (array_keys($data) as $property) {
			if (is_string($property) === true && $property !== '') {
				$names[] = $property;
			}
		}

		return $names;
	}//end namedProperties()

	/**
	 * Load an object WITHOUT the rendering pass, so field-level security has
	 * not yet stripped anything from it.
	 *
	 * Row-level RBAC and tenancy still apply: this widens what is visible
	 * about an object the caller may already open, never which objects they
	 * may open.
	 *
	 * @param string $uuid Object uuid.
	 *
	 * @return ObjectEntity|null The object, or null when it cannot be read.
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-is-refused-when-the-merger-cannot-read-everything-being-merged-req-dmd-002
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 */
	private function loadUnrendered(string $uuid): ?ObjectEntity {
		try {
			return (new WriteCause())->asLookup(fn () => $this->objectService->find(
				id: $uuid,
				options: new ObjectFindOptions(render: false),
				_rbac: true,
				_multitenancy: true
			));
		} catch (Throwable $e) {
			$this->logger->warning('[MergeService] unrendered read failed: ' . $e->getMessage());
			return null;
		}
	}//end loadUnrendered()

	/**
	 * Record a refused merge on both objects' audit trails.
	 *
	 * Best-effort: the merge is refused either way, and an audit writer that
	 * is briefly unavailable must not turn a clean refusal into a 500.
	 *
	 * @param MergePair          $pair       The object that would have been merged away and the one that would have survived.
	 * @param array<int, string> $properties The properties that caused the refusal.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-is-refused-when-the-merger-cannot-read-everything-being-merged-req-dmd-002
	 */
	private function auditAttemptedMerge(MergePair $pair, array $properties): void {
		$context = [
			'from' => (string)$pair->fromObject->getUuid(),
			'into' => (string)$pair->intoObject->getUuid(),
			'refusedProperties' => $properties,
		];

		foreach ([$pair->fromObject, $pair->intoObject] as $subject) {
			$this->auditRefusalOn(subject: $subject, context: $context);
		}
	}//end auditAttemptedMerge()

	/**
	 * Record the refused merge on one object; a failing audit is logged, never thrown.
	 *
	 * @param ObjectEntity         $subject The object.
	 * @param array<string, mixed> $context Both uuids and the refused properties.
	 *
	 * @return void
	 */
	private function auditRefusalOn(ObjectEntity $subject, array $context): void {
		try {
			$this->auditTrailMapper->recordObjectEvent(
				event: new ObjectAuditEvent(
					object: $subject,
					action: self::MERGE_REFUSED_ACTION,
					context: $context
				)
			);
		} catch (Throwable $e) {
			$this->logger->warning('[MergeService] attempted-merge audit failed: ' . $e->getMessage());
		}
	}//end auditRefusalOn()

	/**
	 * Build the per-property choice a reviewer is offered.
	 *
	 * For every property either object declares a value for, it returns what
	 * each holds and what `SurvivorshipResolver` proposes. The proposal is the
	 * resolver's golden-record value where it produced one, and otherwise the
	 * surviving object's own value — which is exactly what a merge does today,
	 * so the column a reviewer sees marked "proposed" is a true description of
	 * what happens if they approve without changing anything.
	 *
	 * The merge machinery's own fields are excluded. Offering a reviewer a
	 * choice between two `attributeProvenance` blobs, or two values of the
	 * status field the merge is about to overwrite anyway, is noise that makes
	 * the real choices harder to find.
	 *
	 * @param MergePair            $pair         Both objects (their payloads as loaded), the schema
	 *                                           (its `x-openregister-survivorship` block) and the
	 *                                           `x-openregister-merge` block.
	 * @param array<string, mixed> $goldenRecord The resolver's computed record.
	 *
	 * @return array<string, array{from: mixed, into: mixed, proposed: mixed, proposedFrom: string}>
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-preview-offers-the-choice-per-property-and-execution-applies-the-choice-req-dmd-001
	 */
	private function fieldChoices(MergePair $pair, array $goldenRecord): array {
		$fromData = $pair->fromObject->getObject();
		$intoData = $pair->intoObject->getObject();

		$choices = [];
		foreach ($this->offerableProperties(pair: $pair) as $property) {
			$fromResolver       = array_key_exists($property, $goldenRecord);
			$proposed     = ($intoData[$property] ?? null);
			$proposedFrom = 'into';
			if ($fromResolver === true) {
				$proposed     = $goldenRecord[$property];
				$proposedFrom = 'resolver';
			}

			$choices[$property] = [
				'from' => ($fromData[$property] ?? null),
				'into' => ($intoData[$property] ?? null),
				'proposed' => $proposed,
				'proposedFrom' => $proposedFrom,
			];
		}

		return $choices;
	}//end fieldChoices()

	/**
	 * The payload keys of either object a reviewer is offered a choice for, sorted.
	 *
	 * @param MergePair $pair Both objects, the schema and the merge configuration.
	 *
	 * @return list<string> The offerable properties.
	 */
	private function offerableProperties(MergePair $pair): array {
		$excluded = $this->machineryFields(
			config: $pair->config,
			survivorshipConfig: $this->getSurvivorshipConfig(schema: $pair->schema)
		);

		$properties = array_unique(
			array_merge(array_keys($pair->fromObject->getObject()), array_keys($pair->intoObject->getObject()))
		);
		sort($properties, SORT_STRING);

		return array_values(
			array_filter($properties, static fn (mixed $property): bool => self::isOfferable(property: $property, excluded: $excluded))
		);

	}//end offerableProperties()

	/**
	 * Whether a reviewer is offered a choice for this payload key.
	 *
	 * @param mixed              $property The payload key.
	 * @param array<int, string> $excluded The merge machinery's own fields.
	 *
	 * @return bool True for a non-empty string key the merge does not own.
	 */
	private static function isOfferable(mixed $property, array $excluded): bool {
		return is_string($property) === true && $property !== '' && in_array($property, $excluded, true) === false;
	}//end isOfferable()

	/**
	 * The payload keys the merge owns and a reviewer is therefore not offered.
	 *
	 * @param array<string, mixed> $config The `x-openregister-merge` block.
	 * @param array<string, mixed> $survivorshipConfig The `x-openregister-survivorship` block.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-preview-offers-the-choice-per-property-and-execution-applies-the-choice-req-dmd-001
	 */
	private function machineryFields(array $config, array $survivorshipConfig): array {
		return array_values(
			array_unique(
				array_filter(
					self::machineryCandidates(config: $config, survivorshipConfig: $survivorshipConfig),
					static fn (string $field): bool => ($field !== '')
				)
			)
		);
	}//end machineryFields()

	/**
	 * Every field the engine writes, as configured; an unconfigured one is ''.
	 *
	 * @param array<string, mixed> $config             The `x-openregister-merge` block.
	 * @param array<string, mixed> $survivorshipConfig The `x-openregister-survivorship` block.
	 *
	 * @return array<int, string> The fields, possibly repeated or empty.
	 */
	private static function machineryCandidates(array $config, array $survivorshipConfig): array {
		return [
			// IDENTITY IS NOT A CHOICE, and this is not theoretical:
			// `ObjectEntity::getObject()` prepends `id => uuid` to
			// EVERY payload it returns, so without this the preview
			// asked a reviewer which record's identity should
			// survive, and every decision map that sensibly ignored
			// the question was refused as incomplete. The survivor's
			// identity is decided by which object is `into`.
			'id',
			'uuid',
			'@self',
			(string)($config['statusField'] ?? self::DEFAULT_STATUS_FIELD),
			(string)($config['sourceLinkField'] ?? ''),
			(string)($survivorshipConfig['sourceLinkField'] ?? ''),
			(string)($survivorshipConfig['goldenRecordField'] ?? 'goldenRecord'),
			(string)($survivorshipConfig['provenanceField'] ?? 'attributeProvenance'),
		];
	}//end machineryCandidates()

	/**
	 * Refuse a decision map that does not describe the preview it claims to
	 * approve.
	 *
	 * A map that names a property the preview never offered, or omits one it
	 * did, is refused with 422 naming the properties, and nothing is written.
	 * That strictness is the feature: a screen that showed a reviewer five
	 * properties and then wrote a sixth they never saw is worse than no screen
	 * at all, and the only way to know the two agreed is to insist that they
	 * describe the same set.
	 *
	 * @param array<string, array<string, mixed>> $choices  The preview's per-property offer.
	 * @param MergeDecision                       $decision The reviewer's map, author and reason.
	 *
	 * @return void
	 *
	 * @throws MergeDecisionException When the map and the preview disagree.
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-preview-offers-the-choice-per-property-and-execution-applies-the-choice-req-dmd-001
	 */
	private function refuseMismatchedDecisions(array $choices, MergeDecision $decision): void {
		self::refuseProperties(
			properties: array_values(array_diff(array_keys($decision->decisions), array_keys($choices))),
			problem: 'The decision map names properties this merge does not offer: '
		);
		self::refuseProperties(
			properties: array_values(array_diff(array_keys($choices), array_keys($decision->decisions))),
			problem: 'The decision map omits properties this merge offers: '
		);
	}//end refuseMismatchedDecisions()

	/**
	 * Refuse the decision map when it disagrees with the preview on any property, naming them sorted.
	 *
	 * @param array<int, string> $properties The properties it disagrees on.
	 * @param string             $problem    The message, up to the list of properties.
	 *
	 * @return void
	 *
	 * @throws MergeDecisionException When there is any such property.
	 */
	private static function refuseProperties(array $properties, string $problem): void {
		if (count($properties) === 0) {
			return;
		}

		sort($properties, SORT_STRING);
		throw new MergeDecisionException(
			message: $problem . implode(', ', $properties) . '.',
			properties: $properties
		);
	}//end refuseProperties()

	/**
	 * Turn a decision map that describes the preview into resolver overrides.
	 *
	 * @param array<string, array<string, mixed>> $choices  The preview's per-property offer.
	 * @param MergeDecision                       $decision The reviewer's map (property => 'from' | 'into'),
	 *                                                      recorded with its author and rationale.
	 *
	 * @return array<string, array{value: mixed, overriddenBy: string, rationale: string}> Resolver overrides.
	 *
	 * @throws MergeDecisionException When the map and the preview disagree, or a decision names neither side.
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-preview-offers-the-choice-per-property-and-execution-applies-the-choice-req-dmd-001
	 */
	private function overridesFromDecisions(array $choices, MergeDecision $decision): array {
		$this->refuseMismatchedDecisions(choices: $choices, decision: $decision);
		self::refuseUnnamedSides(decision: $decision);

		$overrides = [];
		foreach ($decision->decisions as $property => $side) {
			$overrides[(string)$property] = [
				'value' => $choices[$property][$side],
				'overriddenBy' => $decision->decidedBy,
				'rationale' => $decision->reason,
			];
		}

		return $overrides;
	}//end overridesFromDecisions()

	/**
	 * Refuse a decision map in which a property names neither "from" nor "into".
	 *
	 * @param MergeDecision $decision The reviewer's map.
	 *
	 * @return void
	 *
	 * @throws MergeDecisionException Naming every such property, sorted.
	 */
	private static function refuseUnnamedSides(MergeDecision $decision): void {
		$unnamed = array_filter($decision->decisions, static fn (mixed $side): bool => in_array($side, ['from', 'into'], true) === false);
		$invalid = array_map('strval', array_keys($unnamed));
		if ($invalid === []) {
			return;
		}

		sort($invalid, SORT_STRING);
		throw new MergeDecisionException(
			message: 'A decision must name "from" or "into"; these did not: ' . implode(', ', $invalid) . '.',
			properties: $invalid
		);

	}//end refuseUnnamedSides()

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
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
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
	 * Look up the schema referenced by an object instance.
	 *
	 * @param ObjectEntity $object Object whose schema reference to resolve.
	 *
	 * @return Schema|null Resolved schema, or null on lookup failure.
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.2
	 */
	private function loadSchema(ObjectEntity $object): ?Schema {
		$ref = $object->getSchema();
		if ($ref === null || $ref === '') {
			return null;
		}

		try {
			return $this->schemaMapper->find($ref, _multitenancy: false);
		} catch (Throwable) {
			return null;
		}
	}//end loadSchema()

	/**
	 * Read the `x-openregister-merge` configuration block.
	 *
	 * @param Schema|null $schema Schema to inspect.
	 *
	 * @return array<string, mixed> Merge config (empty array when absent — callers fall back to defaults).
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
	 */
	private function getMergeConfig(?Schema $schema): array {
		if ($schema === null) {
			return [];
		}

		$config = ($schema->getConfiguration() ?? []);
		$value = ($config['x-openregister-merge'] ?? null);
		if (is_array($value) === true) {
			return $value;
		}

		return [];
	}//end getMergeConfig()

	/**
	 * Read the `x-openregister-survivorship` configuration block.
	 *
	 * @param Schema|null $schema Schema to inspect.
	 *
	 * @return array<string, mixed> Survivorship config (empty array when absent).
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.2
	 */
	private function getSurvivorshipConfig(?Schema $schema): array {
		if ($schema === null) {
			return [];
		}

		$config = ($schema->getConfiguration() ?? []);
		$value = ($config['x-openregister-survivorship'] ?? null);
		if (is_array($value) === true) {
			return $value;
		}

		return [];
	}//end getSurvivorshipConfig()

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
