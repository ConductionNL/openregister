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
	 * The first `$limit` rows of both lists by id, oldest first.
	 *
	 * Each list is already in id order and holds at most `$limit` rows, so
	 * the rows kept are exactly the next `$limit` rows of the whole chain.
	 *
	 * @param array<int, array<string, mixed>> $live    The next live rows.
	 * @param array<int, array<string, mixed>> $archive The next archived rows.
	 * @param int                              $limit   The window's size.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function merge(array $live, array $archive, int $limit): array {
		if ($archive === []) {
			return $live;
		}

		$rows = array_merge($archive, $live);
		usort($rows, static fn (array $left, array $right): int => ((int)$left['id'] <=> (int)$right['id']));

		return array_slice($rows, 0, $limit);
	}//end merge()

	/**
	 * The highest archived id a window kept, or the walk's earlier boundary when it kept none.
	 *
	 * The merge keeps the lowest ids of both lists, so an archived row is in the
	 * window exactly when its id is not above the window's last id.
	 *
	 * @param array<int, array<string, mixed>> $archive The archived rows the window read.
	 * @param array<int, array<string, mixed>> $window  The merged window.
	 * @param int|null                         $current The boundary so far, or null.
	 *
	 * @return int|null
	 */
	public static function lastArchivedId(array $archive, array $window, ?int $current): ?int {
		if ($archive === [] || $window === []) {
			return $current;
		}

		$lastKept = (int)$window[array_key_last($window)]['id'];
		foreach ($archive as $row) {
			$id = (int)$row['id'];
			if ($id <= $lastKept && ($current === null || $id > $current)) {
				$current = $id;
			}
		}

		return $current;
	}//end lastArchivedId()

	/**
	 * Of two candidate rows, the one with the higher id; either may be missing.
	 *
	 * @param array<string, mixed>|false $live    The live candidate, or false.
	 * @param array<string, mixed>|false $archive The archived candidate, or false.
	 *
	 * @return array<string, mixed>|false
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
