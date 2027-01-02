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
 * The same listener hands the decision of a held change to ChangeGateApproval: when the chain's sequence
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
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Event\TaskSequenceCompletedEvent;
use OCA\OpenRegister\Event\TaskSequenceRejectedEvent;
use OCA\OpenRegister\Kernel\Contracts\Core\HeldChangeCodes;
use OCA\OpenRegister\Listener\Support\ApprovalChainSequences;
use OCA\OpenRegister\Listener\Support\ChangeGateCaller;
use OCA\OpenRegister\Listener\Support\ChangeGateDecision;
use OCA\OpenRegister\Listener\Support\ChangeGateRecords;
use OCA\OpenRegister\Listener\Support\GatedWrite;
use OCA\OpenRegister\Listener\Support\HeldChange;
use OCA\OpenRegister\Service\Task\ChangeGateDeclaration;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IGroupManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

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
	public const KEY_PREFIX = ChangeGateApproval::KEY_PREFIX;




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
	 * The written object's schema and the change gates it declares.
	 *
	 * @var ChangeGateSchemas
	 */
	private readonly ChangeGateSchemas $gateSchemas;

	/**
	 * Stores a held change as a pending change and starts its approval.
	 *
	 * @var ChangeGatePendingStore
	 */
	private readonly ChangeGatePendingStore $pending;

	/**
	 * The fields a write changes against the stored record.
	 *
	 * @var ChangeGateFieldDiff
	 */
	private readonly ChangeGateFieldDiff $fieldDiff;

	/**
	 * Applies an approved held change and discards a rejected one.
	 *
	 * @var ChangeGateApproval
	 */
	private readonly ChangeGateApproval $approval;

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
		$this->userSession = $caller->userSession;
		$this->groups      = $caller->groups;
		$this->sequences   = $decision?->sequences;
		$this->gateSchemas = new ChangeGateSchemas(schemas: $records->schemas);
		$this->pending     = new ChangeGatePendingStore(drafts: $records->drafts, sequences: $decision?->sequences);
		$this->fieldDiff   = new ChangeGateFieldDiff();
		$this->approval    = $this->approvalFor(records: $records, decision: $decision);
	}//end __construct()

	/**
	 * The approval step that applies or discards a held change once its chain is decided.
	 *
	 * @param ChangeGateRecords       $records  The schema lookup and the pending-change store.
	 * @param ChangeGateDecision|null $decision The object write path, when wired.
	 *
	 * @return ChangeGateApproval The approval step.
	 */
	private function approvalFor(ChangeGateRecords $records, ?ChangeGateDecision $decision): ChangeGateApproval {
		return new ChangeGateApproval(
			schemas: $records->schemas,
			drafts: $records->drafts,
			objects: $decision?->objects,
			logger: $this->logger
		);

	}//end approvalFor()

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
	 * @param TaskSequenceCompletedEvent|TaskSequenceRejectedEvent $event The closed sequence's event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/approval-workflow/spec.md#requirement-approval-applies-the-change-and-rejection-discards-it
	 */
	private function decideSequence(TaskSequenceCompletedEvent|TaskSequenceRejectedEvent $event): void {
		if ($event instanceof TaskSequenceRejectedEvent) {
			$this->approval->reject(sequence: $event->getSequence());
			return;
		}

		$this->approval->approve(sequence: $event->getSequence(), decider: $event->getDecider());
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
		$changes = $this->changesToJudge(write: $write);
		if ($changes === []) {
			return;
		}

		foreach ($this->gateSchemas->changeGatesOf(object: $write->written) as $chainKey => $spec) {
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
	private function changesToJudge(GatedWrite $write): array {
		if ($this->approval->isReleasing(uuid: (string)($write->stored ?? $write->written)->getUuid()) === true) {
			return [];
		}

		return $this->fieldDiff->changedFields(written: $write->written, stored: $write->stored);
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
		$base     = ($change->write->stored ?? $this->pending->reservedBase(written: $change->write->written));
		$template = $this->templateToHold(change: $change, base: $base);
		if ($template === false) {
			return;
		}

		$pending = ['base' => $base, 'key' => $this->pending->nextKey(objectUuid: (string)$base->getUuid()), 'template' => $template];
		$this->pending->queue(
			change: $change,
			pending: $pending,
			submitter: (string)$this->userSession->getUser()?->getUID()
		);

		self::stopWithPendingAnswer(change: $change, pending: $pending);

	}//end hold()

	/**
	 * Answer the held write with its pending change and stop the event, so the write is not stored.
	 *
	 * @param HeldChange           $change  The held write and the chain whose gate holds it.
	 * @param array<string, mixed> $pending The queued pending change: its base, key and template.
	 *
	 * @return void
	 */
	private static function stopWithPendingAnswer(HeldChange $change, array $pending): void {
		$event = $change->write->event;
		$event->setErrors(self::pendingAnswer(pending: $pending, chainKey: $change->chainKey));
		$event->stopPropagation();

	}//end stopWithPendingAnswer()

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
		$open = $this->approval->openPendingChange(objectUuid: (string)$base->getUuid(), chainKey: $change->chainKey);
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

		$schema = $this->gateSchemas->schemaOf(object: $object);
		if ($schema === null) {
			return false;
		}

		return ($this->sequences->installer->compile(schema: $schema, chainKey: $chainKey) ?? false);
	}//end chainTemplate()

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
}//end class
