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
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\IL10N;
use Throwable;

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
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-repeated-items-may-hang-under-one-bundle-and-must-commit-and-retry-per-item-req-fjr-010
 */
final class JourneyRepeatingCommit {

	/**
	 * An item that was written now.
	 */
	public const WRITTEN = 'written';

	/**
	 * An item a previous submit of this run already wrote.
	 */
	public const KEPT = 'kept';

	/**
	 * An item that was refused; nothing of it was written.
	 */
	public const REFUSED = 'refused';

	/**
	 * The keys of a write that steer the repetition and are not part of one item's write.
	 *
	 * @var list<string>
	 */
	private const REPEAT_KEYS = ['forEach', 'targetBy', 'targets', 'typeProperty', 'bundle'];

	/**
	 * Constructor.
	 *
	 * @param FormSubmitServiceInterface $submits Commits writes, all or none.
	 * @param ObjectOperationsInterface  $objects Finds a stamped object again.
	 * @param IL10N                      $l10n    Translates refusals.
	 */
	public function __construct(
		private readonly FormSubmitServiceInterface $submits,
		private readonly ObjectOperationsInterface $objects,
		private readonly IL10N $l10n,
	) {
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
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	public function anyRepeats(array $writes): bool {
		foreach ($writes as $write) {
			if (self::repeats(write: $write) === true) {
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
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-repeated-items-may-hang-under-one-bundle-and-must-commit-and-retry-per-item-req-fjr-010
	 */
	public function commit(JourneyStepCommit $step): array {
		[$once, $repeating] = self::partition(writes: $step->writes);

		$lists   = $this->listsOf(repeating: $repeating, answers: $step->answers);
		$first   = $this->commitOnce(once: $once, step: $step);
		$items   = $this->commitItems(repeating: $repeating, lists: $lists, ids: self::idsOf(objects: $first['objects']), step: $step);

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
	 * The step's writes by name, split into those committed once and those that repeat.
	 *
	 * @param array<array-key, array<string, mixed>> $writes The step's writes.
	 *
	 * @return array{0: array<string, array<string, mixed>>, 1: array<string, array<string, mixed>>} The once and the repeating writes.
	 */
	private static function partition(array $writes): array {
		$once      = [];
		$repeating = [];
		foreach (array_values($writes) as $index => $write) {
			$name = self::nameOf(write: $write, index: $index);
			if (self::repeats(write: $write) === true) {
				$repeating[$name] = $write;
				continue;
			}

			$once[$name] = $write;
		}

		return [$once, $repeating];
	}//end partition()

	/**
	 * The first commit's object ids by write name.
	 *
	 * @param list<array<string, mixed>> $objects The first commit's objects.
	 *
	 * @return array<string, string> The ids by `as`.
	 */
	private static function idsOf(array $objects): array {
		$ids = [];
		foreach ($objects as $object) {
			$ids[(string)$object['as']] = (string)$object['id'];
		}

		return $ids;
	}//end idsOf()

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
			return self::keptOutcome(uuids: $uuids);
		}

		$answer = $this->submits->submit(
			submission: new FormSubmission(
				writes: array_values($once),
				payload: self::withoutItemFields(answers: $step->answers),
				submitter: $step->submitter,
				uuids: $uuids
			)
		);

		return self::onceOutcome(answer: $answer);
	}//end commitOnce()

	/**
	 * The outcome of the first commit from its submit's answer.
	 *
	 * @param array<string, mixed> $answer The submit's answer.
	 *
	 * @return array{reference: string|null, id: string|null, objects: list<array<string, mixed>>} The outcome.
	 */
	private static function onceOutcome(array $answer): array {
		return [
			'reference' => ($answer['reference'] ?? null),
			'id' => ($answer['id'] ?? null),
			'objects' => array_values((array)($answer['objects'] ?? [])),
		];
	}//end onceOutcome()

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
			$uuid = $this->stamp(step: $step, name: (string)$name, index: null);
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
		return $uuids !== [] && count($uuids) === count($once) && $this->allExist(uuids: $uuids) === true;
	}//end allKept()

	/**
	 * The first commit's outcome when every one of its objects was kept.
	 *
	 * @param array<string, string> $uuids The uuids by write name.
	 *
	 * @return array{reference: string|null, id: string|null, objects: list<array<string, mixed>>} The outcome.
	 */
	private static function keptOutcome(array $uuids): array {
		$objects = [];
		foreach ($uuids as $name => $uuid) {
			$objects[] = ['as' => $name, 'id' => $uuid, 'reference' => $uuid, 'status' => self::KEPT];
		}

		return ['reference' => $objects[0]['reference'], 'id' => $objects[0]['id'], 'objects' => $objects];
	}//end keptOutcome()

	/**
	 * Commit every item of every repeating write, each on its own.
	 *
	 * @param array<string, array<string, mixed>>          $repeating The repeating writes by name.
	 * @param array<string, list<array<string, mixed>>>    $lists     The items by write name.
	 * @param array<string, string>                        $ids       The first commit's ids by write name.
	 * @param JourneyStepCommit                            $step      The step.
	 *
	 * @return list<array<string, mixed>> The outcome of each item, with its write and index.
	 */
	private function commitItems(array $repeating, array $lists, array $ids, JourneyStepCommit $step): array {
		$items = [];
		foreach ($repeating as $name => $write) {
			foreach ($lists[$name] as $index => $item) {
				$repeat  = new JourneyRepeatItem(name: $name, write: $write, item: new JourneyListItem(index: $index, values: $item), ids: $ids);
				$items[] = array_merge(['write' => $name, 'index' => $index], $this->commitItem(repeat: $repeat, step: $step));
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
		$target = $this->targetOf(write: $repeat->write, item: $repeat->item->values);
		if ($target === null) {
			return $this->targetMissing(write: $repeat->write);
		}

		$uuid = $this->stamp(step: $step, name: $name, index: $repeat->item->index);
		if ($this->isKept(uuid: $uuid) === true) {
			return ['status' => self::KEPT, 'id' => $uuid, 'reference' => $uuid];
		}

		$submission = new FormSubmission(
			writes: [self::itemWrite(repeat: $repeat, target: $target)],
			payload: array_merge(self::withoutItemFields(answers: $step->answers), self::itemFields(item: $repeat->item->values)),
			submitter: $step->submitter,
			uuids: array_filter([$name => $uuid], static fn (?string $stamped): bool => $stamped !== null)
		);

		return $this->submitItem(submission: $submission);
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
			return self::refusedOutcome(refused: $refused);
		}

		return ['status' => self::WRITTEN, 'id' => ($answer['id'] ?? null), 'reference' => ($answer['reference'] ?? null)];
	}//end submitItem()

	/**
	 * The outcome of an item its submit refused.
	 *
	 * @param FormSubmitRefusedException $refused The refusal.
	 *
	 * @return array<string, mixed> The refusal: status, code, message and findings.
	 */
	private static function refusedOutcome(FormSubmitRefusedException $refused): array {
		return [
			'status' => self::REFUSED,
			'code' => $refused->getStatus(),
			'message' => $refused->getMessage(),
			'findings' => $refused->getFindings(),
		];
	}//end refusedOutcome()

	/**
	 * Whether a previous submit of this run already wrote the object stamped with this uuid.
	 *
	 * @param string|null $uuid The stamped uuid, or null without a run reference.
	 *
	 * @return bool True when the object exists.
	 */
	private function isKept(?string $uuid): bool {
		return $uuid !== null && $this->exists(uuid: $uuid) === true;
	}//end isKept()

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
	 * One item's write: the target's destination, the bundle's ids and the type value fixed in.
	 *
	 * @param JourneyRepeatItem    $repeat The repeating write, its name and the first commit's ids.
	 * @param array<string, mixed> $target The item's target `{ register, schema, typeValue?, typeProperty? }`.
	 *
	 * @return array<string, mixed> The write `{ register, schema, mapping, as }`.
	 */
	private static function itemWrite(JourneyRepeatItem $repeat, array $target): array {
		$out = array_diff_key($repeat->write, array_flip(self::REPEAT_KEYS));
		$out['register'] = $target['register'];
		$out['schema']   = $target['schema'];
		$out['mapping']  = self::itemMapping(repeat: $repeat, target: $target);
		$out['as']       = $repeat->name;

		return $out;
	}//end itemWrite()

	/**
	 * One item's mapping: the write's mapping with the bundle's ids and the type value fixed in.
	 *
	 * @param JourneyRepeatItem    $repeat The repeating write and the first commit's ids.
	 * @param array<string, mixed> $target The item's target.
	 *
	 * @return array<string, mixed> The mapping.
	 */
	private static function itemMapping(JourneyRepeatItem $repeat, array $target): array {
		$write   = $repeat->write;
		$mapping = (array)($write['mapping'] ?? []);
		$fixed   = array_replace(
			self::withBundleIds(fixed: (array)($mapping['fixed'] ?? []), ids: $repeat->ids),
			self::typeValueOf(write: $write, target: $target)
		);

		if ($fixed !== []) {
			$mapping['fixed'] = $fixed;
		}

		return $mapping;
	}//end itemMapping()

	/**
	 * The target's type value to fix in, keyed by its type property; empty when the
	 * target or write names no type property or the target no type value.
	 *
	 * @param array<string, mixed> $write  The repeating write.
	 * @param array<string, mixed> $target The item's target.
	 *
	 * @return array<string, string> The type property mapped to the type value, or nothing.
	 */
	private static function typeValueOf(array $write, array $target): array {
		$typeProperty = trim((string)($target['typeProperty'] ?? ($write['typeProperty'] ?? '')));
		$typeValue    = (string)($target['typeValue'] ?? '');
		if ($typeProperty === '' || $typeValue === '') {
			return [];
		}

		return [$typeProperty => $typeValue];
	}//end typeValueOf()

	/**
	 * The fixed values with each `{ "$write": "<as>" }` that names a write of the first commit replaced by its id.
	 *
	 * @param array<string, mixed>  $fixed The write's fixed values.
	 * @param array<string, string> $ids   The first commit's ids by write name.
	 *
	 * @return array<string, mixed> The fixed values; a reference to another write is left as written.
	 */
	private static function withBundleIds(array $fixed, array $ids): array {
		foreach ($fixed as $property => $value) {
			$reference = self::writeReference(value: $value);
			if ($reference !== null && isset($ids[$reference]) === true) {
				$fixed[$property] = $ids[$reference];
			}
		}

		return $fixed;
	}//end withBundleIds()

	/**
	 * The write name a fixed value `{ "$write": "<as>" }` refers to, or null for any other value.
	 *
	 * @param mixed $value The fixed value.
	 *
	 * @return string|null The write's name.
	 */
	private static function writeReference(mixed $value): ?string {
		if (is_array($value) === false || count($value) !== 1) {
			return null;
		}

		$reference = ($value['$write'] ?? null);
		if (is_string($reference) === false) {
			return null;
		}

		return $reference;
	}//end writeReference()

	/**
	 * The item's destination: its `targetBy` value's target, else the write's own; null when its value has none.
	 *
	 * @param array<string, mixed> $write The repeating write.
	 * @param array<string, mixed> $item  The item.
	 *
	 * @return array<string, mixed>|null The target.
	 */
	private function targetOf(array $write, array $item): ?array {
		$targets = ($write['targets'] ?? null);
		if (is_array($targets) === false || $targets === []) {
			return ['register' => ($write['register'] ?? null), 'schema' => ($write['schema'] ?? null)];
		}

		$target = self::targetFor(targets: $targets, value: ($item[(string)($write['targetBy'] ?? '')] ?? null));
		if (self::isUsableTarget(target: $target) === false) {
			return null;
		}

		return $target;
	}//end targetOf()

	/**
	 * Whether a declared target is one an item can be written to: a target with a schema.
	 *
	 * @param mixed $target The target as declared, or null.
	 *
	 * @return bool True for an array with a non-blank schema.
	 */
	private static function isUsableTarget(mixed $target): bool {
		return is_array($target) === true && trim((string)($target['schema'] ?? '')) !== '';
	}//end isUsableTarget()

	/**
	 * The target a scalar `targetBy` value names; null for a value that is not scalar.
	 *
	 * @param array<array-key, mixed> $targets The write's targets by value.
	 * @param mixed                   $value   The item's `targetBy` value.
	 *
	 * @return mixed The target as declared, or null.
	 */
	private static function targetFor(array $targets, mixed $value): mixed {
		if (is_scalar($value) === false) {
			return null;
		}

		return ($targets[(string)$value] ?? null);
	}//end targetFor()

	/**
	 * Each repeating write's items; a list answer that is not a list of items is refused before anything is written.
	 *
	 * @param array<string, array<string, mixed>> $repeating The repeating writes by name.
	 * @param array<string, mixed>                $answers   The answers.
	 *
	 * @return array<string, list<array<string, mixed>>> The items by write name; an absent answer has none.
	 *
	 * @throws FormSubmitRefusedException 422 naming each list answer that is not a list of items.
	 */
	private function listsOf(array $repeating, array $answers): array {
		$lists    = [];
		$findings = [];
		foreach ($repeating as $name => $write) {
			$field = trim((string)$write['forEach']);
			$list  = ($answers[$field] ?? []);
			if (self::isListOfItems(list: $list) === false) {
				$findings[$field] = $this->notAListFinding(field: $field);
				continue;
			}

			$lists[$name] = $list;
		}

		$this->refuseNonLists(findings: $findings);

		return $lists;
	}//end listsOf()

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

	/**
	 * Whether a list answer is a list of items (each an array).
	 *
	 * @param mixed $list The answer.
	 *
	 * @return bool True for a list whose every element is an array.
	 */
	private static function isListOfItems(mixed $list): bool {
		return is_array($list) === true
			&& array_is_list($list) === true
			&& in_array(false, array_map('is_array', $list), true) === false;
	}//end isListOfItems()

	/**
	 * The uuid an object of this run is stamped with, or null without a run reference.
	 *
	 * @param JourneyStepCommit $step  The step, its submitter and run reference.
	 * @param string            $name  The write's name.
	 * @param int|null          $index The item's index; null for a write that does not repeat.
	 *
	 * @return string|null The uuid.
	 */
	private function stamp(JourneyStepCommit $step, string $name, ?int $index): ?string {
		if ($step->reference === null) {
			return null;
		}

		$item = 'once';
		if ($index !== null) {
			$item = (string)$index;
		}

		$hex = hash(
			'sha256',
			implode("\n", ['journey-item', $step->journeyId, $step->stepId, self::identityOf(submitter: $step->submitter), $step->reference, $name, $item])
		);

		return self::uuidV8(hex: $hex);
	}//end stamp()

	/**
	 * An RFC 9562 version 8 (custom), variant 10 uuid from a hex digest.
	 *
	 * @param string $hex A hex digest of at least 32 characters.
	 *
	 * @return string The uuid.
	 */
	private static function uuidV8(string $hex): string {
		$hex[12] = '8';
		$hex[16] = dechex((hexdec($hex[16]) & 0x3) | 0x8);

		return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20, 12);
	}//end uuidV8()

	/**
	 * Who runs it, as the stamp reads it: the user, the asserted owner, or anonymous.
	 *
	 * @param FormSubmitter $submitter The submitter.
	 *
	 * @return string The identity.
	 */
	private static function identityOf(FormSubmitter $submitter): string {
		if ($submitter->subject !== null) {
			return 'user:' . $submitter->subject->getUID();
		}

		if ($submitter->owner !== null) {
			return 'owner:' . $submitter->owner->value();
		}

		return 'anonymous';
	}//end identityOf()

	/**
	 * Whether every one of these objects exists.
	 *
	 * @param array<string, string> $uuids The uuids.
	 *
	 * @return bool True when all are found.
	 */
	private function allExist(array $uuids): bool {
		foreach ($uuids as $uuid) {
			if ($this->exists(uuid: $uuid) === false) {
				return false;
			}
		}

		return true;
	}//end allExist()

	/**
	 * Whether an object with this uuid exists.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return bool True when found.
	 */
	private function exists(string $uuid): bool {
		try {
			return $this->objects->find(id: $uuid, options: new ObjectFindOptions(audit: false), _rbac: false, _multitenancy: false) !== null;
		} catch (Throwable) {
			return false;
		}
	}//end exists()

	/**
	 * Whether a write repeats: it names a list answer in `forEach`.
	 *
	 * @param array<string, mixed> $write The write.
	 *
	 * @return bool True when `forEach` is a non-empty name.
	 */
	private static function repeats(array $write): bool {
		return is_string($write['forEach'] ?? null) === true && trim($write['forEach']) !== '';
	}//end repeats()

	/**
	 * A write's name within its step: its `as`, else `write<index>`, as FormSubmitService names it.
	 *
	 * @param array<string, mixed> $write The write.
	 * @param int                  $index Its position.
	 *
	 * @return string The name.
	 */
	private static function nameOf(array $write, int $index): string {
		$name = trim((string)($write['as'] ?? ''));
		if ($name === '') {
			return 'write' . $index;
		}

		return $name;
	}//end nameOf()

	/**
	 * The answers without `item.<key>` keys: an item's fields come from the item only.
	 *
	 * @param array<string, mixed> $answers The answers.
	 *
	 * @return array<string, mixed> The answers.
	 */
	private static function withoutItemFields(array $answers): array {
		return array_filter(
			$answers,
			static fn (string|int $name): bool => str_starts_with((string)$name, JourneyDefinition::ITEM_PREFIX) === false,
			ARRAY_FILTER_USE_KEY
		);
	}//end withoutItemFields()

	/**
	 * An item's fields as `item.<key>` answers.
	 *
	 * @param array<string, mixed> $item The item.
	 *
	 * @return array<string, mixed> The answers.
	 */
	private static function itemFields(array $item): array {
		$fields = [];
		foreach ($item as $key => $value) {
			$fields[JourneyDefinition::ITEM_PREFIX . (string)$key] = $value;
		}

		return $fields;
	}//end itemFields()
}//end class
