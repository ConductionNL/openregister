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
			if (str_starts_with(haystack: (string) $key, needle: 'GPS') === false) {
				$kept[$key] = self::stripped(value: $value);
			}
		}

		return self::withoutGpsSection(exif: $kept);
	}//end strip()

	/**
	 * A nested section stripped the same way; any other value as it is.
	 *
	 * @param mixed $value An EXIF value.
	 *
	 * @return mixed
	 */
	private static function stripped(mixed $value): mixed {
		if (is_array($value) === true) {
			return self::strip(exif: $value);
		}

		return $value;
	}//end stripped()

	/**
	 * The EXIF with `GPS` taken out of its `SectionsFound` list.
	 *
	 * @param array<string, mixed> $exif The EXIF.
	 *
	 * @return array<string, mixed>
	 */
	private static function withoutGpsSection(array $exif): array {
		if (is_string($exif['SectionsFound'] ?? null) === false) {
			return $exif;
		}

		$sections = array_map('trim', explode(',', $exif['SectionsFound']));
		$exif['SectionsFound'] = implode(', ', array_values(array_filter($sections, static fn (string $section): bool => $section !== 'GPS')));

		return $exif;
	}//end withoutGpsSection()
}//end class
