<?php

/**
 * OpenRegister Mapping Casts
 *
 * The casts a mapping applies to its output keys after rendering.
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
 * Applies a mapping's casts (`int`, `bool`, `unsetIfValue==`, `countValue:` ...) to the mapped document.
 *
 * Split from MappingService, which builds it in its constructor; behaviour is unchanged.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 */
class MappingCasts {

	/**
	 * The casts that read or change the mapped document.
	 *
	 * @var MappingDocumentCasts
	 */
	private readonly MappingDocumentCasts $documentCasts;

	/**
	 * Build the casts with their document-reading half.
	 */
	public function __construct() {
		$this->documentCasts = new MappingDocumentCasts();
	}//end __construct()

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
	 * @param array $casts    The mapping's casts: output key => cast list or comma-separated string.
	 * @param Dot   $dotArray The output being built.
	 *
	 * @return void
	 */
	public function apply(array $casts, Dot $dotArray): void {
		foreach ($casts as $key => $cast) {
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
	}//end apply()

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
			'coordinateStringToArray' => $this->coordinateStringToArray(coordinates: (string)$value),
			'moneyStringToInt' => (int)str_replace(',', '', str_replace('.', '', (string)$value)),
			'intToMoneyString' => number_format(($value / 100), 2, ',', '.'),
			default => $this->documentCasts->apply(value: $value, cast: $cast),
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
	 * Converts a coordinate string to an array of coordinates.
	 *
	 * @param string $coordinates A string containing coordinates.
	 *
	 * @return array An array of coordinates; empty for a blank string.
	 *
	 * @spec exclude Pure coordinate-string parsing helper; no orchestration or persisted state.
	 */
	public function coordinateStringToArray(string $coordinates): array {
		if (trim($coordinates) === '') {
			return [];
		}

		// Pairs of space-separated values; an odd value out ends as a pair of one.
		$coordinateArray = array_chunk(explode(' ', $coordinates), 2);
		if (count($coordinateArray) === 1) {
			return $coordinateArray[0];
		}

		return $coordinateArray;
	}//end coordinateStringToArray()
}//end class
