<?php

/**
 * OpenRegister ChangeGateListener
 *
 * Holds a write that touches a property an approval chain gates. The change is
 * stored as a pending change, a draft keyed `pending-<n>` beside the record,
 * and the write is stopped, so the stored record stays as it was until a second
 * person approves. A gated create is held the same way, over a reserved uuid
 * with no live object, so reads, lists and search do not see it.
 *
 * The gate is the `gate.change` form of an `x-openregister-approval-chains`
 * entry ({@see ChangeGateDeclaration}). A gate that is declared but cannot be
 * read fails closed, as a transition gate does.
 *
 * The same listener decides the held change: when the chain's sequence
 * completes it applies the change (`onApprove: applyChange`), and when it is
 * rejected it discards it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-an-approval-chain-can-hold-a-change-until-it-is-approved
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Db\DraftVersion;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\AfterCommitQueue;
use OCA\OpenRegister\Db\TaskSequence;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Event\TaskSequenceCompletedEvent;
use OCA\OpenRegister\Event\TaskSequenceRejectedEvent;
use OCA\OpenRegister\Kernel\Contracts\Core\HeldChangeCodes;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectDraftsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\NewDraft;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Listener\Support\ApprovalChainSequences;
use OCA\OpenRegister\Listener\Support\ChangeGateCaller;
use OCA\OpenRegister\Listener\Support\ChangeGateDecision;
use OCA\OpenRegister\Listener\Support\ChangeGateRecords;
use OCA\OpenRegister\Listener\Support\GatedWrite;
use OCA\OpenRegister\Listener\Support\HeldChange;
use OCA\OpenRegister\Service\Task\ChangeGateDeclaration;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IGroupManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Stores a gated write as a pending change and stops it.
 *
 * @template-implements IEventListener<ObjectCreatingEvent|ObjectUpdatingEvent>
 *
 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-an-approval-chain-can-hold-a-change-until-it-is-approved
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class ChangeGateListener implements IEventListener {

	/**
	 * The refusal code of a held write; the controller answers it with 202.
	 *
	 * @var string
	 */
	public const CODE_PENDING = HeldChangeCodes::PENDING;

	/**
	 * The refusal code of a gated write while a pending change is open.
	 *
	 * @var string
	 */
	public const CODE_OPEN = HeldChangeCodes::PENDING_OPEN;

	/**
	 * The refusal code of a change gate that is declared but cannot be read.
	 *
	 * @var string
	 */
	public const CODE_MISCONFIGURED = 'approval-chain-misconfigured';

	/**
	 * The prefix of a pending change's draft key.
	 *
	 * @var string
	 */
	public const KEY_PREFIX = 'pending-';

	/**
	 * The records whose approved change is being applied right now, by uuid.
	 *
	 * Static, so the write the promotion makes passes this gate whichever
	 * instance of the listener the dispatcher hands the pre-write event to.
	 *
	 * @var array<string, true>
	 */
	private static array $releasing = [];

	/**
	 * Resolves the written object's schema.
	 *
	 * @var SchemaMapperInterface
	 */
	private readonly SchemaMapperInterface $schemas;

	/**
	 * Stores, finds, merges and discards the pending changes (draft versions).
	 *
	 * @var ObjectDraftsInterface
	 */
	private readonly ObjectDraftsInterface $drafts;

	/**
	 * The submitter.
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * The submitter's groups, for the exemption.
	 *
	 * @var IGroupManager
	 */
	private readonly IGroupManager $groups;

	/**
	 * The chain's task sequence, started for each held change.
	 *
	 * @var ApprovalChainSequences|null
	 */
	private readonly ?ApprovalChainSequences $sequences;

	/**
	 * The object write path an approved change is applied through.
	 *
	 * @var ObjectOperationsInterface|null
	 */
	private readonly ?ObjectOperationsInterface $objects;

	/**
	 * Constructor.
	 *
	 * @param ChangeGateRecords       $records  The schema lookup and the pending-change store.
	 * @param ChangeGateCaller        $caller   The submitter and their groups.
	 * @param LoggerInterface         $logger   Logs a gate that fails closed.
	 * @param ChangeGateDecision|null $decision The chain's task sequence and the object write path, when wired.
	 */
	public function __construct(
		ChangeGateRecords $records,
		ChangeGateCaller $caller,
		private readonly LoggerInterface $logger,
		?ChangeGateDecision $decision = null,
	) {
		$this->schemas     = $records->schemas;
		$this->drafts      = $records->drafts;
		$this->userSession = $caller->userSession;
		$this->groups      = $caller->groups;
		$this->sequences   = $decision?->sequences;
		$this->objects     = $decision?->objects;
	}//end __construct()

	/**
	 * Hold a gated create or update.
	 *
	 * @param Event $event The pre-write event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-an-approval-chain-can-hold-a-change-until-it-is-approved
	 */
	#[\Override]
	public function handle(Event $event): void {
		if ($event instanceof TaskSequenceCompletedEvent || $event instanceof TaskSequenceRejectedEvent) {
			$this->decideSequence(event: $event);
			return;
		}

		$write = self::gatedWriteOf(event: $event);
		if ($write !== null) {
			$this->gateWrite(write: $write);
		}

	}//end handle()

	/**
	 * Decide the held change of a closed task sequence: a completed sequence approves it, a rejected one discards it.
	 *
	 * @param TaskSequenceCompletedEvent|TaskSequenceRejectedEvent $event The closed sequence's event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-approval-applies-the-change-and-rejection-discards-it
	 */
	private function decideSequence(TaskSequenceCompletedEvent|TaskSequenceRejectedEvent $event): void {
		if ($event instanceof TaskSequenceCompletedEvent) {
			$this->decide(sequence: $event->getSequence(), approved: true, decider: $event->getDecider());
			return;
		}

		$this->decide(sequence: $event->getSequence(), approved: false, decider: null);

	}//end decideSequence()

	/**
	 * The write a pre-write event carries, or null when the event is not a live create or update.
	 *
	 * @param Event $event The event.
	 *
	 * @return GatedWrite|null The write to judge.
	 */
	private static function gatedWriteOf(Event $event): ?GatedWrite {
		if ($event->isPropagationStopped() === true) {
			return null;
		}

		if ($event instanceof ObjectCreatingEvent) {
			return new GatedWrite(event: $event, operation: ChangeGateDeclaration::ON_CREATE, written: $event->getObject(), stored: null);
		}

		if ($event instanceof ObjectUpdatingEvent) {
			return self::updatingWriteOf(event: $event);
		}

		return null;

	}//end gatedWriteOf()

	/**
	 * The write a live update event carries, or null when it has no stored object to compare with.
	 *
	 * @param ObjectUpdatingEvent $event The update event.
	 *
	 * @return GatedWrite|null The write to judge.
	 */
	private static function updatingWriteOf(ObjectUpdatingEvent $event): ?GatedWrite {
		if ($event->getOldObject() === null) {
			return null;
		}

		return new GatedWrite(
			event: $event,
			operation: ChangeGateDeclaration::ON_UPDATE,
			written: $event->getNewObject(),
			stored: $event->getOldObject()
		);

	}//end updatingWriteOf()

	/**
	 * Judge the write against each change gate of its schema, in declared order; the first that holds it wins.
	 *
	 * @param GatedWrite $write The pre-write event, the operation and the object as written and as stored.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-an-approval-chain-can-hold-a-change-until-it-is-approved
	 */
	private function gateWrite(GatedWrite $write): void {
		$changes = self::changesToJudge(write: $write);
		if ($changes === []) {
			return;
		}

		foreach ($this->changeGatesOf(object: $write->written) as $chainKey => $spec) {
			$gate = ChangeGateDeclaration::fromChain(chain: $spec);
			if (self::isMisconfigured(gate: $gate, spec: $spec) === true) {
				$this->refuseMisconfigured(event: $write->event, chainKey: $chainKey);
				return;
			}

			$change = new HeldChange(write: $write, chainKey: (string)$chainKey, changes: $changes);
			if ($this->holds(gate: $gate, change: $change) === true) {
				$this->hold(change: $change);
				return;
			}
		}

	}//end gateWrite()

	/**
	 * The fields a write changes, or none when it is the approved change being applied.
	 *
	 * The approved change being applied is not held again by its own gate.
	 *
	 * @param GatedWrite $write The write.
	 *
	 * @return array<string, mixed> The changed fields and their new values.
	 */
	private static function changesToJudge(GatedWrite $write): array {
		if (isset(self::$releasing[(string)($write->stored ?? $write->written)->getUuid()]) === true) {
			return [];
		}

		return self::changedFields(written: $write->written, stored: $write->stored);
	}//end changesToJudge()

	/**
	 * Whether a chain entry declares a change gate it cannot run: no valid gate, or a transition as well.
	 *
	 * @param ChangeGateDeclaration|null $gate The gate read from the entry.
	 * @param array<string, mixed>       $spec The chain entry.
	 *
	 * @return bool True when the write must be refused as misconfigured.
	 */
	private static function isMisconfigured(?ChangeGateDeclaration $gate, array $spec): bool {
		return $gate === null || (string)($spec['transition'] ?? '') !== '';
	}//end isMisconfigured()

	/**
	 * Whether a gate holds this write: the operation is gated, a gated property changes, and the caller is not exempt.
	 *
	 * @param ChangeGateDeclaration $gate   The gate.
	 * @param HeldChange            $change The write, its operation and the changed fields.
	 *
	 * @return bool True when the write is held.
	 *
	 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-an-approval-chain-can-hold-a-change-until-it-is-approved
	 */
	private function holds(ChangeGateDeclaration $gate, HeldChange $change): bool {
		if ($gate->gates(operation: $change->write->operation) === false) {
			return false;
		}

		$covered = array_filter(
			array_keys($change->changes),
			static fn (string|int $property): bool => $gate->coversProperty(property: (string)$property)
		);
		if ($covered === []) {
			return false;
		}

		return $gate->isExempt(groups: $this->callerGroups()) === false;

	}//end holds()

	/**
	 * Store the write as a pending change and stop it, or refuse it while one is open.
	 *
	 * @param HeldChange $change The write, the chain whose gate holds it and the changed fields.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-approval-applies-the-change-and-rejection-discards-it
	 */
	private function hold(HeldChange $change): void {
		$write    = $change->write;
		$chainKey = $change->chainKey;
		$base     = ($write->stored ?? self::reservedBase(written: $write->written));
		$open     = $this->openPendingChange(objectUuid: (string)$base->getUuid(), chainKey: $chainKey);
		if ($open !== null) {
			self::refuseWhileOpen(change: $change, open: $open);
			return;
		}

		$template = $this->chainTemplate(object: $write->written, chainKey: $chainKey);
		if ($template === false) {
			$this->refuseMisconfigured(event: $write->event, chainKey: $chainKey);
			return;
		}

		$key = $this->nextKey(objectUuid: (string)$base->getUuid());
		$this->queuePendingChange(change: $change, base: $base, key: $key, template: $template);

		$write->event->setErrors(self::pendingAnswer(key: $key, objectUuid: (string)$base->getUuid(), chainKey: $chainKey));
		$write->event->stopPropagation();

	}//end hold()

	/**
	 * Write the pending change, and start its approval when the chain has a template, once the held write has settled.
	 *
	 * The held write throws out of the save and its transaction rolls back;
	 * the pending change and its approval tasks are written once it has.
	 *
	 * @param HeldChange        $change   The held write.
	 * @param ObjectEntity      $base     The record the change applies to.
	 * @param string            $key      The pending change's key.
	 * @param array<mixed>|null $template The chain's approval template, or null for none.
	 *
	 * @return void
	 */
	private function queuePendingChange(HeldChange $change, ObjectEntity $base, string $key, ?array $template): void {
		$chainKey  = $change->chainKey;
		$changes   = $change->changes;
		$submitter = (string)$this->userSession->getUser()?->getUID();
		(new AfterCommitQueue())->afterSettle(
			function () use ($base, $key, $chainKey, $changes, $submitter, $template): void {
				$this->drafts->createDraftVersion(object: $base, new: new NewDraft(key: $key, name: $chainKey, changes: $changes, actor: $submitter));
				if ($template !== null) {
					$this->startDecision(template: $template, base: $base, submitter: $submitter);
				}
			}
		);
	}//end queuePendingChange()

	/**
	 * Refuse a gated write while a pending change of the same chain is still open on the record (409).
	 *
	 * @param HeldChange   $change The held write and its chain.
	 * @param DraftVersion $open   The open pending change.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-approval-applies-the-change-and-rejection-discards-it
	 */
	private static function refuseWhileOpen(HeldChange $change, DraftVersion $open): void {
		$event = $change->write->event;
		$event->setErrors(
			[
				'code' => self::CODE_OPEN,
				'status' => 409,
				'message' => sprintf('A change to this record is already waiting for approval (%s).', (string)$open->getDraftKey()),
				'pendingChange' => (string)$open->getDraftKey(),
				'chain' => $change->chainKey,
			]
		);
		$event->stopPropagation();

	}//end refuseWhileOpen()

	/**
	 * The answer of a held write (202): the pending change it became, the record and the chain.
	 *
	 * @param string $key        The pending change's draft key.
	 * @param string $objectUuid The record the change waits beside.
	 * @param string $chainKey   The chain.
	 *
	 * @return array<string, mixed> The refusal the controller answers with 202.
	 */
	private static function pendingAnswer(string $key, string $objectUuid, string $chainKey): array {
		return [
			'code' => self::CODE_PENDING,
			'status' => 202,
			'message' => sprintf('This change waits for approval through chain "%s".', $chainKey),
			'pendingChange' => $key,
			'object' => $objectUuid,
			'chain' => $chainKey,
		];

	}//end pendingAnswer()

	/**
	 * The compiled task template of the chain: null when no sequence store is wired, false when the chain cannot be compiled.
	 *
	 * A chain that holds a change but cannot start its decision would leave the
	 * change waiting for nobody, so it fails closed, as a transition gate does.
	 *
	 * @param ObjectEntity $object   The written object.
	 * @param string       $chainKey The chain.
	 *
	 * @return array<string, mixed>|false|null The template, false when uncompilable, null without a sequence store.
	 *
	 * @spec openspec/changes/records-change-held-for-approval/tasks.md#3.1
	 */
	private function chainTemplate(ObjectEntity $object, string $chainKey): array|false|null {
		if ($this->sequences === null) {
			return null;
		}

		$schema = $this->schemaOf(object: $object);
		if ($schema === null) {
			return false;
		}

		return ($this->sequences->installer->compile(schema: $schema, chainKey: $chainKey) ?? false);
	}//end chainTemplate()

	/**
	 * Start the chain's task sequence for a held change, with the submitter as its requester.
	 *
	 * The requester is what separation of duties binds the decision to: the
	 * sequence's decision guard refuses the submitter's own approve (403, with
	 * the separation-of-duties reason). The sequence is anchored on the record
	 * (the reserved uuid of a held create), where the pending change waits.
	 *
	 * @param array<string, mixed> $template  The compiled chain.
	 * @param ObjectEntity         $base      The record the change waits beside.
	 * @param string               $submitter The user whose change is held.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/records-change-held-for-approval/tasks.md#3.1
	 */
	private function startDecision(array $template, ObjectEntity $base, string $submitter): void {
		if ($this->sequences === null) {
			return;
		}

		$requester = null;
		if ($submitter !== '') {
			$requester = $submitter;
		}

		$service = $this->sequences->sequenceService;
		$service->provision(
			chain: $service->chain(template: $template),
			anchor: $service->anchorOf(objectUuid: (string)$base->getUuid(), requesterId: $requester, registerId: self::registerIdOf(object: $base))
		);
	}//end startDecision()

	/**
	 * The numeric register id of a record, or null when its register is not a number.
	 *
	 * @param ObjectEntity $object The record.
	 *
	 * @return int|null The register id.
	 */
	private static function registerIdOf(ObjectEntity $object): ?int {
		$register = (string)$object->getRegister();
		if (is_numeric($register) === true) {
			return (int)$register;
		}

		return null;
	}//end registerIdOf()

	/**
	 * Fail closed on a change gate that is declared but cannot be read.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event    The pre-write event.
	 * @param string                                  $chainKey The chain.
	 *
	 * @return void
	 */
	private function refuseMisconfigured(ObjectCreatingEvent|ObjectUpdatingEvent $event, string $chainKey): void {
		$this->logger->error(
			message: '[ChangeGateListener] chain "{chain}" declares a change gate that cannot be read; the write is refused.',
			context: ['chain' => $chainKey]
		);
		$event->setErrors(
			[
				'code' => self::CODE_MISCONFIGURED,
				'message' => sprintf('Approval chain "%s" declares a change gate that is not usable.', $chainKey),
			]
		);
		$event->stopPropagation();

	}//end refuseMisconfigured()

	/**
	 * The chain entries of the object's schema that declare a change gate, keyed by chain.
	 *
	 * @param ObjectEntity $object The written object.
	 *
	 * @return array<string, array<string, mixed>> The entries.
	 */
	private function changeGatesOf(ObjectEntity $object): array {
		$gated = [];
		foreach ($this->approvalChainsOf(object: $object) as $chainKey => $spec) {
			if (self::isChangeGate(chainKey: $chainKey, spec: $spec) === true) {
				$gated[$chainKey] = $spec;
			}
		}

		return $gated;
	}//end changeGatesOf()

	/**
	 * The approval chains the object's schema declares, or none.
	 *
	 * @param ObjectEntity $object The written object.
	 *
	 * @return array<mixed, mixed> The `x-openregister-approval-chains` entries.
	 */
	private function approvalChainsOf(ObjectEntity $object): array {
		$schema = $this->schemaOf(object: $object);
		if ($schema === null) {
			return [];
		}

		$chains = (($schema->getConfiguration() ?? [])['x-openregister-approval-chains'] ?? null);
		if (is_array($chains) === false) {
			return [];
		}

		return $chains;
	}//end approvalChainsOf()

	/**
	 * Whether an approval chain entry declares a change gate.
	 *
	 * @param mixed $chainKey The chain key.
	 * @param mixed $spec     The chain entry.
	 *
	 * @return bool True for a named entry that declares a change gate.
	 *
	 * @phpstan-assert-if-true string $chainKey
	 * @phpstan-assert-if-true array<string, mixed> $spec
	 */
	private static function isChangeGate(mixed $chainKey, mixed $spec): bool {
		return is_string($chainKey) === true && is_array($spec) === true && ChangeGateDeclaration::declaredIn(chain: $spec) === true;
	}//end isChangeGate()

	/**
	 * Apply or discard the pending change a decided approval sequence held.
	 *
	 * Only a sequence of a chain that declares a change gate, anchored on a
	 * record with an open pending change of that chain, is acted on. A rejection
	 * discards the pending change; the rejecting decision and its comment stay on
	 * the task's own audit trail. An approval applies it when the chain declares
	 * `onApprove: applyChange`.
	 *
	 * @param TaskSequence $sequence The closed sequence.
	 * @param bool                  $approved Whether it completed approvingly.
	 * @param string|null           $decider  Who took the final decision.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-approval-applies-the-change-and-rejection-discards-it
	 */
	private function decide(TaskSequence $sequence, bool $approved, ?string $decider): void {
		$held = $this->heldChangeOf(sequence: $sequence);
		if ($held === null) {
			return;
		}

		if ($approved === false) {
			$this->drafts->deleteDraftVersion(draft: $held['draft']);
			$this->logger->info(
				message: '[ChangeGateListener] the pending change {key} of {object} was rejected and discarded.',
				context: ['key' => (string)$held['draft']->getDraftKey(), 'object' => $held['anchor']]
			);
			return;
		}

		if (($held['spec']['onApprove'] ?? null) !== 'applyChange') {
			return;
		}

		$this->applyChange(held: $held, decider: $decider);
	}//end decide()

	/**
	 * The schema chain, the record and the open pending change a sequence decides; null when it decides none.
	 *
	 * @param TaskSequence $sequence The closed sequence.
	 *
	 * @return array{schema: Schema, spec: array<string, mixed>, anchor: string, draft: DraftVersion}|null
	 */
	private function heldChangeOf(TaskSequence $sequence): ?array {
		if (self::isAnchored(sequence: $sequence) === false) {
			return null;
		}

		$anchor   = (string)$sequence->getAnchorObjectUuid();
		$chainKey = (string)$sequence->getChainKey();

		$gate = $this->gateChainOf(sequence: $sequence, chainKey: $chainKey);
		if ($gate === null) {
			return null;
		}

		$draft = $this->openPendingChange(objectUuid: $anchor, chainKey: $chainKey);
		if ($draft === null) {
			return null;
		}

		return ['schema' => $gate['schema'], 'spec' => $gate['spec'], 'anchor' => $anchor, 'draft' => $draft];
	}//end heldChangeOf()

	/**
	 * The schema a sequence was started for and its change-gate chain entry; null when either is gone.
	 *
	 * @param TaskSequence $sequence The closed sequence.
	 * @param string       $chainKey The sequence's chain.
	 *
	 * @return array{schema: Schema, spec: array<string, mixed>}|null
	 */
	private function gateChainOf(TaskSequence $sequence, string $chainKey): ?array {
		$schema = $this->sequenceSchema(sequence: $sequence);
		if ($schema === null) {
			return null;
		}

		$spec = self::changeGateChain(schema: $schema, chainKey: $chainKey);
		if ($spec === null) {
			return null;
		}

		return ['schema' => $schema, 'spec' => $spec];
	}//end gateChainOf()

	/**
	 * Whether a sequence names the record, the chain and the schema it decides on.
	 *
	 * @param TaskSequence $sequence The closed sequence.
	 *
	 * @return bool True when all three are set.
	 */
	private static function isAnchored(TaskSequence $sequence): bool {
		return (string)$sequence->getAnchorObjectUuid() !== '' && (string)$sequence->getChainKey() !== '' && $sequence->getSchemaId() !== null;
	}//end isAnchored()

	/**
	 * The schema a sequence was started for, or null when it no longer resolves.
	 *
	 * @param TaskSequence $sequence The sequence.
	 *
	 * @return Schema|null The schema.
	 */
	private function sequenceSchema(TaskSequence $sequence): ?Schema {
		try {
			return $this->schemas->find(id: $sequence->getSchemaId(), _rbac: false, _multitenancy: false);
		} catch (\Throwable) {
			return null;
		}
	}//end sequenceSchema()

	/**
	 * The schema's chain entry under this key when it declares a change gate, else null.
	 *
	 * @param Schema $schema   The schema.
	 * @param string $chainKey The chain.
	 *
	 * @return array<string, mixed>|null The chain entry.
	 */
	private static function changeGateChain(Schema $schema, string $chainKey): ?array {
		$spec = ((($schema->getConfiguration() ?? [])['x-openregister-approval-chains'] ?? [])[$chainKey] ?? null);
		if (is_array($spec) === false || ChangeGateDeclaration::declaredIn(chain: $spec) === false) {
			return null;
		}

		return $spec;
	}//end changeGateChain()

	/**
	 * Apply an approved pending change through the normal save path, then remove it.
	 *
	 * The save runs the full validation, so a change that no longer fits the
	 * record is refused: it is logged naming the approver and discarded, so the
	 * record is not left blocked by a change nobody can apply. The approval is
	 * the authorization of this write, so the save does not ask the approver's
	 * own rights again; this gate lets it through by the record's uuid.
	 *
	 * @param array{schema: Schema, spec: array<string, mixed>, anchor: string, draft: DraftVersion} $held    The decided change.
	 * @param string|null                                                                         $decider The approver.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-approval-applies-the-change-and-rejection-discards-it
	 */
	private function applyChange(array $held, ?string $decider): void {
		if ($this->objects === null) {
			$this->logger->warning(message: '[ChangeGateListener] an approved change cannot be applied: no object write path is wired.');
			return;
		}

		$draft  = $held['draft'];
		$anchor = $held['anchor'];
		self::$releasing[$anchor] = true;
		try {
			$this->saveApproved(held: $held, objects: $this->objects);
		} catch (\Throwable $refused) {
			$this->logger->warning(
				message: '[ChangeGateListener] the approved change {key} of {object} was refused on apply and discarded; approver {approver}: {reason}',
				context: ['key' => (string)$draft->getDraftKey(), 'object' => $anchor, 'approver' => (string)$decider, 'reason' => $refused->getMessage()]
			);
		} finally {
			unset(self::$releasing[$anchor]);
		}

		$this->drafts->deleteDraftVersion(draft: $draft);
	}//end applyChange()

	/**
	 * Save an approved pending change over its record: merged into the live record, or as a new record for a held create.
	 *
	 * @param array{schema: Schema, spec: array<string, mixed>, anchor: string, draft: DraftVersion} $held    The decided change.
	 * @param ObjectOperationsInterface                                                           $objects The object write path.
	 *
	 * @return void
	 *
	 * @throws \Throwable When the save refuses the change.
	 *
	 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-approval-applies-the-change-and-rejection-discards-it
	 */
	private function saveApproved(array $held, ObjectOperationsInterface $objects): void {
		$draft = $held['draft'];
		$live  = $this->liveRecord(uuid: $held['anchor']);
		$data  = ($draft->getDelta() ?? []);
		if ($live !== null) {
			$data = $this->drafts->mergedDraftVersion(object: $live, draft: $draft);
		}

		$register = (string)($draft->getObjectRegister() ?? $live?->getRegister() ?? '');
		$objects->saveObject(
			object: $data,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $register, schema: (string)$held['schema']->getId()),
				uuid: $held['anchor']
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end saveApproved()

	/**
	 * The stored record a pending change waits beside, or null for a held create.
	 *
	 * @param string $uuid The record's uuid.
	 *
	 * @return ObjectEntity|null
	 */
	private function liveRecord(string $uuid): ?ObjectEntity {
		try {
			return $this->objects?->find(id: $uuid, _rbac: false, _multitenancy: false);
		} catch (\Throwable) {
			return null;
		}
	}//end liveRecord()

	/**
	 * The written object's schema, or null when it names none that exists.
	 *
	 * @param ObjectEntity $object The written object.
	 *
	 * @return Schema|null
	 */
	private function schemaOf(ObjectEntity $object): ?Schema {
		$reference = $object->getSchema();
		if ($reference === null || (string)$reference === '') {
			return null;
		}

		try {
			return $this->schemas->find(id: $reference, _rbac: false, _multitenancy: false);
		} catch (DoesNotExistException) {
			return null;
		}
	}//end schemaOf()

	/**
	 * The pending change of this chain still open on the object, if any.
	 *
	 * @param string $objectUuid The object.
	 * @param string $chainKey   The chain.
	 *
	 * @return DraftVersion|null The open pending change.
	 *
	 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-approval-applies-the-change-and-rejection-discards-it
	 */
	private function openPendingChange(string $objectUuid, string $chainKey): ?DraftVersion {
		foreach ($this->drafts->draftVersionsOf(objectUuid: $objectUuid) as $draft) {
			if (str_starts_with((string)$draft->getDraftKey(), self::KEY_PREFIX) === true && $draft->getName() === $chainKey) {
				return $draft;
			}
		}

		return null;
	}//end openPendingChange()

	/**
	 * The next free pending-change key of the object: one past the highest in use.
	 *
	 * @param string $objectUuid The object.
	 *
	 * @return string The key, such as `pending-3`.
	 */
	private function nextKey(string $objectUuid): string {
		$highest = 0;
		foreach ($this->drafts->draftVersionsOf(objectUuid: $objectUuid) as $draft) {
			$key = (string)$draft->getDraftKey();
			if (preg_match('/^' . self::KEY_PREFIX . '(\d+)$/', $key, $match) === 1) {
				$highest = max($highest, (int)$match[1]);
			}
		}

		return self::KEY_PREFIX . ($highest + 1);
	}//end nextKey()

	/**
	 * The calling user's group ids; none without a user.
	 *
	 * @return array<int, string> The group ids.
	 */
	private function callerGroups(): array {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return [];
		}

		return array_values($this->groups->getUserGroupIds($user));
	}//end callerGroups()

	/**
	 * The fields a write changes against the stored object; a removed field changes to null.
	 *
	 * @param ObjectEntity      $written The object as it would be stored.
	 * @param ObjectEntity|null $stored  The stored object, null for a create.
	 *
	 * @return array<string, mixed> The changed fields and their new values.
	 */
	private static function changedFields(ObjectEntity $written, ?ObjectEntity $stored): array {
		return self::fieldDiff(new: self::dataOf(object: $written), old: self::storedDataOf(stored: $stored));
	}//end changedFields()

	/**
	 * The stored object's data, or none for a create.
	 *
	 * @param ObjectEntity|null $stored The stored object.
	 *
	 * @return array<string, mixed> The data.
	 */
	private static function storedDataOf(?ObjectEntity $stored): array {
		if ($stored === null) {
			return [];
		}

		return self::dataOf(object: $stored);
	}//end storedDataOf()

	/**
	 * The fields that differ between two data sets; a removed field changes to null.
	 *
	 * @param array<string, mixed> $new The data as written.
	 * @param array<string, mixed> $old The data as stored.
	 *
	 * @return array<string, mixed> The changed fields and their new values.
	 */
	private static function fieldDiff(array $new, array $old): array {
		$changes = [];
		foreach ($new as $field => $value) {
			if (array_key_exists($field, $old) === false || $old[$field] !== $value) {
				$changes[$field] = $value;
			}
		}

		foreach (array_keys(array_diff_key($old, $new)) as $field) {
			$changes[$field] = null;
		}

		return $changes;
	}//end fieldDiff()

	/**
	 * An object's own data, without metadata and identifiers.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return array<string, mixed> The data.
	 */
	private static function dataOf(ObjectEntity $object): array {
		$data = $object->getObject();

		$own = [];
		foreach ($data as $field => $value) {
			$field = (string)$field;
			if ($field === '' || $field[0] === '@' || in_array($field, ['id', 'uuid'], true) === true) {
				continue;
			}

			$own[$field] = $value;
		}

		return $own;
	}//end dataOf()

	/**
	 * The base of a held create: no data and no version, under the uuid the create asked for or a fresh one.
	 *
	 * @param ObjectEntity $written The object the create would store.
	 *
	 * @return ObjectEntity The base the pending change is drafted against.
	 *
	 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-a-gated-new-record-does-not-exist-until-it-is-approved
	 */
	private static function reservedBase(ObjectEntity $written): ObjectEntity {
		$uuid = (string)$written->getUuid();
		if ($uuid === '') {
			$uuid = Uuid::v4()->toRfc4122();
		}

		$base = new ObjectEntity();
		$base->setUuid($uuid);
		$base->setRegister($written->getRegister());
		$base->setSchema($written->getSchema());
		$base->setObject([]);

		return $base;
	}//end reservedBase()
}//end class
