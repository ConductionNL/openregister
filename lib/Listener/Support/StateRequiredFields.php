<?php

/**
 * OpenRegister StateRequiredFields
 *
 * The `required` half of a state's field rules: which required property a
 * save leaves unanswered.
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
 * @spec openspec/specs/row-field-level-security/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener\Support;

use OCA\OpenRegister\Db\Schema;

/**
 * Reads a state's `required` rule against the object as it would be saved.
 *
 * A property is answered when it carries a value or is recorded as not
 * supplied; only an unanswered one is refused.
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */
final class StateRequiredFields {

	/**
	 * The first required property the write leaves unanswered, or null.
	 *
	 * @param array<int, string>   $required The properties the state requires.
	 * @param array<string, mixed> $data     The object as it would be saved.
	 *
	 * @return string|null The property.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public function firstUnanswered(array $required, array $data): ?string {
		foreach ($required as $property) {
			if ($this->isAnswered(property: $property, data: $data) === false) {
				return $property;
			}
		}

		return null;
	}//end firstUnanswered()

	/**
	 * Whether the write answers a required property: with a value, or recorded as not supplied.
	 *
	 * A property recorded as not supplied was answered, deliberately and with a
	 * reason from the schema's administered list. That is a different fact from
	 * an empty field, and a required rule that cannot tell them apart is the
	 * rule that puts "onbekend" back into the register (REQ-RGC-002).
	 *
	 * @param string               $property The property a state rule requires.
	 * @param array<string, mixed> $data     The object as it would be saved.
	 *
	 * @return bool True when the property is answered.
	 */
	private function isAnswered(string $property, array $data): bool {
		return ($this->isFilled(value: ($data[$property] ?? null)) === true
			|| $this->isRecordedAsNotSupplied(property: $property, data: $data) === true);
	}//end isAnswered()

	/**
	 * Whether a value counts as filled in for a `required` rule.
	 *
	 * `0` and `false` are filled in: a required checkbox answered "no" is
	 * answered. Only absence, null, the empty string and the empty list are
	 * empty, which is the same reading the transition `inputs` contract uses.
	 *
	 * @param mixed $value The value as submitted.
	 *
	 * @return bool True when the value is present.
	 */
	private function isFilled(mixed $value): bool {
		if ($value === null) {
			return false;
		}

		if (is_string($value) === true) {
			return (trim($value) !== '');
		}

		if (is_array($value) === true) {
			return ($value !== []);
		}

		return true;
	}//end isFilled()

	/**
	 * Whether the write records this property as not supplied.
	 *
	 * The record itself is validated on the save path: the reason has to be one
	 * the schema administers, and a property cannot both carry a value and be
	 * marked. By the time the listener runs, a marker present here is one that
	 * already passed those checks, so reading it is enough.
	 *
	 * @param string               $property The property a state rule requires.
	 * @param array<string, mixed> $data     The object as it would be saved.
	 *
	 * @return bool True when the property is recorded as not supplied.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	private function isRecordedAsNotSupplied(string $property, array $data): bool {
		$record = ($data[Schema::NOT_SUPPLIED_KEY] ?? null);
		if (is_array($record) === false) {
			return false;
		}

		$reason = ($record[$property] ?? null);

		return (is_string($reason) === true && $reason !== '');
	}//end isRecordedAsNotSupplied()
}//end class
