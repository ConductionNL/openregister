<?php

/**
 * Whether an object-write payload changes the stored object.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use DateTimeImmutable;
use DateTimeZone;
use Exception;

/**
 * The `compare: semantic` rule of an object-write step.
 *
 * Only the fields the payload writes are compared, and of those only the ones the
 * schema declares: a key the schema does not hold (such as the uuid a write matched
 * on) can never be a change. An empty payload value for a field with a schema
 * default compares as that default, because the store fills it in. An empty value (null, '' or [])
 * equals an absent one, because the store drops empty fields. A list of plain
 * values compares as a set, because the store may keep it in another order. Two
 * date-times with a time of day compare as instants in UTC, at the precision of the
 * stored value, because the store writes them back in UTC and may keep fewer
 * fractional digits than were sent. Two numbers compare by value within 1e-6.
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-object-write-detects-an-unchanged-object-semantically-req-fesr-011
 */
final class ObjectWriteCompare {
	public const CREATED = 'created';
	public const UPDATED = 'updated';
	public const UNCHANGED = 'unchanged';

	/**
	 * How many changed field names a `_write` record lists at most.
	 */
	public const CHANGED_CAP = 20;

	/**
	 * The identity keys a write matches on; they are never a change.
	 *
	 * @var list<string>
	 */
	private const IDENTITY_KEYS = ['uuid', 'id', '@self'];

	/**
	 * The compare, reading only what the schema declares.
	 *
	 * @param ObjectWriteSchemaFields $schema The schema's fields; the default is an open schema.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-the-semantic-compare-reads-only-schema-declared-fields-req-fesr-014
	 */
	public function __construct(private readonly ObjectWriteSchemaFields $schema = new ObjectWriteSchemaFields()) {
	}//end __construct()

	/**
	 * The change a payload makes to the stored object.
	 *
	 * @param array<string, mixed>|null $stored The stored object, or null when there is none.
	 * @param array<string, mixed> $fields The payload.
	 *
	 * @return string `created`, `updated` or `unchanged`.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-object-write-detects-an-unchanged-object-semantically-req-fesr-011
	 */
	public function change(?array $stored, array $fields): string {
		if ($stored === null) {
			return self::CREATED;
		}

		if ($this->changedFields(stored: $stored, fields: $fields) === []) {
			return self::UNCHANGED;
		}

		return self::UPDATED;
	}//end change()

	/**
	 * The names of the declared fields a payload changes, capped at {@see self::CHANGED_CAP}.
	 *
	 * @param array<string, mixed> $stored The stored object.
	 * @param array<string, mixed> $fields The payload.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-a-would-update-names-the-fields-it-changes-req-fesr-016
	 */
	public function changedFields(array $stored, array $fields): array {
		$changed = [];
		foreach ($fields as $name => $value) {
			if ($this->compared(name: (string)$name) === true
				&& $this->same(left: ($stored[$name] ?? null), right: $this->schema->stored(name: (string)$name, value: $value)) === false
			) {
				$changed[] = (string)$name;
			}
		}

		return array_slice($changed, 0, self::CHANGED_CAP);
	}//end changedFields()

	/**
	 * Whether a payload field takes part in the compare: declared by the schema, and not an identity key.
	 *
	 * @param string $name The field name.
	 *
	 * @return bool
	 */
	private function compared(string $name): bool {
		return in_array($name, self::IDENTITY_KEYS, true) === false && $this->schema->declares(name: $name) === true;
	}//end compared()

	/**
	 * Whether two values are equal under the semantic rule.
	 *
	 * @param mixed $left The stored value.
	 * @param mixed $right The written value.
	 *
	 * @return bool
	 */
	private function same(mixed $left, mixed $right): bool {
		if ($this->bothAre(test: 'isEmpty', pair: [$left, $right]) === true) {
			return true;
		}

		if ($this->bothAre(test: 'isDateTime', pair: [$left, $right]) === true) {
			return $this->sameInstant(stored: (string)$left, written: (string)$right);
		}

		if ($this->bothAre(test: 'isNumber', pair: [$left, $right]) === true) {
			return abs((float)$left - (float)$right) < 0.000001;
		}

		if ($this->bothAre(test: 'isArray', pair: [$left, $right]) === true) {
			return $this->sameArray(left: (array)$left, right: (array)$right);
		}

		return $left === $right;
	}//end same()

	/**
	 * Whether both values of a pair pass one of this class's value tests.
	 *
	 * @param string $test The test: `isEmpty`, `isDateTime`, `isArray` or `isNumber`.
	 * @param array{0: mixed, 1: mixed} $pair The stored and the written value.
	 *
	 * @return bool
	 */
	private function bothAre(string $test, array $pair): bool {
		return $this->passes(test: $test, value: $pair[0]) === true && $this->passes(test: $test, value: $pair[1]) === true;
	}//end bothAre()

	/**
	 * Whether one value passes one of this class's value tests, called explicitly by name.
	 *
	 * @param string $test The test: `isEmpty`, `isDateTime`, `isArray` or `isNumber`.
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	private function passes(string $test, mixed $value): bool {
		return match ($test) {
			'isEmpty' => $this->isEmpty(value: $value),
			'isDateTime' => $this->isDateTime(value: $value),
			'isArray' => is_array($value),
			default => $this->isNumber(value: $value),
		};
	}//end passes()

	/**
	 * Whether two arrays hold the same keys and values; two lists of plain values compare as sets.
	 *
	 * @param array<array-key, mixed> $left The stored array.
	 * @param array<array-key, mixed> $right The written array.
	 *
	 * @return bool
	 */
	private function sameArray(array $left, array $right): bool {
		if (array_is_list($left) !== array_is_list($right) || count($left) !== count($right)) {
			return false;
		}

		if ($this->isValueList(list: $left) === true && $this->isValueList(list: $right) === true) {
			sort($left);
			sort($right);
		}

		return $this->sameEntries(left: $left, right: $right);
	}//end sameArray()

	/**
	 * Whether every entry of the written array is in the stored one with an equal value.
	 *
	 * @param array<array-key, mixed> $left The stored array.
	 * @param array<array-key, mixed> $right The written array.
	 *
	 * @return bool
	 */
	private function sameEntries(array $left, array $right): bool {
		foreach ($right as $key => $value) {
			if (array_key_exists($key, $left) === false || $this->same(left: $left[$key], right: $value) === false) {
				return false;
			}
		}

		return true;
	}//end sameEntries()

	/**
	 * Whether two date-times are the same instant at the precision of the stored one.
	 *
	 * @param string $stored  The stored date-time.
	 * @param string $written The written date-time.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-object-write-detects-an-unchanged-object-semantically-req-fesr-011
	 */
	private function sameInstant(string $stored, string $written): bool {
		$digits = $this->fractionDigits(value: $stored);

		return $this->atPrecision(value: $stored, digits: $digits) === $this->atPrecision(value: $written, digits: $digits);
	}//end sameInstant()

	/**
	 * How many fractional second digits a date-time carries, at most six.
	 *
	 * @param string $value The date-time.
	 *
	 * @return int
	 */
	private function fractionDigits(string $value): int {
		if (preg_match('/T\d{2}:\d{2}:\d{2}\.(\d+)/', $value, $matches) !== 1) {
			return 0;
		}

		return min(strlen($matches[1]), 6);
	}//end fractionDigits()

	/**
	 * A date-time as UTC text, cut to a number of fractional second digits.
	 *
	 * @param string $value  The date-time.
	 * @param int    $digits The fractional digits to keep.
	 *
	 * @return string
	 */
	private function atPrecision(string $value, int $digits): string {
		$utc = (new DateTimeImmutable($value))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u');

		return substr($utc, 0, 19 + $digits + min($digits, 1));
	}//end atPrecision()

	/**
	 * Whether a value is an ISO 8601 date-time with a time of day; a bare date compares as text.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	private function isDateTime(mixed $value): bool {
		if (is_string($value) === false
			|| preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})$/', $value) !== 1
		) {
			return false;
		}

		try {
			new DateTimeImmutable($value);
		} catch (Exception) {
			return false;
		}

		return true;
	}//end isDateTime()

	/**
	 * Whether a value is empty for the store: null, an empty string or an empty array.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	private function isEmpty(mixed $value): bool {
		return $value === null || $value === '' || $value === [];
	}//end isEmpty()

	/**
	 * Whether an array is a list of plain values (strings and integers).
	 *
	 * @param array<mixed> $list The array.
	 *
	 * @return bool
	 */
	private function isValueList(array $list): bool {
		if (array_is_list($list) === false) {
			return false;
		}

		foreach ($list as $value) {
			if (is_string($value) === false && is_int($value) === false) {
				return false;
			}
		}

		return true;
	}//end isValueList()

	/**
	 * Whether a value is an int or a float.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	private function isNumber(mixed $value): bool {
		return is_int($value) === true || is_float($value) === true;
	}//end isNumber()
}//end class
