<?php

/**
 * OpenRegister ChangeGatePendingStore
 *
 * Stores a held change as a pending change beside its record, once the held
 * write has rolled back, and starts the chain's task sequence that decides it.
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

use OCA\OpenRegister\Db\AfterCommitQueue;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectDraftsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\NewDraft;
use OCA\OpenRegister\Listener\Support\ApprovalChainSequences;
use OCA\OpenRegister\Listener\Support\HeldChange;
use Symfony\Component\Uid\Uuid;

/**
 * The pending-change store of the change gate: the keys, the drafts and the start of their approval.
 *
 * @spec openspec/specs/approval-workflow/spec.md#requirement-approval-applies-the-change-and-rejection-discards-it
 */
class ChangeGatePendingStore {

	/**
	 * Constructor.
	 *
	 * @param ObjectDraftsInterface       $drafts    Stores and finds the pending changes (draft versions).
	 * @param ApprovalChainSequences|null $sequences The chain's task sequence, started for each held change.
	 */
	public function __construct(
		private readonly ObjectDraftsInterface $drafts,
		private readonly ?ApprovalChainSequences $sequences,
	) {
	}//end __construct()

	/**
	 * Write the pending change, and start its approval, once the held write's transaction has rolled back.
	 *
	 * The held write throws out of the save and its transaction rolls back;
	 * the pending change and its approval tasks are written once it has.
	 *
	 * @param HeldChange                                                          $change    The write, the chain and the changed fields.
	 * @param array{base: ObjectEntity, key: string, template: array<mixed>|null} $pending   The record, its key and the compiled chain.
	 * @param string                                                              $submitter The submitter's user id, empty without one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/approval-workflow/spec.md#requirement-approval-applies-the-change-and-rejection-discards-it
	 */
	public function queue(HeldChange $change, array $pending, string $submitter): void {
		$draft     = new NewDraft(key: $pending['key'], name: $change->chainKey, changes: $change->changes, actor: $submitter);
		(new AfterCommitQueue())->afterSettle(
			function () use ($pending, $draft, $submitter): void {
				$this->drafts->createDraftVersion(object: $pending['base'], new: $draft);
				if ($pending['template'] !== null) {
					$this->startDecision(pending: $pending, submitter: $submitter);
				}
			}
		);
	}//end queue()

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

		$requester = $this->requesterOf(submitter: $submitter);
		$base      = $pending['base'];
		$service   = $this->sequences->sequenceService;
		$service->provision(
			chain: $service->chain(template: $pending['template']),
			anchor: $service->anchorOf(objectUuid: (string)$base->getUuid(), requesterId: $requester)
				->inRegister(registerId: $this->registerIdOf(object: $base))
		);
	}//end startDecision()

	/**
	 * The requester of a decision: the submitter, or null when nobody submitted it.
	 *
	 * @param string $submitter The submitting user id, or an empty string.
	 *
	 * @return string|null The requester.
	 */
	private function requesterOf(string $submitter): ?string {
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
	private function registerIdOf(ObjectEntity $object): ?int {
		$register = (string)$object->getRegister();
		if (is_numeric($register) === true) {
			return (int)$register;
		}

		return null;
	}//end registerIdOf()

	/**
	 * The next free pending-change key of the object: one past the highest in use.
	 *
	 * @param string $objectUuid The object.
	 *
	 * @return string The key, such as `pending-3`.
	 *
	 * @spec openspec/specs/approval-workflow/spec.md#requirement-approval-applies-the-change-and-rejection-discards-it
	 */
	public function nextKey(string $objectUuid): string {
		$highest = 0;
		foreach ($this->drafts->draftVersionsOf(objectUuid: $objectUuid) as $draft) {
			$key = (string)$draft->getDraftKey();
			if (preg_match('/^' . ChangeGateApproval::KEY_PREFIX . '(\d+)$/', $key, $match) === 1) {
				$highest = max($highest, (int)$match[1]);
			}
		}

		return ChangeGateApproval::KEY_PREFIX . ($highest + 1);
	}//end nextKey()

	/**
	 * The base of a held create: no data and no version, under the uuid the create asked for or a fresh one.
	 *
	 * @param ObjectEntity $written The object the create would store.
	 *
	 * @return ObjectEntity The base the pending change is drafted against.
	 *
	 * @spec openspec/specs/approval-workflow/spec.md#requirement-a-gated-new-record-does-not-exist-until-it-is-approved
	 */
	public function reservedBase(ObjectEntity $written): ObjectEntity {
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
