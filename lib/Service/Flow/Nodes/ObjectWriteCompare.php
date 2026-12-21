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
use Exception;

/**
 * The `compare: semantic` rule of an object-write step.
 *
 * Only the fields the payload writes are compared. An empty value (null, '' or [])
 * equals an absent one, because the store drops empty fields. A list of plain
 * values compares as a set, because the store may keep it in another order. Two
 * date-times with a time of day compare as instants, because the store writes
 * them back in UTC. Two numbers compare by value within 1e-6.
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-object-write-detects-an-unchanged-object-semantically-req-fesr-011
 */
final class ObjectWriteCompare {
	public const CREATED = 'created';
	public const UPDATED = 'updated';
	public const UNCHANGED = 'unchanged';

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

		foreach ($fields as $name => $value) {
			// The identity the write matched on is no change to the object.
			if (in_array($name, ['uuid', 'id', '@self'], true) === true) {
				continue;
			}

			if ($this->same(left: ($stored[$name] ?? null), right: $value) === false) {
				return self::UPDATED;
			}
		}

		return self::UNCHANGED;
	}//end change()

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
			return (new DateTimeImmutable($left))->getTimestamp() === (new DateTimeImmutable($right))->getTimestamp();
		}

		if ($this->bothAre(test: 'isNumber', pair: [$left, $right]) === true) {
			return abs((float)$left - (float)$right) < 0.000001;
		}

		if (is_array($left) === true && is_array($right) === true) {
			return $this->sameArray(left: $left, right: $right);
		}

		return $left === $right;
	}//end same()

	/**
	 * Whether both values of a pair pass one of this class's value tests.
	 *
	 * @param string $test The test: `isEmpty`, `isDateTime` or `isNumber`.
	 * @param array{0: mixed, 1: mixed} $pair The stored and the written value.
	 *
	 * @return bool
	 */
	private function bothAre(string $test, array $pair): bool {
		return $this->{$test}(value: $pair[0]) === true && $this->{$test}(value: $pair[1]) === true;
	}//end bothAre()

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
