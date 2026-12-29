<?php

/**
 * AuditChainWindow - one window of the hash chain over the live table and the archive
 *
 * An archived row keeps its id, so the chain is the rows of both tables in id
 * order. A window reads the next rows from each table and keeps the lowest ids
 * (design D-3), so one walk verifies the chain across the archive boundary.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/audit-trail-archive/specs/audit-trail-immutable/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

/**
 * Merges the live and archived rows of one chain window.
 */
final class AuditChainWindow {

	/**
	 * The live audit table.
	 *
	 * @var string
	 */
	public const LIVE = 'openregister_audit_trails';

	/**
	 * The audit archive table.
	 *
	 * @var string
	 */
	public const ARCHIVE = 'openregister_audit_trails_archive';

	/**
	 * Both lists merged by id, oldest first.
	 *
	 * Each list is already in id order and holds at most one window of rows, so
	 * the first window of the result is the next window of the whole chain.
	 *
	 * @param array<int, array<string, mixed>> $live    The next live rows.
	 * @param array<int, array<string, mixed>> $archive The next archived rows.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/audit-trail-archive/specs/audit-trail-immutable/spec.md
	 */
	public static function merge(array $live, array $archive): array {
		$rows = array_merge($archive, $live);
		usort($rows, static fn (array $left, array $right): int => ((int)$left['id'] <=> (int)$right['id']));

		return $rows;
	}//end merge()

	/**
	 * The highest archived id a window kept, or the walk's earlier boundary when it kept none.
	 *
	 * The merge keeps the lowest ids of both lists, so an archived row is in the
	 * window exactly when its id is not above the window's last id.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $reads   The `archive` rows the window read and the merged `window`.
	 * @param int|null                                        $current The boundary so far, or null.
	 *
	 * @return int|null
	 *
	 * @spec openspec/changes/audit-trail-archive/specs/audit-trail-immutable/spec.md
	 */
	public static function lastArchivedId(array $reads, ?int $current): ?int {
		$lastKept = self::lastId(rows: $reads['window']);
		if ($lastKept === null) {
			return $current;
		}

		$ids = self::idsUpTo(rows: $reads['archive'], lastKept: $lastKept);

		return array_reduce($ids, static fn (?int $carry, int $id): int => max(($carry ?? $id), $id), $current);
	}//end lastArchivedId()

	/**
	 * The id of a list's last row, or null for an empty list.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows.
	 *
	 * @return int|null
	 *
	 * @spec openspec/changes/audit-trail-archive/specs/audit-trail-immutable/spec.md
	 */
	private static function lastId(array $rows): ?int {
		if ($rows === []) {
			return null;
		}

		return (int)$rows[array_key_last($rows)]['id'];
	}//end lastId()

	/**
	 * The ids of the rows that are not above an id.
	 *
	 * @param array<int, array<string, mixed>> $rows     The rows.
	 * @param int                              $lastKept The highest id to keep.
	 *
	 * @return array<int, int>
	 *
	 * @spec openspec/changes/audit-trail-archive/specs/audit-trail-immutable/spec.md
	 */
	private static function idsUpTo(array $rows, int $lastKept): array {
		return array_filter(array_map(static fn (array $row): int => (int)$row['id'], $rows), static fn (int $id): bool => $id <= $lastKept);
	}//end idsUpTo()

	/**
	 * Of two candidate rows, the one with the higher id; either may be missing.
	 *
	 * @param array<string, mixed>|false $live    The live candidate, or false.
	 * @param array<string, mixed>|false $archive The archived candidate, or false.
	 *
	 * @return array<string, mixed>|false
	 *
	 * @spec openspec/changes/audit-trail-archive/specs/audit-trail-immutable/spec.md
	 */
	public static function latest(array|false $live, array|false $archive): array|false {
		if ($archive === false) {
			return $live;
		}

		if ($live === false || (int)$archive['id'] > (int)$live['id']) {
			return $archive;
		}

		return $live;
	}//end latest()
}//end class
