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

		$value = ($decoded['deletedAt'] ?? $decoded['deleted'] ?? null);
		if ($value instanceof DateTimeInterface) {
			return DateTimeImmutable::createFromInterface($value);
		}

		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		try {
			return new DateTimeImmutable($value);
		} catch (Exception $e) {
			return null;
		}
	}//end of()
}//end class
