<?php

/**
 * OpenRegister search hit language.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/unified-search-provider/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Search;

use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCP\L10N\IFactory;

/**
 * Reads a stored title, plain or a language map, in the reader's language.
 *
 * Moved out of ObjectSearchResultFormatter unchanged.
 *
 * @spec openspec/specs/unified-search-provider/spec.md
 */
final class SearchHitLanguage {
	/**
	 * Use the reader's language.
	 *
	 * @param IFactory|null $l10nFactory The reader's language; absent reads English.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 */
	public function __construct(
		private readonly ?IFactory $l10nFactory = null,
	) {
	}//end __construct()

	/**
	 * A title as the reader sees it: a plain string as is, a language map (or its
	 * JSON text, as register-i18n stores it) in the request language (#2060).
	 *
	 * The language falls back to its base (`nl` for `nl_NL`), then `en`, then the
	 * first non-empty entry.
	 *
	 * @param mixed $value The stored title.
	 *
	 * @return string|null The title, or null when there is none to show.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 */
	public function localised(mixed $value): ?string {
		$value = self::decodedLanguageMap(value: $value);
		if (is_string($value) === true) {
			return $value;
		}

		if (is_array($value) === false) {
			return null;
		}

		return $this->fromLanguageMap(map: $value);
	}//end localised()

	/**
	 * A stored title with a language map's JSON text decoded; anything else as is.
	 *
	 * @param mixed $value The stored title.
	 *
	 * @return mixed The decoded language map, or the value unchanged.
	 */
	private static function decodedLanguageMap(mixed $value): mixed {
		if (is_string($value) === false || str_starts_with(ltrim($value), '{') === false) {
			return $value;
		}

		$decoded = json_decode($value, true);
		if (is_array($decoded) === true) {
			return $decoded;
		}

		return $value;
	}//end decodedLanguageMap()

	/**
	 * The entry of a language map in the request language, its base, `en`, or else the first non-empty one.
	 *
	 * @param array<mixed> $map The language map.
	 *
	 * @return string|null The entry, or null when none is a non-empty string.
	 */
	private function fromLanguageMap(array $map): ?string {
		$preferred = [];
		foreach ($this->preferredLanguageCodes() as $code) {
			$preferred[] = ($map[$code] ?? null);
		}

		return self::firstNonEmptyString(values: array_merge($preferred, array_values($map)));
	}//end fromLanguageMap()

	/**
	 * The language codes a map is read in, in order: the request language, its base, `en`.
	 *
	 * @return array<int, string>
	 */
	private function preferredLanguageCodes(): array {
		$language = (string)($this->l10nFactory?->findLanguage(AppIdentity::APP_ID) ?? 'en');

		return array_unique([$language, explode('_', $language)[0], 'en']);
	}//end preferredLanguageCodes()

	/**
	 * The first value that is a non-empty string.
	 *
	 * @param array<int, mixed> $values The candidates, in order.
	 *
	 * @return string|null The value, or null when there is none.
	 */
	private static function firstNonEmptyString(array $values): ?string {
		foreach ($values as $value) {
			if (self::nonEmptyString(value: $value) !== null) {
				return $value;
			}
		}

		return null;
	}//end firstNonEmptyString()

	/**
	 * A value when it is a non-empty string, else null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	private static function nonEmptyString(mixed $value): ?string {
		if (is_string($value) === false || $value === '') {
			return null;
		}

		return $value;
	}//end nonEmptyString()
}//end class
