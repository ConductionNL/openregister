<?php

/**
 * OpenRegister Mapping Caster
 *
 * Applies the casts a mapping declares to the output it produced.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use Adbar\Dot;
use OCA\OpenRegister\Db\Mapping;

/**
 * The cast step of a mapping run: each cast named in the mapping rewrites
 * the value at its output key (type casts, encodings, boolean and JSON
 * casts, document casts and the conditional unset / null / count casts).
 * MappingService runs it after the rules and unsets.
 *
 * @spec openspec/specs/flow-mapping/spec.md#requirement-one-mapping-engine
 */
final class MappingCaster {

	/**
	 * Casts that carry an argument: prefix as written => cast type.
	 *
	 * @var array<string, string>
	 */
	private const ARGUMENT_CASTS = [
		'unsetIfValue==' => 'unsetIfValue',
		'setNullIfValue==' => 'setNullIfValue',
		'countValue:' => 'countValue',
	];

	/**
	 * Casts that apply a PHP function to the value as it is.
	 *
	 * @var array<string, callable-string>
	 */
	private const VALUE_FUNCTION_CASTS = [
		'string' => 'strval',
		'int' => 'intval',
		'integer' => 'intval',
		'float' => 'floatval',
		'json' => 'json_encode',
	];

	/**
	 * Casts that apply a PHP function to the value as a string.
	 *
	 * @var array<string, callable-string>
	 */
	private const STRING_FUNCTION_CASTS = [
		'date' => 'date',
		'url' => 'urlencode',
		'urlDecode' => 'urldecode',
		'rawurl' => 'rawurlencode',
		'rawurlDecode' => 'rawurldecode',
		'html' => 'htmlentities',
		'htmlDecode' => 'html_entity_decode',
		'base64' => 'base64_encode',
		'base64Decode' => 'base64_decode',
	];

	/**
	 * Apply the mapping's casts to the output keys that exist.
	 *
	 * A cast is a list or a comma-separated string; each cast in it applies in order.
	 *
	 * @param Mapping $mapping  The mapping recipe.
	 * @param Dot     $dotArray The output being built.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-mapping/spec.md#requirement-one-mapping-engine
	 */
	public function applyCasts(Mapping $mapping, Dot $dotArray): void {
		foreach ($mapping->getCast() as $key => $cast) {
			if ($dotArray->has($key) === false) {
				continue;
			}

			if (is_array($cast) === false) {
				$cast = explode(',', (string)$cast);
			}

			foreach ($cast as $singleCast) {
				$this->handleCast(cast: $this->parseCast(cast: $singleCast) + ['key' => $key, 'dotArray' => $dotArray]);
			}
		}
	}//end applyCasts()

	/**
	 * Handles a single cast operation.
	 *
	 * @param array{type: string, argument: string|null, key: string, dotArray: Dot} $cast The parsed cast,
	 *        the key of the field being cast and the dot array of the document being mapped.
	 *
	 * @return void
	 */
	private function handleCast(array $cast): void {
		$dotArray = $cast['dotArray'];
		$value = $this->applyCast(value: $dotArray->get($cast['key']), cast: $cast);

		// Don't reset key that was deleted on purpose.
		if ($dotArray->has($cast['key']) === true) {
			$dotArray->set($cast['key'], $value);
		}
	}//end handleCast()

	/**
	 * Split a cast into its type and its argument.
	 *
	 * `unsetIfValue==<v>`, `setNullIfValue==<v>` and `countValue:<key>` carry an
	 * argument; every other cast is a bare type.
	 *
	 * @param string $cast The cast as written in the mapping.
	 *
	 * @return array{type: string, argument: string|null} The cast type and its argument.
	 */
	private function parseCast(string $cast): array {
		foreach (self::ARGUMENT_CASTS as $prefix => $type) {
			if (str_starts_with($cast, $prefix) === true) {
				return ['type' => $type, 'argument' => substr($cast, strlen($prefix))];
			}
		}

		return ['type' => $cast, 'argument' => null];
	}//end parseCast()

	/**
	 * Apply a specific cast to a value.
	 *
	 * @param mixed                $value The value to cast.
	 * @param array<string, mixed> $cast  The cast type and argument, the key being cast and the dot array.
	 *
	 * @return mixed The cast value; an unknown cast leaves the value unchanged.
	 */
	private function applyCast(mixed $value, array $cast): mixed {
		$type = $cast['type'];
		if (isset(self::VALUE_FUNCTION_CASTS[$type]) === true) {
			return (self::VALUE_FUNCTION_CASTS[$type])($value);
		}

		if (isset(self::STRING_FUNCTION_CASTS[$type]) === true) {
			return (self::STRING_FUNCTION_CASTS[$type])((string)$value);
		}

		return $this->applyNamedCast(value: $value, cast: $cast);
	}//end applyCast()

	/**
	 * Apply a cast that is not a plain PHP function.
	 *
	 * @param mixed                $value The value to cast.
	 * @param array<string, mixed> $cast  The cast type and argument, the key being cast and the dot array.
	 *
	 * @return mixed The cast value; an unknown cast leaves the value unchanged.
	 */
	private function applyNamedCast(mixed $value, array $cast): mixed {
		return match ($cast['type']) {
			'bool', 'boolean' => $this->isTrueCastValue(value: $value),
			'?bool', '?boolean' => $this->castToNullableBool(value: $value),
			'array' => (array)$value,
			'jsonToArray' => $this->castJsonToArray(value: $value),
			'utf8' => $this->castToAscii(value: $value),
			'nullStringToNull' => $this->castNullStringToNull(value: $value),
			'coordinateStringToArray' => (new CoordinateString())->toArray(coordinates: (string)$value),
			'moneyStringToInt' => (int)str_replace(',', '', str_replace('.', '', (string)$value)),
			'intToMoneyString' => number_format(($value / 100), 2, ',', '.'),
			default => $this->applyDocumentCast(value: $value, cast: $cast),
		};
	}//end applyNamedCast()

	/**
	 * Whether a value reads as true: 1, `true` or `yes` (case-insensitive).
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True for a truthy value.
	 */
	private function isTrueCastValue(mixed $value): bool {
		return (int)$value === 1 || strtolower((string)$value) === 'true' || strtolower((string)$value) === 'yes';
	}//end isTrueCastValue()

	/**
	 * Cast to a boolean, keeping null and the empty string as null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool|null The boolean, or null for an empty value.
	 */
	private function castToNullableBool(mixed $value): ?bool {
		if ($value === null || $value === '') {
			return null;
		}

		return $this->isTrueCastValue(value: $value);
	}//end castToNullableBool()

	/**
	 * Decode a JSON string; an array passes unchanged.
	 *
	 * The text is decoded as it is. Only text that is not JSON as it stands is
	 * tried again with HTML entities decoded, for JSON that arrives entity-encoded
	 * (`{&quot;a&quot;:1}`); an `&amp;` inside valid JSON stays `&amp;`.
	 *
	 * @param mixed $value The value.
	 *
	 * @return mixed The decoded value.
	 */
	private function castJsonToArray(mixed $value): mixed {
		if (is_array($value) === true) {
			return $value;
		}

		$decoded = json_decode((string)$value, true);
		if ($decoded === null && json_last_error() !== JSON_ERROR_NONE) {
			$decoded = json_decode(html_entity_decode((string)$value), true);
		}

		return $decoded;
	}//end castJsonToArray()

	/**
	 * Transliterate a UTF-8 string to ASCII.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|false The ASCII string, or false when iconv fails.
	 */
	private function castToAscii(mixed $value): string|false {
		setlocale(category: LC_CTYPE, locales: 'cs_CZ');
		return iconv('UTF-8', 'ASCII//TRANSLIT', (string)$value);
	}//end castToAscii()

	/**
	 * Turn the string `null` into null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return mixed Null for `null`, otherwise the value.
	 */
	private function castNullStringToNull(mixed $value): mixed {
		if ($value === 'null') {
			return null;
		}

		return $value;
	}//end castNullStringToNull()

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
	private function applyDocumentCast(mixed $value, array $cast): mixed {
		return match ($cast['type']) {
			'keyCantBeValue', 'unsetIfValue' => $this->unsetKeyWhenMatching(value: $value, cast: $cast),
			'setNullIfValue' => $this->nullWhenMatching(value: $value, argument: $cast['argument']),
			'countValue' => $this->countCastValue(value: $value, cast: $cast),
			default => $value,
		};
	}//end applyDocumentCast()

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
