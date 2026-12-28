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
			if (str_starts_with(haystack: (string) $key, needle: 'GPS') === true) {
				continue;
			}

			if (is_array($value) === true) {
				$value = self::strip(exif: $value);
			}

			$kept[$key] = $value;
		}

		if (isset($kept['SectionsFound']) === true && is_string($kept['SectionsFound']) === true) {
			$sections = array_map('trim', explode(',', $kept['SectionsFound']));
			$kept['SectionsFound'] = implode(', ', array_values(array_filter($sections, static fn (string $section): bool => $section !== 'GPS')));
		}

		return $kept;
	}//end strip()
}//end class
