<?php

/**
 * The fields of a task the people working it may change after creation.
 *
 * Title, description, due date and priority, validated as on creation: the
 * title may not be emptied, the due date is an ISO date (or null) that may
 * not lie after the expiry, the priority lands on the one scale. Nothing is
 * applied unless every field is valid.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-s-own-fields-can-be-edited-by-the-people-working-it
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task;

use DateTime;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Exception\TaskValidationException;
use Throwable;

/**
 * Validates and applies an edit of a task's own fields.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) TaskPriority is the one normaliser
 * every caller uses, as in TaskBuilder.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-s-own-fields-can-be-edited-by-the-people-working-it
 */
class TaskEdit {

	/**
	 * The fields an edit may change.
	 *
	 * @var array<int, string>
	 */
	public const FIELDS = ['title', 'description', 'dueAt', 'priority', 'metadata'];

	/**
	 * The metadata keys the flow sets and the engine enforces, which an edit may not touch.
	 *
	 * `outcomes` limits the completion outcomes, `form` and `upload` what a
	 * completion is checked against, `completeVia` the channels it may come
	 * through, `consumedAt`/`consumedBy` the one-time consumption guard and
	 * `cycle` the portal round. Letting the people working a task rewrite them
	 * would let them do what the flow did not allow.
	 *
	 * @var array<int, string>
	 */
	public const ENGINE_METADATA_KEYS = ['outcomes', 'form', 'upload', 'completeVia', 'consumedAt', 'consumedBy', 'cycle'];

	/**
	 * Apply an edit to a task.
	 *
	 * @param Task $task The task to change.
	 * @param array<string, mixed> $changes The new values by field.
	 *
	 * @return array<int, string> The fields that changed.
	 *
	 * @throws TaskValidationException When a field is unknown or invalid.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-s-own-fields-can-be-edited-by-the-people-working-it
	 */
	public function apply(Task $task, array $changes): array {
		$next = $this->validated(task: $task, changes: $changes);

		$changed = [];
		foreach ($next as $field => $value) {
			if ($this->same(current: $task->{'get' . ucfirst($field)}(), next: $value) === true) {
				continue;
			}

			$task->{'set' . ucfirst($field)}($value);
			$changed[] = $field;
		}

		return $changed;
	}//end apply()

	/**
	 * Apply an annotation: merge metadata keys into a task that may be terminal.
	 *
	 * Only metadata is touched, with the same merge and the same refusal of the
	 * engine's own keys as an edit; a key set to null is removed.
	 *
	 * @param Task                 $task     The task to annotate.
	 * @param array<string, mixed> $metadata The metadata keys to set or remove.
	 *
	 * @return array<int, string> The metadata keys that changed, sorted.
	 *
	 * @throws TaskValidationException When the annotation is empty or not a map, or names an engine key.
	 *
	 * @spec openspec/changes/task-annotate/specs/flow-tasks/spec.md
	 */
	public function annotate(Task $task, array $metadata): array {
		if ($metadata === []) {
			throw new TaskValidationException(message: 'An annotation sets or removes at least one metadata key.');
		}

		$current = ($task->getMetadata() ?? []);
		$next    = self::mergedMetadata(current: $current, changes: $metadata);
		$changed = self::changedKeys(current: $current, next: ($next ?? []));
		if ($changed !== []) {
			$task->setMetadata($next);
		}

		return $changed;
	}//end annotate()

	/**
	 * The metadata keys whose presence or value differs between two maps, sorted.
	 *
	 * @param array<string, mixed> $current The metadata before.
	 * @param array<string, mixed> $next    The metadata after.
	 *
	 * @return array<int, string> The changed keys.
	 */
	private static function changedKeys(array $current, array $next): array {
		$keys    = array_unique(array_merge(array_keys($current), array_keys($next)));
		$differs = static fn (int|string $key): bool => array_key_exists($key, $current) !== array_key_exists($key, $next)
			|| ($current[$key] ?? null) !== ($next[$key] ?? null);
		$changed = array_map('strval', array_values(array_filter($keys, $differs)));
		sort($changed);

		return $changed;
	}//end changedKeys()

	/**
	 * The new values, every one valid, or a refusal.
	 *
	 * Fields are checked in a fixed order, title, description, priority,
	 * dueAt and metadata, whatever order the edit lists them in, so the first refusal is
	 * always the same one.
	 *
	 * @param Task $task The task, for its expiry.
	 * @param array<string, mixed> $changes The new values by field.
	 *
	 * @return array<string, mixed> The values to set by field.
	 *
	 * @throws TaskValidationException When a field is unknown or invalid.
	 */
	private function validated(Task $task, array $changes): array {
		self::refuseUnknownFields(changes: $changes);

		$validators = [
			'title' => fn (mixed $value): string => $this->title(value: $value),
			'description' => fn (mixed $value): ?string => $this->text(value: $value),
			'priority' => static fn (mixed $value): string => TaskPriority::normalise(value: $value),
			'dueAt' => fn (mixed $value): ?DateTime => $this->dueAt(task: $task, value: $value),
			'metadata' => static fn (mixed $value): ?array => self::mergedMetadata(current: $task->getMetadata(), changes: $value),
		];
		$next       = [];
		foreach (array_intersect_key($validators, $changes) as $field => $validate) {
			$next[$field] = $validate($changes[$field]);
		}

		return $next;
	}//end validated()

	/**
	 * Refuse an empty edit, or one naming a field an edit may not change.
	 *
	 * @param array<string, mixed> $changes The new values by field.
	 *
	 * @return void
	 *
	 * @throws TaskValidationException When the edit is empty or names an unknown field.
	 */
	private static function refuseUnknownFields(array $changes): void {
		$unknown = array_diff(array_keys($changes), self::FIELDS);
		if ($changes !== [] && $unknown === []) {
			return;
		}

		$refused = 'nothing to change';
		if ($unknown !== []) {
			$refused = implode(', ', $unknown);
		}

		throw new TaskValidationException(
			message: sprintf('An edit changes one or more of %s; refused: %s.', implode(', ', self::FIELDS), $refused)
		);
	}//end refuseUnknownFields()

	/**
	 * The task's metadata with the edit's keys merged in.
	 *
	 * Each key the edit names is set; a key set to null is removed. Keys the
	 * edit does not name are kept, so a consuming app can record one fact
	 * without reading and rewriting the others.
	 *
	 * @param array<string, mixed>|null $current The task's current metadata.
	 * @param mixed                     $changes The keys to set, by name.
	 *
	 * @return array<string, mixed>|null The merged metadata, or null when no key is left.
	 *
	 * @throws TaskValidationException When the edit is not a map of keys, or names a key the engine enforces.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-s-own-fields-can-be-edited-by-the-people-working-it
	 */
	private static function mergedMetadata(?array $current, mixed $changes): ?array {
		$merged = self::appliedChanges(merged: ($current ?? []), changes: self::metadataChanges(changes: $changes));
		if ($merged === []) {
			return null;
		}

		return $merged;
	}//end mergedMetadata()

	/**
	 * Set or remove each named key in place, so a key keeps its position and
	 * an unchanged value compares equal (array_merge would renumber numeric keys).
	 *
	 * @param array<string, mixed> $merged  The metadata to change.
	 * @param array<string, mixed> $changes The keys to set, or null to remove.
	 *
	 * @return array<string, mixed> The changed metadata.
	 */
	private static function appliedChanges(array $merged, array $changes): array {
		foreach ($changes as $key => $value) {
			if ($value === null) {
				unset($merged[$key]);
				continue;
			}

			$merged[$key] = $value;
		}

		return $merged;
	}//end appliedChanges()

	/**
	 * The edit's metadata keys, once they are a map that leaves the engine's own keys alone.
	 *
	 * @param mixed $changes The keys to set, by name.
	 *
	 * @return array<string, mixed> The keys to set or, when null, remove.
	 *
	 * @throws TaskValidationException When the edit is not a map of keys, or names a key the engine enforces.
	 */
	private static function metadataChanges(mixed $changes): array {
		if (is_array($changes) === false || ($changes !== [] && array_is_list($changes) === true)) {
			throw new TaskValidationException(message: "Field 'metadata' must be a map of keys to values.");
		}

		$reserved = array_intersect(array_map('strval', array_keys($changes)), self::ENGINE_METADATA_KEYS);
		if ($reserved !== []) {
			throw new TaskValidationException(
				message: sprintf("Field 'metadata' may not change the engine's own keys; refused: %s.", implode(', ', $reserved))
			);
		}

		return $changes;
	}//end metadataChanges()

	/**
	 * A new title: trimmed text that may not be emptied.
	 *
	 * @param mixed $value The incoming value.
	 *
	 * @return string The title.
	 *
	 * @throws TaskValidationException When the value is not text or is blank.
	 */
	private function title(mixed $value): string {
		$title = $this->text(value: $value);
		if ($title === null) {
			throw new TaskValidationException(message: "Field 'title' may not be emptied.");
		}

		return $title;
	}//end title()

	/**
	 * A due date: an ISO date or null, not after the task's expiry.
	 *
	 * @param Task $task The task, for its expiry.
	 * @param mixed $value The incoming value.
	 *
	 * @return DateTime|null The date, or null to clear it.
	 *
	 * @throws TaskValidationException When it does not parse or lies after the expiry.
	 */
	private function dueAt(Task $task, mixed $value): ?DateTime {
		if ($value === null || $value === '') {
			return null;
		}

		$due = self::isoDate(value: $value);
		if ($due === null) {
			throw new TaskValidationException(message: "Field 'dueAt' does not parse as a date.");
		}

		self::refuseAfterExpiry(due: $due, expiresAt: $task->getExpiresAt());

		return $due;
	}//end dueAt()

	/**
	 * The date a string starting with an ISO `YYYY-MM-DD` spells, or null.
	 *
	 * @param mixed $value The incoming value.
	 *
	 * @return DateTime|null The date.
	 */
	private static function isoDate(mixed $value): ?DateTime {
		if (is_string($value) === false || preg_match('/^\d{4}-\d{2}-\d{2}/', $value) !== 1) {
			return null;
		}

		try {
			$date = new DateTime($value);
		} catch (Throwable) {
			$date = null;
		}

		return $date;
	}//end isoDate()

	/**
	 * Refuse a due date after the task's expiry: a task that dies before it is due.
	 *
	 * @param DateTime      $due       The due date.
	 * @param DateTime|null $expiresAt The task's expiry, or null.
	 *
	 * @return void
	 *
	 * @throws TaskValidationException When the due date lies after the expiry.
	 */
	private static function refuseAfterExpiry(DateTime $due, ?DateTime $expiresAt): void {
		if ($expiresAt === null || $expiresAt >= $due) {
			return;
		}

		throw new TaskValidationException(
			message: sprintf(
				"dueAt '%s' lies after expiresAt '%s': a task that dies before it is due is a configuration error.",
				$due->format('c'),
				$expiresAt->format('c')
			)
		);
	}//end refuseAfterExpiry()

	/**
	 * Trimmed text, or null for absent or blank.
	 *
	 * @param mixed $value The incoming value.
	 *
	 * @return string|null The text.
	 *
	 * @throws TaskValidationException When the value is not text.
	 */
	private function text(mixed $value): ?string {
		if ($value === null) {
			return null;
		}

		if (is_scalar($value) === false) {
			throw new TaskValidationException(message: 'A text field takes text.');
		}

		$text = trim((string)$value);
		if ($text !== '') {
			return $text;
		}

		return null;
	}//end text()

	/**
	 * Whether a field keeps its value.
	 *
	 * @param mixed $current The stored value.
	 * @param mixed $next The new value.
	 *
	 * @return boolean True when unchanged.
	 */
	private function same(mixed $current, mixed $next): bool {
		if ($current instanceof DateTime && $next instanceof DateTime) {
			return $current->format('c') === $next->format('c');
		}

		return $current === $next;
	}//end same()
}//end class
