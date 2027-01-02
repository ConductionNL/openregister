<?php

/**
 * OpenRegister StateFieldRequired
 *
 * The `required` rule of a state: the first property the state requires that
 * a save leaves unanswered, and the refusal it earns. A property is answered
 * with a value (`0` and `false` count) or by being recorded as not supplied
 * with a reason.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener\Support;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Listener\StateFieldRuleListener;
use OCA\OpenRegister\Kernel\Contracts\Core\StateFieldRulesInterface;

/**
 * Reads a state's `required` rule against one save.
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */
final class StateFieldRequired {

	/**
	 * The refusal the first required property the write leaves unanswered earns, or null.
	 *
	 * @param StateFieldRulesInterface $rules The rules of the state the object ends in.
	 * @param StateFieldWrite          $write The save; it ends in a state.
	 *
	 * @return array<string, mixed>|null The structured refusal, or null.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function refusal(StateFieldRulesInterface $rules, StateFieldWrite $write): ?array {
		$property = self::firstUnanswered(required: $rules->getRequired(), data: $write->newData);
		if ($property === null) {
			return null;
		}

		$state = (string)$write->toState;
		return [
			'code' => StateFieldRuleListener::CODE_REQUIRED,
			'field' => $property,
			'state' => $state,
			'message' => ($rules->messageFor(property: $property) ?? sprintf('Field "%s" is required in state "%s".', $property, $state)),
		];
	}//end refusal()

	/**
	 * The first required property the write leaves unanswered, or null.
	 *
	 * @param array<int, string>   $required The properties the state requires.
	 * @param array<string, mixed> $data     The object as it would be saved.
	 *
	 * @return string|null The property.
	 */
	private static function firstUnanswered(array $required, array $data): ?string {
		foreach ($required as $property) {
			if (self::isAnswered(property: $property, data: $data) === false) {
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
	 * @param string $property The property a state rule requires.
	 * @param array<string, mixed> $data The object as it would be saved.
	 *
	 * @return bool True when the property is answered.
	 */
	private static function isAnswered(string $property, array $data): bool {
		return (self::isFilled(value: ($data[$property] ?? null)) === true
			|| self::isRecordedAsNotSupplied(property: $property, data: $data) === true);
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
	private static function isFilled(mixed $value): bool {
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
	 * marked. By the time this listener runs, a marker present here is one that
	 * already passed those checks, so reading it is enough.
	 *
	 * @param string $property The property a state rule requires.
	 * @param array<string, mixed> $data The object as it would be saved.
	 *
	 * @return bool True when the property is recorded as not supplied.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	private static function isRecordedAsNotSupplied(string $property, array $data): bool {
		$record = ($data[Schema::NOT_SUPPLIED_KEY] ?? null);
		if (is_array($record) === false) {
			return false;
		}

		$reason = ($record[$property] ?? null);

		return (is_string($reason) === true && $reason !== '');
	}//end isRecordedAsNotSupplied()
}//end class
