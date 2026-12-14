<?php

/**
 * OpenRegister RoundTripDates
 *
 * Stored datetimes in the form a save accepts back.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Merge
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-10-05-mdm-reverse-fk-source-resolution/tasks.md#3.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Merge;

/**
 * Stored datetimes in the form a save accepts back.
 *
 * A pure function with no state and no collaborators, reached by name from the
 * merge write paths (listed in phpmd.xml StaticAccess). Split out of
 * MergeService, whose normaliseRoundTripDates() delegates here.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Merge
 *
 * @spec openspec/changes/archive/2026-10-05-mdm-reverse-fk-source-resolution/tasks.md#3.2
 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
 */
final class RoundTripDates {

	/**
	 * Normalise OpenRegister's stored `YYYY-MM-DD HH:MM:SS` date-time strings
	 * back to ISO-8601 (`...T...+00:00`) before an object is re-saved. OR
	 * stores date-time values in a space-separated form that its OWN schema
	 * validation later rejects against the `date-time` format on a
	 * getObject → mutate → saveObject round-trip; a reverse-FK relink / recompute
	 * only mutates one field but re-persists the whole object, so it must
	 * normalise the untouched date fields or the save fails. Recurses into
	 * nested arrays; leaves all non-date strings untouched.
	 *
	 * @param array<string, mixed> $data Object payload.
	 *
	 * @return array<string, mixed> Payload with space-format dates converted to ISO.
	 *
	 * @spec openspec/changes/archive/2026-10-05-mdm-reverse-fk-source-resolution/tasks.md#3.2
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	public static function normalise(array $data): array {
		foreach ($data as $key => $value) {
			if (is_array($value) === true) {
				$data[$key] = self::normalise(data: $value);
				continue;
			}

			if (is_string($value) === true
				&& preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $value) === 1
			) {
				$data[$key] = str_replace(' ', 'T', $value) . '+00:00';
			}
		}

		return $data;
	}//end normalise()
}//end class
