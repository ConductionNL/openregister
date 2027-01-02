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
 * @spec openspec/specs/approval-workflow/spec.md#requirement-an-approval-chain-can-hold-a-change-until-it-is-approved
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
use OCA\OpenRegister\Listener\Support\HeldChangeAudit;
use OCA\OpenRegister\Listener\Support\HeldChangeFacts;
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
 * @spec openspec/specs/approval-workflow/spec.md#requirement-an-approval-chain-can-hold-a-change-until-it-is-approved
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
	 * Records each held change and its rejection on the record's audit trail.
	 *
	 * @var HeldChangeAudit|null
	 */
	private readonly ?HeldChangeAudit $audit;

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
		$this->audit       = $decision?->audit;
	}//end __construct()

	/**
	 * Hold a gated create or update.
	 *
	 * @param Event $event The pre-write event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/approval-workflow/spec.md#requirement-an-approval-chain-can-hold-a-change-until-it-is-approved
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
	 * Only a sequence of a chain that declares a change gate, anchored on a
	 * record with an open pending change of that chain, is acted on. A rejection
	 * discards the pending change; the rejecting decision and its comment stay on
	 * the task's own audit trail. An approval applies it when the chain declares
	 * `onApprove: applyChange`, on behalf of the sequence's final decider.
	 *
	 * @param TaskSequenceCompletedEvent|TaskSequenceRejectedEvent $event The closed sequence's event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/approval-workflow/spec.md#requirement-approval-applies-the-change-and-rejection-discards-it
	 */
	private function decideSequence(TaskSequenceCompletedEvent|TaskSequenceRejectedEvent $event): void {
		$held = $this->heldChangeOf(sequence: $event->getSequence());
		if ($held === null) {
			return;
		}

		if ($event instanceof TaskSequenceRejectedEvent) {
			$this->discardRejected(held: $held, event: $event);
			return;
		}

		if (($held['spec']['onApprove'] ?? null) !== 'applyChange') {
			return;
		}

		$this->applyChange(held: $held, decider: $event->getDecider());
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
	 * @spec openspec/specs/approval-workflow/spec.md#requirement-an-approval-chain-can-hold-a-change-until-it-is-approved
	 */
	private function gateWrite(GatedWrite $write): void {
		$changes = self::changesToJudge(write: $write);
		if ($changes === []) {
			return;
		}

		foreach ($this->changeGatesOf(object: $write->written) as $chainKey => $spec) {
			$change = new HeldChange(write: $write, chainKey: (string)$chainKey, changes: $changes);
			if ($this->stoppedByGate(change: $change, spec: $spec) === true) {
				return;
			}
		}

	}//end gateWrite()

	/**
	 * Judge the write against one change gate: refuse it when the gate is misconfigured, hold it when the gate holds it.
	 *
	 * @param HeldChange           $change The write, the chain and the changed fields.
	 * @param array<string, mixed> $spec   The chain entry that declares the gate.
	 *
	 * @return bool True when this gate refused or held the write, so no later gate is asked.
	 *
	 * @spec openspec/specs/approval-workflow/spec.md#requirement-an-approval-chain-can-hold-a-change-until-it-is-approved
	 */
	private function stoppedByGate(HeldChange $change, array $spec): bool {
		$gate = ChangeGateDeclaration::fromChain(chain: $spec);
		if (self::isMisconfigured(gate: $gate, spec: $spec) === true) {
			$this->refuseMisconfigured(event: $change->write->event, chainKey: $change->chainKey);
			return true;
		}

		if ($this->holds(gate: $gate, change: $change) === false) {
			return false;
		}

		$this->hold(change: $change);
		return true;
	}//end stoppedByGate()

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
	 * @spec openspec/specs/approval-workflow/spec.md#requirement-an-approval-chain-can-hold-a-change-until-it-is-approved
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
	 * @spec openspec/specs/approval-workflow/spec.md#requirement-approval-applies-the-change-and-rejection-discards-it
	 */
	private function hold(HeldChange $change): void {
		$base     = ($change->write->stored ?? self::reservedBase(written: $change->write->written));
		$template = $this->templateToHold(change: $change, base: $base);
		if ($template === false) {
			return;
		}

		$pending = ['base' => $base, 'key' => $this->nextKey(objectUuid: (string)$base->getUuid()), 'template' => $template];
		$this->queuePending(change: $change, pending: $pending);
		$this->auditHeld(base: $base, chainKey: $change->chainKey, draftKey: (string)$pending['key']);

		$event = $change->write->event;
		$event->setErrors(self::pendingAnswer(pending: $pending, chainKey: $change->chainKey));
		$event->stopPropagation();

	}//end hold()

	/**
	 * The compiled chain a held change starts, or false once the write was refused.
	 *
	 * It is refused while a pending change of the chain is open (409), and when the chain cannot compile.
	 *
	 * @param HeldChange   $change The write, the chain and the changed fields.
	 * @param ObjectEntity $base   The record the change would wait beside.
	 *
	 * @return array<string, mixed>|false|null The template, false when refused, null without a sequence store.
	 *
	 * @spec openspec/specs/approval-workflow/spec.md#requirement-approval-applies-the-change-and-rejection-discards-it
	 */
	private function templateToHold(HeldChange $change, ObjectEntity $base): array|false|null {
		$open = $this->openPendingChange(objectUuid: (string)$base->getUuid(), chainKey: $change->chainKey);
		if ($open !== null) {
			self::refuseWhileOpen(change: $change, open: $open);
			return false;
		}

		$template = $this->chainTemplate(object: $change->write->written, chainKey: $change->chainKey);
		if ($template === false) {
			$this->refuseMisconfigured(event: $change->write->event, chainKey: $change->chainKey);
		}

		return $template;
	}//end templateToHold()

	/**
	 * Write the pending change, and start its approval, once the held write's transaction has rolled back.
	 *
	 * The held write throws out of the save and its transaction rolls back;
	 * the pending change and its approval tasks are written once it has.
	 *
	 * @param HeldChange                                                          $change  The write, the chain and the changed fields.
	 * @param array{base: ObjectEntity, key: string, template: array<mixed>|null} $pending The record, its key and the compiled chain.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/approval-workflow/spec.md#requirement-approval-applies-the-change-and-rejection-discards-it
	 */
	private function queuePending(HeldChange $change, array $pending): void {
		$submitter = (string)$this->userSession->getUser()?->getUID();
		$draft     = new NewDraft(key: $pending['key'], name: $change->chainKey, changes: $change->changes, actor: $submitter);
		(new AfterCommitQueue())->afterSettle(
			function () use ($pending, $draft, $submitter): void {
				$this->drafts->createDraftVersion(object: $pending['base'], new: $draft);
				if ($pending['template'] !== null) {
					$this->startDecision(pending: $pending, submitter: $submitter);
				}
			}
		);
	}//end queuePending()

	/**
	 * Refuse a gated write while a pending change of the same chain is still open on the record (409).
	 *
	 * @param HeldChange   $change The held write and its chain.
	 * @param DraftVersion $open   The open pending change.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/approval-workflow/spec.md#requirement-approval-applies-the-change-and-rejection-discards-it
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
	 * @param array{base: ObjectEntity, key: string} $pending  The pending change: the record it waits beside and its draft key.
	 * @param string                                 $chainKey The chain.
	 *
	 * @return array<string, mixed> The refusal the controller answers with 202.
	 */
	private static function pendingAnswer(array $pending, string $chainKey): array {
		return [
			'code' => self::CODE_PENDING,
			'status' => 202,
			'message' => sprintf('This change waits for approval through chain "%s".', $chainKey),
			'pendingChange' => $pending['key'],
			'object' => (string)$pending['base']->getUuid(),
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
	 * @spec openspec/specs/approval-workflow/spec.md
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
	 * @param array{base: ObjectEntity, template: array<string, mixed>} $pending   The pending change: the record it waits beside and the compiled chain.
	 * @param string                                                    $submitter The user whose change is held.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/approval-workflow/spec.md
	 */
	private function startDecision(array $pending, string $submitter): void {
		if ($this->sequences === null) {
			return;
		}

		$base    = $pending['base'];
		$service = $this->sequences->sequenceService;
		$service->provision(
			chain: $service->chain(template: $pending['template']),
			anchor: $service->anchorOf(objectUuid: (string)$base->getUuid(), requesterId: self::requesterOf(submitter: $submitter))
				->inRegister(registerId: self::registerIdOf(object: $base))
		);
	}//end startDecision()

	/**
	 * The sequence's requester: the submitter, or null when the change has no named submitter.
	 *
	 * @param string $submitter The user whose change is held, or empty.
	 *
	 * @return string|null The requester.
	 */
	private static function requesterOf(string $submitter): ?string {
		if ($submitter === '') {
			return null;
		}

		return $submitter;
	}//end requesterOf()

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
	 * Discard a rejected pending change; the rejecting decision stays on the task's own audit trail.
	 *
	 * @param array{schema: Schema, spec: array<string, mixed>, anchor: string, draft: DraftVersion} $held  The decided change.
	 * @param TaskSequenceRejectedEvent                                                              $event The rejection.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/approval-workflow/spec.md#requirement-approval-applies-the-change-and-rejection-discards-it
	 */
	private function discardRejected(array $held, TaskSequenceRejectedEvent $event): void {
		$this->auditRejection(held: $held, event: $event);
		$this->drafts->deleteDraftVersion(draft: $held['draft']);
		$this->logger->info(
			message: '[ChangeGateListener] the pending change {key} of {object} was rejected and discarded.',
			context: ['key' => (string)$held['draft']->getDraftKey(), 'object' => $held['anchor']]
		);
	}//end discardRejected()

	/**
	 * Put a held change on the record's own audit trail.
	 *
	 * @param ObjectEntity $base     The record the change waits beside.
	 * @param string       $chainKey The chain that holds it.
	 * @param string       $draftKey The key of the pending change.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/approval-workflow/spec.md#requirement-a-gated-new-record-does-not-exist-until-it-is-approved
	 */
	private function auditHeld(ObjectEntity $base, string $chainKey, string $draftKey): void {
		$actor = (string)$this->userSession->getUser()?->getUID();
		$facts = new HeldChangeFacts(chainKey: $chainKey, draftKey: $draftKey, actor: $actor);
		$this->audit?->held(record: self::auditStub(record: $base), facts: $facts);
	}//end auditHeld()

	/**
	 * A stub of a record carrying only its identity, so an audit entry never lists the record's fields as changed.
	 *
	 * @param ObjectEntity $record The record.
	 *
	 * @return ObjectEntity The stub.
	 *
	 * @spec openspec/specs/approval-workflow/spec.md#requirement-a-gated-new-record-does-not-exist-until-it-is-approved
	 */
	private static function auditStub(ObjectEntity $record): ObjectEntity {
		$stub = new ObjectEntity();
		$stub->setUuid((string)$record->getUuid());
		$stub->setRegister($record->getRegister());
		$stub->setSchema($record->getSchema());
		$stub->setObject([]);

		return $stub;
	}//end auditStub()

	/**
	 * Put the rejection and its reason on the record's own audit trail.
	 *
	 * @param array{schema: Schema, spec: array<string, mixed>, anchor: string, draft: DraftVersion} $held  The decided change.
	 * @param TaskSequenceRejectedEvent                                                              $event The rejection.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/approval-workflow/spec.md#requirement-a-gated-new-record-does-not-exist-until-it-is-approved
	 */
	private function auditRejection(array $held, TaskSequenceRejectedEvent $event): void {
		if ($this->audit === null) {
			return;
		}

		$draft  = $held['draft'];
		$record = new ObjectEntity();
		$record->setUuid($held['anchor']);
		$record->setRegister((string)$draft->getObjectRegister());
		$record->setSchema((string)$draft->getObjectSchema());

		$task = $event->getTask();
		$this->audit->rejected(
			record: $record,
			facts: new HeldChangeFacts(
				chainKey: (string)$draft->getName(),
				draftKey: (string)$draft->getDraftKey(),
				actor: $task->getCompletedBy(),
				reason: $task->getComment()
			)
		);
	}//end auditRejection()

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

		$gate = $this->gateChainOf(sequence: $sequence, chainKey: (string)$sequence->getChainKey());
		if ($gate === null) {
			return null;
		}

		$anchor = (string)$sequence->getAnchorObjectUuid();
		$draft  = $this->openPendingChange(objectUuid: $anchor, chainKey: (string)$sequence->getChainKey());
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
	 * @spec openspec/specs/approval-workflow/spec.md#requirement-approval-applies-the-change-and-rejection-discards-it
	 */
	private function applyChange(array $held, ?string $decider): void {
		if ($this->objects === null) {
			$this->logger->warning(message: '[ChangeGateListener] an approved change cannot be applied: no object write path is wired.');
			return;
		}

		$this->releaseApproved(held: $held, decider: $decider);
		$this->drafts->deleteDraftVersion(draft: $held['draft']);
	}//end applyChange()

	/**
	 * Save an approved change past its own gate; a save that refuses it is logged naming the approver.
	 *
	 * @param array{schema: Schema, spec: array<string, mixed>, anchor: string, draft: DraftVersion} $held    The decided change.
	 * @param string|null                                                                         $decider The approver.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/approval-workflow/spec.md#requirement-approval-applies-the-change-and-rejection-discards-it
	 */
	private function releaseApproved(array $held, ?string $decider): void {
		$anchor = $held['anchor'];
		self::$releasing[$anchor] = true;
		try {
			$this->saveApproved(held: $held, objects: $this->objects);
		} catch (\Throwable $refused) {
			$this->logger->warning(
				message: '[ChangeGateListener] the approved change {key} of {object} was refused on apply and discarded; approver {approver}: {reason}',
				context: ['key' => (string)$held['draft']->getDraftKey(), 'object' => $anchor, 'approver' => (string)$decider, 'reason' => $refused->getMessage()]
			);
		} finally {
			unset(self::$releasing[$anchor]);
		}
	}//end releaseApproved()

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
	 * @spec openspec/specs/approval-workflow/spec.md#requirement-approval-applies-the-change-and-rejection-discards-it
	 */
	private function saveApproved(array $held, ObjectOperationsInterface $objects): void {
		$draft    = $held['draft'];
		$live     = $this->liveRecord(uuid: $held['anchor']);
		$register = (string)($draft->getObjectRegister() ?? $live?->getRegister() ?? '');
		$objects->saveObject(
			object: $this->approvedData(draft: $draft, live: $live),
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $register, schema: (string)$held['schema']->getId()),
				uuid: $held['anchor']
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end saveApproved()

	/**
	 * The data an approved change saves: merged into the live record, or its own delta for a held create.
	 *
	 * @param DraftVersion      $draft The pending change.
	 * @param ObjectEntity|null $live  The live record, or null for a held create.
	 *
	 * @return array<string, mixed> The data to save.
	 */
	private function approvedData(DraftVersion $draft, ?ObjectEntity $live): array {
		if ($live === null) {
			return ($draft->getDelta() ?? []);
		}

		return $this->drafts->mergedDraftVersion(object: $live, draft: $draft);
	}//end approvedData()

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
	 * @spec openspec/specs/approval-workflow/spec.md#requirement-approval-applies-the-change-and-rejection-discards-it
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
	 * @spec openspec/specs/approval-workflow/spec.md#requirement-a-gated-new-record-does-not-exist-until-it-is-approved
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
