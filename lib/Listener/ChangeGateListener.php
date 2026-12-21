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
use OCA\OpenRegister\Db\AfterCommitQueue;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Event\TaskSequenceCompletedEvent;
use OCA\OpenRegister\Event\TaskSequenceRejectedEvent;
use OCA\OpenRegister\Kernel\Contracts\Core\HeldChangeCodes;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectDraftsInterface;
use OCA\OpenRegister\Listener\Support\ApprovalChainSequences;
use OCA\OpenRegister\Listener\Support\ChangeGateCaller;
use OCA\OpenRegister\Listener\Support\ChangeGateChains;
use OCA\OpenRegister\Listener\Support\ChangeGateDecision;
use OCA\OpenRegister\Listener\Support\ChangeGateFieldDiff;
use OCA\OpenRegister\Listener\Support\ChangeGateRecords;
use OCA\OpenRegister\Listener\Support\GatedWrite;
use OCA\OpenRegister\Listener\Support\HeldChange;
use OCA\OpenRegister\Listener\Support\HeldChangeDecider;
use OCA\OpenRegister\Service\Task\ChangeGateDeclaration;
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
	public const KEY_PREFIX = HeldChangeDecider::KEY_PREFIX;


	/**
	 * Reads the change gates the written object's schema declares.
	 *
	 * @var ChangeGateChains
	 */
	private readonly ChangeGateChains $chains;

	/**
	 * The fields a gated write changes.
	 *
	 * @var ChangeGateFieldDiff
	 */
	private readonly ChangeGateFieldDiff $fieldDiff;

	/**
	 * Applies or discards a decided held change, and finds the open pending changes.
	 *
	 * @var HeldChangeDecider
	 */
	private readonly HeldChangeDecider $decider;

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
		$this->drafts      = $records->drafts;
		$this->userSession = $caller->userSession;
		$this->groups      = $caller->groups;
		$this->sequences   = $decision?->sequences;
		$this->chains      = new ChangeGateChains(schemas: $records->schemas);
		$this->fieldDiff   = new ChangeGateFieldDiff();
		$this->decider     = new HeldChangeDecider(records: $records, objects: $decision?->objects);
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
			$this->report(outcome: $this->decider->approve(sequence: $event->getSequence(), decider: $event->getDecider()));
			return;
		}

		$this->report(outcome: $this->decider->reject(sequence: $event->getSequence()));

	}//end decideSequence()

	/**
	 * Log what deciding a held change reported, if anything.
	 *
	 * @param array|null $outcome The decider's outcome: level, message and context.
	 *
	 * @psalm-param array{level: 'info'|'warning', message: string, context: array<string, mixed>}|null $outcome
	 *
	 * @return void
	 */
	private function report(?array $outcome): void {
		if ($outcome === null) {
			return;
		}

		if ($outcome['level'] === 'info') {
			$this->logger->info(message: $outcome['message'], context: $outcome['context']);
			return;
		}

		if ($outcome['context'] === []) {
			$this->logger->warning(message: $outcome['message']);
			return;
		}

		$this->logger->warning(message: $outcome['message'], context: $outcome['context']);
	}//end report()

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
		$changes = $this->changesToJudge(write: $write);
		if ($changes === []) {
			return;
		}

		foreach ($this->chains->changeGatesOf(object: $write->written) as $chainKey => $spec) {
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
	private function changesToJudge(GatedWrite $write): array {
		if ($this->decider->isReleasing(uuid: (string)($write->stored ?? $write->written)->getUuid()) === true) {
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
		$event    = $write->event;
		$chainKey = $change->chainKey;
		$changes  = $change->changes;
		$base     = ($write->stored ?? self::reservedBase(written: $write->written));
		$open     = $this->decider->openPendingChange(objectUuid: (string)$base->getUuid(), chainKey: $chainKey);
		if ($open !== null) {
			self::refuseWhileOpen(change: $change, open: $open);
			return;
		}

		$template = $this->chainTemplate(object: $write->written, chainKey: $chainKey);
		if ($template === false) {
			$this->refuseMisconfigured(event: $event, chainKey: $chainKey);
			return;
		}

		$submitter = (string)$this->userSession->getUser()?->getUID();
		$key       = $this->decider->nextKey(objectUuid: (string)$base->getUuid());

		// The held write throws out of the save and its transaction rolls back;
		// the pending change and its approval tasks are written once it has.
		(new AfterCommitQueue())->afterSettle(
			function () use ($base, $key, $chainKey, $changes, $submitter, $template): void {
				$this->drafts->createDraftVersion(object: $base, key: $key, name: $chainKey, changes: $changes, actor: $submitter);
				if ($template !== null) {
					$this->startDecision(template: $template, base: $base, submitter: $submitter);
				}
			}
		);

		$event->setErrors(self::pendingAnswer(key: $key, objectUuid: (string)$base->getUuid(), chainKey: $chainKey));
		$event->stopPropagation();

	}//end hold()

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

		$schema = $this->chains->schemaOf(object: $object);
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
