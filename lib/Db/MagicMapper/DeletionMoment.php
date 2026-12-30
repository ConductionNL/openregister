<?php

/**
 * OpenRegister DeletionMoment
 *
 * The deletion moment a soft-delete marker records.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-statistics-name-the-top-deleters-and-the-oldest-deletion-from-the-same-walk
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use DateTimeImmutable;
use DateTimeInterface;
use Exception;

/**
 * Reads the deletion moment off a soft-delete marker.
 *
 * A class of static functions and nothing else (split out of DeletedFilter so
 * the trash statistics walk reaches it without static access to a filter with
 * state).
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-statistics-name-the-top-deleters-and-the-oldest-deletion-from-the-same-walk
 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md#task-3.2
 */
final class DeletionMoment {

	/**
	 * The deletion moment a marker records, or null when it records none.
	 *
	 * @param mixed $marker The JSON marker (`deletedAt`, or the older `deleted`), or a bare timestamp.
	 *
	 * @return DateTimeImmutable|null
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-statistics-name-the-top-deleters-and-the-oldest-deletion-from-the-same-walk
	 */
	public static function of(mixed $marker): ?DateTimeImmutable {
		$decoded = self::decode(marker: $marker);
		if ($decoded === null) {
			return null;
		}

		return self::moment(value: ($decoded['deletedAt'] ?? $decoded['deleted'] ?? null));
	}//end of()

	/**
	 * The marker as a map: a JSON string is decoded, a plain string is taken as the deletion date.
	 *
	 * @param mixed $marker The stored deleted marker.
	 *
	 * @return array|null The map, or null when the marker is none.
	 */
	private static function decode(mixed $marker): ?array {
		$decoded = $marker;
		if (is_string($marker) === true) {
			$decoded = json_decode($marker, true);
			if (is_array($decoded) === false) {
				$decoded = ['deletedAt' => $marker];
			}
		}

		if (is_array($decoded) === false) {
			return null;
		}

		return $decoded;
	}//end decode()

	/**
	 * A deletion moment from a date value.
	 *
	 * @param mixed $value A date object or a date string.
	 *
	 * @return DateTimeImmutable|null The moment, or null when the value is none.
	 */
	private static function moment(mixed $value): ?DateTimeImmutable {
		if ($value instanceof DateTimeInterface) {
			return DateTimeImmutable::createFromInterface($value);
		}

		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		return self::parse(value: $value);
	}//end moment()

	/**
	 * Parse a date string.
	 *
	 * @param string $value The date string.
	 *
	 * @return DateTimeImmutable|null The moment, or null when the string is not a date.
	 */
	private static function parse(string $value): ?DateTimeImmutable {
		try {
			return new DateTimeImmutable($value);
		} catch (Exception $e) {
			return null;
		}
	}//end parse()
}//end class
