<?php

/**
 * JourneyRepeatingCommit: commit a step whose writes repeat per list item, the bundle first and each item on its own.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Form
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Form;

use OCA\OpenRegister\Exception\FormSubmitRefusedException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\IL10N;

/**
 * The commit of a step with a `forEach` write (REQ-FJR-009, REQ-FJR-010).
 *
 * The step's writes that do not repeat, the bundle among them, are committed
 * first, together and all or none, through FormSubmitService::submit(); a
 * refused bundle writes no item. Each repeating write is then committed once
 * per item of its list answer, in list order, each item all or none on its
 * own: `item.<key>` in the mapping reads the item's field, a fixed
 * `{ "$write": "<as>" }` is the id of a write of the first commit, and with
 * `targetBy` and `targets` the item goes to its own value's register and
 * schema, its `typeValue` written onto `typeProperty` (the target's, else the
 * write's). A refused item leaves the bundle and the other items in place and
 * is reported by its index.
 *
 * With a run reference (the run's draft id, else its Idempotency-Key) every
 * object is stored under a uuid derived from the journey, the step, who runs
 * it, the reference, the write's name and the item's index. A resubmit finds
 * those objects and writes only what is missing, so a corrected item does not
 * duplicate the bundle or the items written before.
 *
 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-repeated-items-may-hang-under-one-bundle-and-must-commit-and-retry-per-item-req-fjr-010
 */
final class JourneyRepeatingCommit {

	/**
	 * An item that was written now.
	 */
	public const WRITTEN = JourneyCommitOutcome::WRITTEN;

	/**
	 * An item a previous submit of this run already wrote.
	 */
	public const KEPT = JourneyCommitOutcome::KEPT;

	/**
	 * An item that was refused; nothing of it was written.
	 */
	public const REFUSED = JourneyCommitOutcome::REFUSED;

	/**
	 * Stamps writes and checks that their objects exist.
	 *
	 * @var JourneyItemStamps
	 */
	private readonly JourneyItemStamps $stamps;

	/**
	 * Reads the shape of the step's writes and builds the submissions.
	 *
	 * @var JourneyWriteShape
	 */
	private readonly JourneyWriteShape $shape;

	/**
	 * Builds the outcome of the first commit and of each item.
	 *
	 * @var JourneyCommitOutcome
	 */
	private readonly JourneyCommitOutcome $outcomes;

	/**
	 * Constructor.
	 *
	 * @param FormSubmitServiceInterface $submits Commits writes, all or none.
	 * @param ObjectOperationsInterface  $objects Finds a stamped object again.
	 * @param IL10N                      $l10n       Translates refusals.
	 * @param JourneyRepeatItemTarget    $itemTarget Picks an item's target and builds its write.
	 */
	public function __construct(
		private readonly FormSubmitServiceInterface $submits,
		ObjectOperationsInterface $objects,
		private readonly IL10N $l10n,
		private readonly JourneyRepeatItemTarget $itemTarget=new JourneyRepeatItemTarget(),
	) {
		$this->stamps   = new JourneyItemStamps(objects: $objects);
		$this->shape    = new JourneyWriteShape();
		$this->outcomes = new JourneyCommitOutcome();
	}//end __construct()

	/**
	 * Whether any of the step's writes repeats over a list answer.
	 *
	 * An instance method: the journey run asks the committer it holds.
	 *
	 * @param list<array<string, mixed>> $writes The step's writes.
	 *
	 * @return bool True when one carries a non-empty `forEach`.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	public function anyRepeats(array $writes): bool {
		foreach ($writes as $write) {
			if ($this->shape->repeats(write: $write) === true) {
				return true;
			}
		}

		return false;
	}//end anyRepeats()

	/**
	 * Commit the step: the writes that do not repeat first, then every item on its own.
	 *
	 * @param JourneyStepCommit $step What to commit: journey, step, writes, answers, submitter and run reference.
	 *
	 * @return array<string, mixed> The outcome: reference and id of the first commit, its objects,
	 *                              the items by write and index, and whether none was refused.
	 *
	 * @throws FormSubmitRefusedException 422 when a list answer is not a list of items; any refusal of the first commit.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-repeated-items-may-hang-under-one-bundle-and-must-commit-and-retry-per-item-req-fjr-010
	 */
	public function commit(JourneyStepCommit $step): array {
		[$once, $repeating] = $this->shape->partition(writes: $step->writes);

		$repeats = $this->repeatsOf(repeating: $repeating, answers: $step->answers);
		$first   = $this->commitOnce(once: $once, step: $step);
		$items   = $this->commitItems(repeats: $repeats, ids: $this->shape->idsOf(objects: $first['objects']), step: $step);

		$complete = in_array(self::REFUSED, array_column($items, 'status'), true) === false;

		return [
			'reference' => $first['reference'],
			'id' => $first['id'],
			'objects' => $first['objects'],
			'items' => $items,
			'complete' => $complete,
		];
	}//end commit()

	/**
	 * Commit the writes that do not repeat, together; a previous submit's objects are kept.
	 *
	 * @param array<string, array<string, mixed>> $once The writes by name.
	 * @param JourneyStepCommit                   $step The step; its answers without item fields are the payload.
	 *
	 * @return array{reference: string|null, id: string|null, objects: list<array<string, mixed>>} The outcome.
	 *
	 * @throws FormSubmitRefusedException Any refusal of the submit.
	 */
	private function commitOnce(array $once, JourneyStepCommit $step): array {
		if ($once === []) {
			return ['reference' => null, 'id' => null, 'objects' => []];
		}

		$uuids = $this->stampsOf(once: $once, step: $step);
		if ($this->allKept(uuids: $uuids, once: $once) === true) {
			return $this->outcomes->kept(uuids: $uuids);
		}

		$answer = $this->submits->submit(submission: $this->shape->onceSubmission(step: $step, writes: ['once' => $once, 'uuids' => $uuids]));

		return $this->outcomes->once(answer: $answer);
	}//end commitOnce()


	/**
	 * The stamped uuid of each write committed once, by name; none without a run reference.
	 *
	 * @param array<string, array<string, mixed>> $once The writes by name.
	 * @param JourneyStepCommit                   $step The step.
	 *
	 * @return array<string, string> The uuids by write name.
	 */
	private function stampsOf(array $once, JourneyStepCommit $step): array {
		$uuids = [];
		foreach (array_keys($once) as $name) {
			$uuid = $this->stamps->stamp(step: $step, key: $this->shape->keyOf(name: (string)$name));
			if ($uuid !== null) {
				$uuids[(string)$name] = $uuid;
			}
		}

		return $uuids;
	}//end stampsOf()

	/**
	 * Whether a previous submit of this run already wrote every write committed once.
	 *
	 * @param array<string, string>               $uuids The stamped uuids by write name.
	 * @param array<string, array<string, mixed>> $once  The writes by name.
	 *
	 * @return bool True when every write has a uuid and every uuid's object exists.
	 */
	private function allKept(array $uuids, array $once): bool {
		return $uuids !== [] && count($uuids) === count($once) && $this->stamps->allExist(uuids: $uuids) === true;
	}//end allKept()

	/**
	 * Commit every item of every repeating write, each on its own.
	 *
	 * @param array<string, array{write: array<string, mixed>, items: list<array>}> $repeats The repeating writes and their items, by name.
	 * @param array<string, string>                                                $ids     The first commit's ids by write name.
	 * @param JourneyStepCommit                                                    $step    The step.
	 *
	 * @return list<array<string, mixed>> The outcome of each item, with its write and index.
	 */
	private function commitItems(array $repeats, array $ids, JourneyStepCommit $step): array {
		$items = [];
		foreach ($repeats as $name => $repeat) {
			foreach (array_keys($repeat['items']) as $index) {
				$repeatItem = $this->shape->repeatItem(name: $name, repeat: $repeat, index: $index, ids: $ids);
				$items[]    = array_merge(['write' => $name, 'index' => $index], $this->commitItem(repeat: $repeatItem, step: $step));
			}
		}

		return $items;
	}//end commitItems()

	/**
	 * Commit one item, all or none on its own; a refusal is its outcome, not a throw.
	 *
	 * @param JourneyRepeatItem $repeat The repeating write, its name, the item and the first commit's ids.
	 * @param JourneyStepCommit $step   The step.
	 *
	 * @return array<string, mixed> The outcome: status, and id and reference, or code, message and findings.
	 */
	private function commitItem(JourneyRepeatItem $repeat, JourneyStepCommit $step): array {
		$name   = $repeat->name;
		$target = $this->itemTarget->targetOf(write: $repeat->write, item: $repeat->item->values);
		if ($target === null) {
			return $this->targetMissing(write: $repeat->write);
		}

		$uuid = $this->stamps->stamp(step: $step, key: $this->shape->keyOf(name: $name, index: $repeat->item->index));
		if ($this->stamps->isKept(uuid: $uuid) === true) {
			return ['status' => self::KEPT, 'id' => $uuid, 'reference' => $uuid];
		}

		$write = $this->itemTarget->itemWrite(repeat: $repeat, target: $target);

		return $this->submitItem(submission: $this->shape->itemSubmission(step: $step, item: ['repeat' => $repeat, 'write' => $write, 'uuid' => $uuid]));
	}//end commitItem()


	/**
	 * Submit one item; a refusal is its outcome, not a throw.
	 *
	 * @param FormSubmission $submission The item's submission.
	 *
	 * @return array<string, mixed> The outcome: status, and id and reference, or code, message and findings.
	 */
	private function submitItem(FormSubmission $submission): array {
		try {
			$answer = $this->submits->submit(submission: $submission);
		} catch (FormSubmitRefusedException $refused) {
			return $this->outcomes->refused(refused: $refused);
		}

		return ['status' => self::WRITTEN, 'id' => ($answer['id'] ?? null), 'reference' => ($answer['reference'] ?? null)];
	}//end submitItem()

	/**
	 * The outcome of an item whose value names no target.
	 *
	 * @param array<string, mixed> $write The repeating write.
	 *
	 * @return array<string, mixed> The refusal: status, code, message and findings.
	 */
	private function targetMissing(array $write): array {
		$message = $this->l10n->t('This item has no destination for its value.');

		return [
			'status' => self::REFUSED,
			'code' => 422,
			'message' => $message,
			'findings' => [['field' => (string)($write['targetBy'] ?? ''), 'code' => 'item-target-missing', 'message' => $message]],
		];
	}//end targetMissing()

	/**
	 * Each repeating write's items; a list answer that is not a list of items is refused before anything is written.
	 *
	 * @param array<string, array<string, mixed>> $repeating The repeating writes by name.
	 * @param array<string, mixed>                $answers   The answers.
	 *
	 * @return array<string, array{write: array<string, mixed>, items: list<array>}> Each write and its items, by name;
	 *                                                                                an absent answer has none.
	 *
	 * @throws FormSubmitRefusedException 422 naming each list answer that is not a list of items.
	 */
	private function repeatsOf(array $repeating, array $answers): array {
		$lists    = [];
		$findings = [];
		foreach ($repeating as $name => $write) {
			$field = trim((string)$write['forEach']);
			$list  = ($answers[$field] ?? []);
			if ($this->shape->isListOfItems(list: $list) === false) {
				$findings[$field] = $this->notAListFinding(field: $field);
				continue;
			}

			$lists[$name] = ['write' => $write, 'items' => $list];
		}

		$this->refuseNonLists(findings: $findings);

		return $lists;
	}//end repeatsOf()

	/**
	 * The finding for a list answer that is not a list of items.
	 *
	 * @param string $field The answer's field.
	 *
	 * @return array<string, string> The finding: field, code and message.
	 */
	private function notAListFinding(string $field): array {
		return [
			'field' => $field,
			'code' => 'not-a-list',
			'message' => $this->l10n->t('The answer %s has to be a list of items.', [$field]),
		];
	}//end notAListFinding()

	/**
	 * Refuse the step when any list answer is not a list of items.
	 *
	 * @param array<string, array<string, string>> $findings The not-a-list findings by field.
	 *
	 * @return void
	 *
	 * @throws FormSubmitRefusedException 422 naming each list answer that is not a list of items.
	 */
	private function refuseNonLists(array $findings): void {
		if ($findings !== []) {
			throw new FormSubmitRefusedException(
				message: $this->l10n->t('Some answers are not lists of items.'),
				status: 422,
				findings: array_values($findings)
			);
		}
	}//end refuseNonLists()

}//end class
