<?php

/**
 * OpenRegister ChangeGateApproval
 *
 * Decides a change the change gate held: when the chain's task sequence
 * completes it applies the change through the normal save path
 * (`onApprove: applyChange`), and when it is rejected it discards it.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Db\DraftVersion;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\TaskSequence;
use OCA\OpenRegister\Event\TaskSequenceCompletedEvent;
use OCA\OpenRegister\Event\TaskSequenceRejectedEvent;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectDraftsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Task\ChangeGateDeclaration;
use Psr\Log\LoggerInterface;

/**
 * Applies an approved held change and discards a rejected one.
 *
 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-approval-applies-the-change-and-rejection-discards-it
 */
class ChangeGateApproval {

	/**
	 * The prefix of a pending change's draft key.
	 *
	 * @var string
	 */
	public const KEY_PREFIX = 'pending-';

	/**
	 * The records whose approved change is being applied right now, by uuid.
	 *
	 * Static, so the write the promotion makes passes the gate whichever
	 * instance of the listener the dispatcher hands the pre-write event to.
	 *
	 * @var array<string, true>
	 */
	private static array $releasing = [];

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface          $schemas Resolves the schema a sequence was started for.
	 * @param ObjectDraftsInterface          $drafts  Finds, merges and discards the pending changes.
	 * @param ObjectOperationsInterface|null $objects The object write path an approved change is applied through.
	 * @param LoggerInterface                $logger  Logs a discarded or refused change.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemas,
		private readonly ObjectDraftsInterface $drafts,
		private readonly ?ObjectOperationsInterface $objects,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether the approved change of this record is being applied right now, so its write passes the gate.
	 *
	 * @param string $uuid The record's uuid.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-approval-applies-the-change-and-rejection-discards-it
	 */
	public function isReleasing(string $uuid): bool {
		return isset(self::$releasing[$uuid]);
	}//end isReleasing()

	/**
	 * Apply or discard the pending change a decided approval sequence held.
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
	 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-approval-applies-the-change-and-rejection-discards-it
	 */
	public function decide(TaskSequenceCompletedEvent|TaskSequenceRejectedEvent $event): void {
		$held = $this->heldChangeOf(sequence: $event->getSequence());
		if ($held === null) {
			return;
		}

		if ($event instanceof TaskSequenceRejectedEvent) {
			$this->discardRejected(held: $held);
			return;
		}

		if (($held['spec']['onApprove'] ?? null) !== 'applyChange') {
			return;
		}

		$this->applyChange(held: $held, decider: $event->getDecider());
	}//end decide()

	/**
	 * Discard a rejected pending change; the rejecting decision stays on the task's own audit trail.
	 *
	 * @param array{schema: Schema, spec: array<string, mixed>, anchor: string, draft: DraftVersion} $held The decided change.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-approval-applies-the-change-and-rejection-discards-it
	 */
	private function discardRejected(array $held): void {
		$this->drafts->deleteDraftVersion(draft: $held['draft']);
		$this->logger->info(
			message: '[ChangeGateListener] the pending change {key} of {object} was rejected and discarded.',
			context: ['key' => (string)$held['draft']->getDraftKey(), 'object' => $held['anchor']]
		);
	}//end discardRejected()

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
	 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-approval-applies-the-change-and-rejection-discards-it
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
	 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-approval-applies-the-change-and-rejection-discards-it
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
	 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-approval-applies-the-change-and-rejection-discards-it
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
	 * The pending change of this chain still open on the object, if any.
	 *
	 * @param string $objectUuid The object.
	 * @param string $chainKey   The chain.
	 *
	 * @return DraftVersion|null The open pending change.
	 *
	 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-approval-applies-the-change-and-rejection-discards-it
	 */
	public function openPendingChange(string $objectUuid, string $chainKey): ?DraftVersion {
		foreach ($this->drafts->draftVersionsOf(objectUuid: $objectUuid) as $draft) {
			if (str_starts_with((string)$draft->getDraftKey(), self::KEY_PREFIX) === true && $draft->getName() === $chainKey) {
				return $draft;
			}
		}

		return null;
	}//end openPendingChange()
}//end class
