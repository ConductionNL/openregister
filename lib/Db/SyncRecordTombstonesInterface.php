<?php

/**
 * SyncRecordTombstonesInterface: the tombstone writes and reads of the sync records table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

/**
 * Tombstone bookkeeping of a source's sync records after a complete harvest run.
 *
 * Callers reach it through SyncRecordMapperInterface::tombstones().
 */
interface SyncRecordTombstonesInterface {
	/**
	 * Tombstone every external id of a source a complete run did not see, and clear the tombstone of those it did.
	 *
	 * @param TombstoneMoment     $moment  The source and the tombstone time.
	 * @param array<string, true> $seenIds External ids the run saw, as keys.
	 *
	 * @return int How many external ids were newly tombstoned.
	 *
	 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
	 */
	public function markTombstones(TombstoneMoment $moment, array $seenIds): int;

	/**
	 * The object uuids of a source's records tombstoned at one moment.
	 *
	 * @param TombstoneMoment $moment The source and the tombstone time the pass wrote.
	 *
	 * @return list<string> The linked object uuids, without duplicates.
	 *
	 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
	 */
	public function objectUuidsTombstonedAt(TombstoneMoment $moment): array;
}//end interface
