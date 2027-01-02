<?php

/**
 * JourneyWriteShape: what a step's writes and answers look like: which repeat, their names, and the item fields.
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

/**
 * Stateless readers of the shape of a journey step's writes and answers, used by JourneyRepeatingCommit.
 *
 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
 */
final class JourneyWriteShape {

	/**
	 * Whether a write repeats: it names a list answer in `forEach`.
	 *
	 * @param array<string, mixed> $write The write.
	 *
	 * @return bool True when `forEach` is a non-empty name.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
	 */
	public function repeats(array $write): bool {
		return is_string($write['forEach'] ?? null) === true && trim($write['forEach']) !== '';
	}//end repeats()

	/**
	 * A write's name within its step: its `as`, else `write<index>`, as FormSubmitService names it.
	 *
	 * @param array<string, mixed> $write The write.
	 * @param int                  $index Its position.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
	 */
	public function nameOf(array $write, int $index): string {
		$name = trim((string)($write['as'] ?? ''));
		if ($name === '') {
			return 'write' . $index;
		}

		return $name;
	}//end nameOf()

	/**
	 * The step's writes by name, split into those committed once and those that repeat.
	 *
	 * @param array<array-key, array<string, mixed>> $writes The step's writes.
	 *
	 * @return array{0: array<string, array<string, mixed>>, 1: array<string, array<string, mixed>>} The once and the repeating writes.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
	 */
	public function partition(array $writes): array {
		$once      = [];
		$repeating = [];
		foreach (array_values($writes) as $index => $write) {
			$name = $this->nameOf(write: $write, index: $index);
			if ($this->repeats(write: $write) === true) {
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
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
	 */
	public function idsOf(array $objects): array {
		$ids = [];
		foreach ($objects as $object) {
			$ids[(string)$object['as']] = (string)$object['id'];
		}

		return $ids;
	}//end idsOf()

	/**
	 * Whether a list answer is a list of items (each an array).
	 *
	 * @param mixed $list The answer.
	 *
	 * @return bool True for a list whose every element is an array.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
	 */
	public function isListOfItems(mixed $list): bool {
		return is_array($list) === true
			&& array_is_list($list) === true
			&& in_array(false, array_map('is_array', $list), true) === false;
	}//end isListOfItems()

	/**
	 * The answers without `item.<key>` keys: an item's fields come from the item only.
	 *
	 * @param array<string, mixed> $answers The answers.
	 *
	 * @return array<string, mixed> The answers.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
	 */
	public function withoutItemFields(array $answers): array {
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
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
	 */
	public function itemFields(array $item): array {
		$fields = [];
		foreach ($item as $key => $value) {
			$fields[JourneyDefinition::ITEM_PREFIX . (string)$key] = $value;
		}

		return $fields;
	}//end itemFields()

	/**
	 * The submission of the writes that do not repeat: the step's answers without item fields as payload.
	 *
	 * @param JourneyStepCommit $step   The step.
	 * @param array{once: array<string, array<string, mixed>>, uuids: array<string, string>} $writes The writes by
	 *        name and their stamped ids.
	 *
	 * @return FormSubmission
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
	 */
	public function onceSubmission(JourneyStepCommit $step, array $writes): FormSubmission {
		['once' => $once, 'uuids' => $uuids] = $writes;
		return new FormSubmission(
			writes: array_values($once),
			payload: $this->withoutItemFields(answers: $step->answers),
			submitter: $step->submitter,
			uuids: $uuids
		);
	}//end onceSubmission()

	/**
	 * The submission of one item: its write, the step's answers plus the item's fields, and its stamped id.
	 *
	 * @param JourneyStepCommit $step The step.
	 * @param array{repeat: JourneyRepeatItem, write: array<string, mixed>, uuid: string|null} $item The repeating
	 *        write with its name and item, the item's write aimed at its target, and its stamped id.
	 *
	 * @return FormSubmission
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
	 */
	public function itemSubmission(JourneyStepCommit $step, array $item): FormSubmission {
		['repeat' => $repeat, 'write' => $write, 'uuid' => $uuid] = $item;
		return new FormSubmission(
			writes: [$write],
			payload: array_merge($this->withoutItemFields(answers: $step->answers), $this->itemFields(item: $repeat->item->values)),
			submitter: $step->submitter,
			uuids: array_filter([$repeat->name => $uuid], static fn (?string $stamped): bool => $stamped !== null)
		);
	}//end itemSubmission()

	/**
	 * The key that stamps a write's object: its name, and the item's index for a repeated one.
	 *
	 * @param string   $name  The write's name.
	 * @param int|null $index The item's index; null for a write committed once.
	 *
	 * @return JourneyItemKey The key.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
	 */
	public function keyOf(string $name, ?int $index=null): JourneyItemKey {
		return new JourneyItemKey(name: $name, index: $index);
	}//end keyOf()

	/**
	 * One item of a repeating write with its name and the first commit's ids.
	 *
	 * @param string                                                  $name   The repeating write's name.
	 * @param array{write: array<string, mixed>, items: list<array>} $repeat The write and its items.
	 * @param int                                                     $index  The item's position in the list.
	 * @param array<string, string>                                   $ids    The first commit's ids by write name.
	 *
	 * @return JourneyRepeatItem The item.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
	 */
	public function repeatItem(string $name, array $repeat, int $index, array $ids): JourneyRepeatItem {
		return new JourneyRepeatItem(
			name: $name,
			write: $repeat['write'],
			item: new JourneyListItem(index: $index, values: $repeat['items'][$index]),
			ids: $ids
		);
	}//end repeatItem()
}//end class
