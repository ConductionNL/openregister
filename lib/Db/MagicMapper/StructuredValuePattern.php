<?php

/**
 * StructuredValuePattern
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Db
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Kernel\Contracts\PropertySearchProfileInterface;
use OCA\OpenRegister\Service\Search\SearchGrammar;

/**
 * A list or object property is matched on its JSON text. A declared `exact`
 * match there means the term is one whole string value somewhere in it (the
 * quoted value in the JSON), `prefix` that one string value starts with it;
 * comparing the whole JSON text with the bare term could never match.
 *
 * @spec openspec/changes/free-text-reads-list-properties/specs/zoeken-filteren/spec.md
 */
final class StructuredValuePattern {

	/**
	 * Whether the property's column holds JSON rather than text.
	 *
	 * @param array $property The property definition.
	 *
	 * @return bool True for a list or an object
	 *
	 * @spec openspec/changes/free-text-reads-list-properties/specs/zoeken-filteren/spec.md
	 */
	public static function isStructured(array $property): bool {
		return in_array(strtolower((string)($property['type'] ?? '')), ['array', 'object'], true);
	}//end isStructured()

	/**
	 * Whether the property's column must be cast to text before a LIKE: every
	 * column that is not a plain string (lists, objects, numbers, booleans).
	 *
	 * @param array $property The property definition.
	 *
	 * @return bool True when the column is not text
	 *
	 * @spec openspec/changes/free-text-reads-list-properties/specs/zoeken-filteren/spec.md
	 */
	public static function needsTextCast(array $property): bool {
		$type = strtolower((string)($property['type'] ?? 'string'));

		return $type !== 'string' && $type !== '';
	}//end needsTextCast()

	/**
	 * The LIKE pattern of an `exact` or `prefix` term on a list or object
	 * property, or null when the property or match type keeps its own pattern.
	 *
	 * @param string $matchType The property's resolved match type.
	 * @param string $literal   The term as typed.
	 * @param array  $property  The property definition.
	 *
	 * @return string|null The pattern, or null
	 *
	 * @spec openspec/changes/free-text-reads-list-properties/specs/zoeken-filteren/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SearchGrammar::likeEscape() is the pure escape every
	 *                                      search pattern shares.
	 */
	public static function pattern(string $matchType, string $literal, array $property): ?string {
		if (self::isStructured(property: $property) === false) {
			return null;
		}

		if ($matchType !== PropertySearchProfileInterface::MATCH_EXACT
			&& $matchType !== PropertySearchProfileInterface::MATCH_PREFIX
		) {
			return null;
		}

		$quoted = '"' . SearchGrammar::likeEscape(value: self::jsonInner(value: $literal));
		if ($matchType === PropertySearchProfileInterface::MATCH_EXACT) {
			return '%' . $quoted . '"%';
		}

		return '%' . $quoted . '%';
	}//end pattern()

	/**
	 * A string as it reads between the quotes of JSON text (PostgreSQL's
	 * jsonb form: unicode and slashes unescaped).
	 *
	 * @param string $value The string.
	 *
	 * @return string The escaped inner text
	 */
	private static function jsonInner(string $value): string {
		$encoded = json_encode($value, (JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
		if ($encoded === false) {
			return $value;
		}

		return substr($encoded, 1, -1);
	}//end jsonInner()
}//end class
