<?php

/**
 * Drops GPS coordinates from extracted EXIF before it is stored.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Photos
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/photos-exif-cache/specs/integration-photos/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Photos;

/**
 * Removes every GPS tag from an EXIF array as `exif_read_data` returns it, flat or by section.
 *
 * Only the array is changed: the photo file itself is never touched (design D-2).
 *
 * @spec openspec/specs/integration-photos/spec.md#requirement-optional-gps-stripping
 */
final class ExifGpsStripper {

	/**
	 * The EXIF without GPS keys, without the GPS section and without GPS in `SectionsFound`.
	 *
	 * @param array<string, mixed> $exif The extracted EXIF.
	 *
	 * @return array<string, mixed> The EXIF without any GPS data.
	 *
	 * @spec openspec/specs/integration-photos/spec.md#requirement-optional-gps-stripping
	 */
	public static function strip(array $exif): array {
		$kept = [];
		foreach ($exif as $key => $value) {
			if (self::isGpsKey(key: $key) === true) {
				continue;
			}

			$kept[$key] = self::stripValue(value: $value);
		}

		return self::withoutGpsSection(exif: $kept);
	}//end strip()

	/**
	 * Whether an EXIF key is a GPS key.
	 *
	 * @param int|string $key The EXIF key.
	 *
	 * @return bool
	 */
	private static function isGpsKey(int|string $key): bool {
		return str_starts_with(haystack: (string) $key, needle: 'GPS');
	}//end isGpsKey()

	/**
	 * The value, with GPS stripped from it when it is a section.
	 *
	 * @param mixed $value An EXIF value or section.
	 *
	 * @return mixed
	 */
	private static function stripValue(mixed $value): mixed {
		if (is_array($value) === true) {
			return self::strip(exif: $value);
		}

		return $value;
	}//end stripValue()

	/**
	 * The EXIF with GPS taken out of its `SectionsFound` list, when it has one.
	 *
	 * @param array<string, mixed> $exif The EXIF without GPS keys.
	 *
	 * @return array<string, mixed>
	 */
	private static function withoutGpsSection(array $exif): array {
		if (isset($exif['SectionsFound']) === false || is_string($exif['SectionsFound']) === false) {
			return $exif;
		}

		$sections = array_map('trim', explode(',', $exif['SectionsFound']));
		$exif['SectionsFound'] = implode(', ', array_values(array_filter($sections, static fn (string $section): bool => $section !== 'GPS')));
		return $exif;
	}//end withoutGpsSection()
}//end class
