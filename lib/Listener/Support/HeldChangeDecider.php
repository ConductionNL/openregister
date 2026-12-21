<?php

/**
 * OpenRegister held change decider
 *
 * Decides a held change when its approval sequence closes: an approval applies
 * it through the normal save path, a rejection discards it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener\Support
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

namespace OCA\OpenRegister\Listener\Support;

use OCA\OpenRegister\Db\DraftVersion;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\TaskSequence;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectDraftsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Task\ChangeGateDeclaration;

/**
 * Applies or discards the pending change a decided approval sequence held.
 *
 * Only a sequence of a chain that declares a change gate, anchored on a
 * record with an open pending change of that chain, is acted on. What the
 * change gate listener must log is returned as an outcome, so the listener
 * keeps the one logger.
 *
 * @psalm-type Outcome = array{level: 'info'|'warning', message: string, context: array<string, mixed>}
 *
 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-approval-applies-the-change-and-rejection-discards-it
 */
final class HeldChangeDecider
{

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
	 * Resolves the sequence's schema.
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
	 * Constructor.
	 *
	 * @param ChangeGateRecords              $records The schema lookup and the pending-change store.
	 * @param ObjectOperationsInterface|null $objects The object write path an approved change is applied through, when wired.
	 */
	public function __construct(
		ChangeGateRecords $records,
		private readonly ?ObjectOperationsInterface $objects,
	) {
		$this->schemas = $records->schemas;
		$this->drafts  = $records->drafts;
	}//end __construct()

	/**
	 * Whether the approved change of this record is being applied right now.
	 *
	 * @param string $uuid The record's uuid.
	 *
	 * @return bool True while its approved change is being saved.
	 *
	 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-an-approval-chain-can-hold-a-change-until-it-is-approved
	 */
	public function isReleasing(string $uuid): bool {
		return isset(self::$releasing[$uuid]) === true;
	}//end isReleasing()

	/**
	 * Discard the pending change a rejected sequence held; the rejecting decision stays on the task's own audit trail.
	 *
	 * @param TaskSequence $sequence The rejected sequence.
	 *
	 * @return array|null The outcome to log, null when the sequence decides no held change.
	 *
	 * @psalm-return Outcome|null
	 *
	 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-approval-applies-the-change-and-rejection-discards-it
	 */
	public function reject(TaskSequence $sequence): ?array {
		$held = $this->heldChangeOf(sequence: $sequence);
		if ($held === null) {
			return null;
		}

		$this->drafts->deleteDraftVersion(draft: $held['draft']);
		return [
			'level' => 'info',
			'message' => '[ChangeGateListener] the pending change {key} of {object} was rejected and discarded.',
			'context' => ['key' => (string)$held['draft']->getDraftKey(), 'object' => $held['anchor']],
		];
	}//end reject()

	/**
	 * Apply the pending change an approving sequence held, when its chain declares `onApprove: applyChange`.
	 *
	 * @param TaskSequence $sequence The completed sequence.
	 * @param string|null  $decider  Who took the final decision.
	 *
	 * @return array|null The outcome to log, null when there is nothing to log.
	 *
	 * @psalm-return Outcome|null
	 *
	 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-approval-applies-the-change-and-rejection-discards-it
	 */
	public function approve(TaskSequence $sequence, ?string $decider): ?array {
		$held = $this->heldChangeOf(sequence: $sequence);
		if ($held === null || ($held['spec']['onApprove'] ?? null) !== 'applyChange') {
			return null;
		}

		return $this->applyChange(held: $held, decider: $decider);
	}//end approve()

	/**
	 * Apply an approved pending change through the normal save path, then remove it.
	 *
	 * The save runs the full validation, so a change that no longer fits the
	 * record is refused: it is logged naming the approver and discarded, so the
	 * record is not left blocked by a change nobody can apply. The approval is
	 * the authorization of this write, so the save does not ask the approver's
	 * own rights again; the gate lets it through by the record's uuid.
	 *
	 * @param array{schema: Schema, spec: array<string, mixed>, anchor: string, draft: DraftVersion} $held    The decided change.
	 * @param string|null                                                                         $decider The approver.
	 *
	 * @return array|null The outcome to log, null when the change was applied.
	 *
	 * @psalm-return Outcome|null
	 *
	 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-approval-applies-the-change-and-rejection-discards-it
	 */
	private function applyChange(array $held, ?string $decider): ?array {
		if ($this->objects === null) {
			return [
				'level' => 'warning',
				'message' => '[ChangeGateListener] an approved change cannot be applied: no object write path is wired.',
				'context' => [],
			];
		}

		$outcome = $this->saveReleased(held: $held, decider: $decider);
		$this->drafts->deleteDraftVersion(draft: $held['draft']);
		return $outcome;
	}//end applyChange()

	/**
	 * Save the approved change while the gate lets the record's own write through.
	 *
	 * @param array{schema: Schema, spec: array<string, mixed>, anchor: string, draft: DraftVersion} $held    The decided change.
	 * @param string|null                                                                         $decider The approver.
	 *
	 * @return array|null The outcome to log when the save refused the change, null when it was saved.
	 *
	 * @psalm-return Outcome|null
	 */
	private function saveReleased(array $held, ?string $decider): ?array {
		self::$releasing[$held['anchor']] = true;
		try {
			$this->saveApproved(held: $held);
		} catch (\Throwable $refused) {
			return self::refusedOnApply(held: $held, context: ['approver' => (string)$decider, 'reason' => $refused->getMessage()]);
		} finally {
			unset(self::$releasing[$held['anchor']]);
		}

		return null;
	}//end saveReleased()

	/**
	 * The outcome of an approved change the save refused: logged naming the approver and the reason.
	 *
	 * @param array{schema: Schema, spec: array<string, mixed>, anchor: string, draft: DraftVersion} $held    The decided change.
	 * @param array{approver: string, reason: string}                                               $context The approver and the save's reason.
	 *
	 * @return array The outcome to log.
	 *
	 * @psalm-return Outcome
	 */
	private static function refusedOnApply(array $held, array $context): array {
		return [
			'level' => 'warning',
			'message' => '[ChangeGateListener] the approved change {key} of {object} was refused on apply and discarded; approver {approver}: {reason}',
			'context' => ['key' => (string)$held['draft']->getDraftKey(), 'object' => $held['anchor']] + $context,
		];
	}//end refusedOnApply()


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

		$anchor = (string)$sequence->getAnchorObjectUuid();
		$gate   = $this->gateChainOf(sequence: $sequence, chainKey: (string)$sequence->getChainKey());
		if ($gate === null) {
			return null;
		}

		$draft = $this->openPendingChange(objectUuid: $anchor, chainKey: (string)$sequence->getChainKey());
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
	 * Save an approved pending change over its record: merged into the live record, or as a new record for a held create.
	 *
	 * @param array{schema: Schema, spec: array<string, mixed>, anchor: string, draft: DraftVersion} $held The decided change.
	 *
	 * @return void
	 *
	 * @throws \Throwable When the save refuses the change.
	 *
	 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-approval-applies-the-change-and-rejection-discards-it
	 */
	private function saveApproved(array $held): void {
		$draft = $held['draft'];
		$live  = $this->liveRecord(uuid: $held['anchor']);
		$data  = $this->approvedData(draft: $draft, live: $live);

		$register = (string)($draft->getObjectRegister() ?? $live?->getRegister() ?? '');
		$target   = new ObjectFindTarget(register: $register, schema: (string)$held['schema']->getId());
		$this->objects?->saveObject(
			object: $data,
			options: new ObjectSaveOptions(target: $target, uuid: $held['anchor']),
			_rbac: false,
			_multitenancy: false
		);
	}//end saveApproved()

	/**
	 * The data an approved change saves: merged into the live record, or the change itself for a held create.
	 *
	 * @param DraftVersion      $draft The pending change.
	 * @param ObjectEntity|null $live  The live record, null for a held create.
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

	/**
	 * The next free pending-change key of the object: one past the highest in use.
	 *
	 * @param string $objectUuid The object.
	 *
	 * @return string The key, such as `pending-3`.
	 *
	 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-an-approval-chain-can-hold-a-change-until-it-is-approved
	 */
	public function nextKey(string $objectUuid): string {
		$highest = 0;
		foreach ($this->drafts->draftVersionsOf(objectUuid: $objectUuid) as $draft) {
			$key = (string)$draft->getDraftKey();
			if (preg_match('/^' . self::KEY_PREFIX . '(\d+)$/', $key, $match) === 1) {
				$highest = max($highest, (int)$match[1]);
			}
		}

		return self::KEY_PREFIX . ($highest + 1);
	}//end nextKey()
}//end class
