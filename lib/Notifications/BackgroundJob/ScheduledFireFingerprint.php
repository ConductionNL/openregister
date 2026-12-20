<?php

/**
 * OpenRegister ScheduledFireFingerprint
 *
 * The dedup side of a scheduled notification: which object fields a rule
 * watches, and the fingerprint of their values, so a rule re-fires only
 * when a watched value changed. Split out of ScheduledNotificationJob.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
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

namespace OCA\OpenRegister\Notifications\BackgroundJob;

use OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterGrammar;

/**
 * Watched fields and value fingerprint of a scheduled notification rule.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final class ScheduledFireFingerprint {

	/**
	 * Resolve the ordered list of object fields to fingerprint for dedup.
	 *
	 * Precedence:
	 *  1. Explicit `trigger.dedupeFields` (array of strings) — used verbatim.
	 *  2. Otherwise the set of `field` keys in `trigger.filter` whose value is
	 *     an operator object using a date operator (`withinNext`, `olderThan`)
	 *     — i.e. the values whose change should re-arm the notification.
	 *  3. Otherwise empty — produces a constant fingerprint so a triggered
	 *     rule fires exactly once per object until pruned (fire-once).
	 *
	 * @param array<string, mixed> $trigger Trigger configuration block.
	 *
	 * @return array<int, string> Sorted, distinct field names.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-scheduled-rules-must-deduplicate-dispatch-per-object-and-re-arm-on-watched-field-change
	 */
	public function watchedFields(array $trigger): array {
		$explicit = $this->sortedUnique(fields: $this->explicitDedupeFields(trigger: $trigger));
		if ($explicit !== []) {
			return $explicit;
		}

		return $this->sortedUnique(fields: $this->windowFilterFields(trigger: $trigger));
	}//end watchedFields()

	/**
	 * The non-empty string entries of the trigger's `dedupeFields`.
	 *
	 * @param array<string, mixed> $trigger Scheduled trigger
	 *
	 * @return string[]
	 */
	private function explicitDedupeFields(array $trigger): array {
		$explicit = ($trigger['dedupeFields'] ?? null);
		if (is_array($explicit) === false) {
			return [];
		}

		return array_values(array_filter($explicit, static fn ($field): bool => is_string($field) === true && $field !== ''));
	}//end explicitDedupeFields()

	/**
	 * The filter fields that use a time-window operator (`withinNext`, `olderThan`).
	 *
	 * The operator set is `ScheduledFilterGrammar::DURATION_OPERATORS`, so the
	 * grammar stays enumerated in one place.
	 *
	 * @param array<string, mixed> $trigger Scheduled trigger
	 *
	 * @return string[]
	 */
	private function windowFilterFields(array $trigger): array {
		$fields = [];
		foreach ((array)($trigger['filter'] ?? []) as $field => $spec) {
			if ($this->isWindowFilter(field: $field, spec: $spec) === true) {
				$fields[] = $field;
			}
		}

		return $fields;
	}//end windowFilterFields()

	/**
	 * Whether one filter entry names a field and uses a time-window operator.
	 *
	 * @param int|string $field The filter's key.
	 * @param mixed      $spec  The filter's condition.
	 *
	 * @return bool True when it does.
	 */
	private function isWindowFilter(int|string $field, mixed $spec): bool {
		return is_string($field) === true && $field !== '' && is_array($spec) === true
			&& in_array((string)($spec['operator'] ?? ''), ScheduledFilterGrammar::DURATION_OPERATORS, true) === true;
	}//end isWindowFilter()

	/**
	 * The fields, deduplicated and sorted.
	 *
	 * @param string[] $fields Field names
	 *
	 * @return string[]
	 */
	private function sortedUnique(array $fields): array {
		$fields = array_values(array_unique($fields));
		sort($fields);
		return $fields;
	}//end sortedUnique()

	/**
	 * SHA-1 fingerprint of the watched field values on this object.
	 *
	 * Empty watched-field list yields a stable constant fingerprint so a
	 * triggered rule fires exactly once per object until state is pruned.
	 * Missing fields are encoded as `null` so adding a value re-arms the
	 * rule.
	 *
	 * @param array<string, mixed> $objectData Decoded object payload.
	 * @param array<int, string> $watchedFields Sorted field names.
	 *
	 * @return string Hex SHA-1 string.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-scheduled-rules-must-deduplicate-dispatch-per-object-and-re-arm-on-watched-field-change
	 */
	public function fingerprint(array $objectData, array $watchedFields): string {
		if ($watchedFields === []) {
			// NOSEMGREP: php.lang.security.weak-crypto.weak-crypto -- The hash only fingerprints content to detect a change, not a security value.
			return sha1('constant');
		}

		$payload = [];
		foreach ($watchedFields as $field) {
			$payload[$field] = ($objectData[$field] ?? null);
		}

		$encoded = json_encode($payload, (JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
		if ($encoded === false) {
			// JSON encode failure (resource etc.) — fall back to var_export.
			$encoded = var_export($payload, true);
		}

		// NOSEMGREP: php.lang.security.weak-crypto.weak-crypto -- The hash only fingerprints content to detect a change, not a security value.
		return sha1($encoded);
	}//end fingerprint()
}//end class
