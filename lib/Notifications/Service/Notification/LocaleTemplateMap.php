<?php

/**
 * LocaleTemplateMap: the text a notification template's locale map gives a language.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

/**
 * Reads a template map keyed by ISO 639-1 code, with an optional `defaultLocale`.
 *
 * Pure: it neither translates nor interpolates. It says which text the map
 * itself gives a language, and which English text OpenRegister's catalogue
 * should be asked to translate when the map does not carry that language.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final class LocaleTemplateMap {

	/**
	 * The map's English text when the catalogue should be asked for it: the
	 * recipient has a language other than English that the map does not
	 * carry, and the English text is not empty and holds no `%`.
	 *
	 * @param array<mixed> $map    The map.
	 * @param string|null  $locale The recipient's language.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function englishToLookUp(array $map, ?string $locale): ?string {
		if (self::missesLocale(map: $map, locale: $locale) === false) {
			return null;
		}

		return self::lookupableEnglish(english: ($map['en'] ?? null));
	}//end englishToLookUp()

	/**
	 * The text of a locale map: the recipient's locale, the declared default
	 * (`nl` when none is declared), the NL/EN baseline, then the first locale
	 * in declaration order.
	 *
	 * @param array<mixed> $map    The map.
	 * @param string|null  $locale The locale.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function pick(array $map, ?string $locale): ?string {
		$default = ($map['defaultLocale'] ?? null);
		unset($map['defaultLocale']);

		$candidates = array_merge(array_filter([$locale, $default, 'nl', 'en'], 'is_string'), array_keys($map));
		foreach ($candidates as $key) {
			if (is_string($map[$key] ?? null) === true) {
				return $map[$key];
			}
		}

		return null;
	}//end pick()

	/**
	 * Whether the recipient has a language other than English that the map does not carry.
	 *
	 * @param array<mixed> $map    The map.
	 * @param string|null  $locale The recipient's language.
	 *
	 * @return bool
	 */
	private static function missesLocale(array $map, ?string $locale): bool {
		if ($locale === null || $locale === '' || $locale === 'en') {
			return false;
		}

		return is_string($map[$locale] ?? null) === false;
	}//end missesLocale()

	/**
	 * The English text when the catalogue can be asked for it: a non-empty string without `%`.
	 *
	 * @param mixed $english The map's `en` value.
	 *
	 * @return string|null
	 */
	private static function lookupableEnglish(mixed $english): ?string {
		if (is_string($english) === false || $english === '' || str_contains($english, '%') === true) {
			return null;
		}

		return $english;
	}//end lookupableEnglish()
}//end class
