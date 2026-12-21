<?php

/**
 * OpenRegister Mapping Document Casts
 *
 * The mapping casts that read or change the mapped document itself.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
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

namespace OCA\OpenRegister\Service;

use Adbar\Dot;

/**
 * The casts that read or change the mapped document: `keyCantBeValue`, `unsetIfValue==`,
 * `setNullIfValue==` and `countValue:`.
 *
 * Split from MappingService (through MappingCasts, which builds it); behaviour is unchanged.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 */
class MappingDocumentCasts {

	/**
	 * Apply a cast that reads or changes the mapped document.
	 *
	 * `keyCantBeValue` and `unsetIfValue` may delete the key; `setNullIfValue`
	 * may null the value; `countValue` counts another key's value.
	 *
	 * @param mixed                $value The value to cast.
	 * @param array<string, mixed> $cast  The cast type and argument, the key being cast and the dot array.
	 *
	 * @return mixed The cast value; an unknown cast leaves the value unchanged.
	 */
	public function apply(mixed $value, array $cast): mixed {
		return match ($cast['type']) {
			'keyCantBeValue', 'unsetIfValue' => $this->unsetKeyWhenMatching(value: $value, cast: $cast),
			'setNullIfValue' => $this->nullWhenMatching(value: $value, argument: $cast['argument']),
			'countValue' => $this->countCastValue(value: $value, cast: $cast),
			default => $value,
		};
	}//end apply()

	/**
	 * Delete the key being cast when the value matches; the value is returned unchanged.
	 *
	 * `keyCantBeValue` matches a value equal to the key's own name,
	 * `unsetIfValue` a value matching the cast argument.
	 *
	 * @param mixed                $value The value being cast.
	 * @param array<string, mixed> $cast  The cast type and argument, the key being cast and the dot array.
	 *
	 * @return mixed The value.
	 */
	private function unsetKeyWhenMatching(mixed $value, array $cast): mixed {
		$matches = $this->matchesCastArgument(value: $value, argument: $cast['argument']);
		if ($cast['type'] === 'keyCantBeValue') {
			$matches = ($cast['key'] === $value);
		}

		if ($matches === true) {
			$cast['dotArray']->delete($cast['key']);
		}

		return $value;
	}//end unsetKeyWhenMatching()

	/**
	 * The `setNullIfValue` cast: null when the value matches the argument.
	 *
	 * @param mixed       $value    The value being cast.
	 * @param string|null $argument The cast argument.
	 *
	 * @return mixed Null on a match, otherwise the value.
	 */
	private function nullWhenMatching(mixed $value, ?string $argument): mixed {
		if ($this->matchesCastArgument(value: $value, argument: $argument) === true) {
			return null;
		}

		return $value;
	}//end nullWhenMatching()

	/**
	 * The `countValue:<key>` cast: the number of items under another key.
	 *
	 * @param mixed                $value The value to cast.
	 * @param array<string, mixed> $cast  The cast argument (the key to count) and the dot array.
	 *
	 * @return mixed The count, or the value when the key holds nothing countable.
	 */
	private function countCastValue(mixed $value, array $cast): mixed {
		$countKey = $cast['argument'];
		$dotArray = $cast['dotArray'];
		if (empty($countKey) === false && $dotArray->has($countKey) === true && is_countable($dotArray->get($countKey)) === true) {
			return count($dotArray->get($countKey));
		}

		return $value;
	}//end countCastValue()

	/**
	 * Whether a value matches the argument of `unsetIfValue` or `setNullIfValue`.
	 *
	 * The value equals the argument, or the argument is empty and the value is
	 * empty or an array whose leaves are all empty.
	 *
	 * @param mixed       $value    The value.
	 * @param string|null $argument The cast argument.
	 *
	 * @return bool True when the cast applies.
	 */
	private function matchesCastArgument(mixed $value, ?string $argument): bool {
		if ($argument !== null && $value === $argument) {
			return true;
		}

		return $argument === '' && $this->isEmptyCastValue(value: $value) === true;
	}//end matchesCastArgument()

	/**
	 * Whether a value is empty, or an array whose leaves are all empty.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True for an empty value.
	 */
	private function isEmptyCastValue(mixed $value): bool {
		return empty($value) === true || (is_array($value) === true && $this->areAllArrayKeysNull(array: $value) === true);
	}//end isEmptyCastValue()

	/**
	 * Checks if all keys in multi-dimensional array are null.
	 *
	 * @param array $array Array to check.
	 *
	 * @return bool True if array keys are null else false.
	 */
	private function areAllArrayKeysNull(array $array): bool {
		foreach ($array as $value) {
			if ($this->isEmptyLeaf(value: $value) === false) {
				return false;
			}
		}

		return true;
	}//end areAllArrayKeysNull()

	/**
	 * Whether a value is empty: an array when all its keys are, anything else by empty().
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True for an empty value.
	 */
	private function isEmptyLeaf(mixed $value): bool {
		if (is_array($value) === true) {
			return $this->areAllArrayKeysNull(array: $value);
		}

		return empty($value);
	}//end isEmptyLeaf()
}//end class
