<?php

/**
 * OpenRegister ReportDifferenceKeys
 *
 * The key values a `difference` section compares, and the keys made from them.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/report-difference-section/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

/**
 * Turns field values into key values and key values into keys.
 *
 * A scalar is its text, a related object is its id, a list is each of its entries;
 * an empty value has none.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @spec openspec/changes/report-difference-section/specs/rapportage-bi-export/spec.md
 */
final class ReportDifferenceKeys {

	/**
	 * The key of one member, or null when one of its values is empty.
	 *
	 * @param array<int, string|null> $parts The member's key values.
	 *
	 * @return string|null The key; null matches nothing.
	 *
	 * @spec openspec/changes/report-difference-section/specs/rapportage-bi-export/spec.md
	 */
	public function memberKey(array $parts): ?string {
		if (in_array(needle: null, haystack: $parts, strict: true) === true) {
			return null;
		}

		return $this->key(parts: $parts);
	}//end memberKey()

	/**
	 * Every combination of one value per key field, as a key.
	 *
	 * @param array<int, array<int, string>> $parts The values per key field.
	 *
	 * @return array<int, string> The keys.
	 *
	 * @spec openspec/changes/report-difference-section/specs/rapportage-bi-export/spec.md
	 */
	public function combined(array $parts): array {
		$combinations = [[]];
		foreach ($parts as $values) {
			$combinations = $this->extended(members: $combinations, values: $values);
		}

		return array_map(fn (array $combination): string => $this->key(parts: $combination), $combinations);
	}//end combined()

	/**
	 * Every member extended by each value of the next field.
	 *
	 * @param array<int, array<int, string|null>> $members The members so far.
	 * @param array<int, string|null>             $values  The next field's values.
	 *
	 * @return array<int, array<int, string|null>> The extended members.
	 *
	 * @spec openspec/changes/report-difference-section/specs/rapportage-bi-export/spec.md
	 */
	public function extended(array $members, array $values): array {
		$next = [];
		foreach ($members as $member) {
			foreach ($values as $value) {
				$next[] = array_merge($member, [$value]);
			}
		}

		return $next;
	}//end extended()

	/**
	 * The value of a field that is not expanded, as one key value.
	 *
	 * @param mixed $value The field value.
	 *
	 * @return array<int, string|null> One value; null when it is empty or a list.
	 *
	 * @spec openspec/changes/report-difference-section/specs/rapportage-bi-export/spec.md
	 */
	public function single(mixed $value): array {
		return [$this->scalarOrRelation(value: $value)];
	}//end single()

	/**
	 * The values of a field: each entry of a list, or the value itself.
	 *
	 * @param mixed $value The field value.
	 *
	 * @return array<int, string> The distinct non-empty values.
	 *
	 * @spec openspec/changes/report-difference-section/specs/rapportage-bi-export/spec.md
	 */
	public function values(mixed $value): array {
		$entries = [$value];
		if (is_array($value) === true && array_is_list($value) === true) {
			$entries = $value;
		}

		$values = [];
		foreach ($entries as $entry) {
			$text = $this->scalarOrRelation(value: $entry);
			if ($text !== null) {
				$values[$text] = $text;
			}
		}

		return array_values($values);
	}//end values()

	/**
	 * One key text for key values, so `a|b` and `a` + `b` never collide.
	 *
	 * @param array<int, string|null> $parts The key values.
	 *
	 * @return string The key.
	 */
	private function key(array $parts): string {
		return (string) json_encode($parts);
	}//end key()

	/**
	 * A scalar as text, or the id of a related object.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null The text, or null for an empty value or a list.
	 */
	private function scalarOrRelation(mixed $value): ?string {
		if (is_array($value) === true && array_is_list($value) === false) {
			$value = ($value['id'] ?? $value['uuid'] ?? null);
		}

		if (is_bool($value) === true) {
			return var_export($value, true);
		}

		return $this->text(value: $value);
	}//end scalarOrRelation()

	/**
	 * A scalar that is not a boolean, as text.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null The text, or null for anything else and for ''.
	 */
	private function text(mixed $value): ?string {
		if (is_scalar($value) === false || (string) $value === '') {
			return null;
		}

		return (string) $value;
	}//end text()
}//end class
