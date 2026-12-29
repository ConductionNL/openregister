<?php

/**
 * The fields an audit trail entry recorded, as a report section reads them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

/**
 * Reads a `changed.<path>` field of an entry and decides whether an entry meets
 * the filters a source sets on such fields.
 *
 * A filter value is matched as follows: a list means one of its values, an
 * array with `ne` means any value but that one (an entry without the field
 * passes), and any other value means that value.
 *
 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
 */
class ReportRecordedFields {

	/**
	 * The prefix that names a recorded field.
	 */
	public const PREFIX = 'changed.';

	/**
	 * Whether a filter or grouping field names a recorded field.
	 *
	 * @param string $field The field as the template writes it.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	public function names(string $field): bool {
		return str_starts_with($field, self::PREFIX) === true && strlen($field) > strlen(self::PREFIX);
	}//end names()

	/**
	 * The value an entry recorded under a `changed.<path>` field, or null when it has none.
	 *
	 * @param array<string, mixed> $entry The entry as the scoped list shows it.
	 * @param string               $field The field, such as `changed.usage.promptTokens`.
	 *
	 * @return mixed
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	public function value(array $entry, string $field): mixed {
		$value = ($entry['changed'] ?? null);
		foreach (explode('.', substr($field, strlen(self::PREFIX))) as $step) {
			$value = $this->step(value: $value, key: $step);
		}

		return $value;
	}//end value()

	/**
	 * Whether an entry meets every filter on a recorded field.
	 *
	 * @param array<string, mixed> $entry   The entry.
	 * @param array<string, mixed> $filters Recorded field => wanted value.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	public function matches(array $entry, array $filters): bool {
		foreach ($filters as $field => $wanted) {
			if ($this->meets(value: $this->value(entry: $entry, field: (string)$field), wanted: $wanted) === false) {
				return false;
			}
		}

		return true;
	}//end matches()

	/**
	 * Whether one recorded value meets one filter value.
	 *
	 * @param mixed $value  The recorded value, null when the entry has none.
	 * @param mixed $wanted The filter value: a list, `['ne' => x]` or a single value.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	private function meets(mixed $value, mixed $wanted): bool {
		if (is_array($wanted) === true && array_key_exists('ne', $wanted) === true) {
			return $value !== $wanted['ne'];
		}

		if (is_array($wanted) === true && array_is_list($wanted) === true) {
			return in_array($value, $wanted, true);
		}

		return $value === $wanted;
	}//end meets()

	/**
	 * The member of a value under a key, null when the value is no array or has no such member.
	 *
	 * @param mixed  $value The value.
	 * @param string $key   The key.
	 *
	 * @return mixed
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	private function step(mixed $value, string $key): mixed {
		if (is_array($value) === true && array_key_exists($key, $value) === true) {
			return $value[$key];
		}

		return null;
	}//end step()
}//end class
