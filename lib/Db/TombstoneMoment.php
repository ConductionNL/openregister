<?php

/**
 * TombstoneMoment: one source's tombstone pass, named by the source and the time it writes.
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

use DateTime;

/**
 * The source a tombstone pass runs for and the tombstone time it writes.
 *
 * The pass marks records with this time and then reads back the objects
 * tombstoned at exactly this time, so both calls take the same moment.
 *
 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
 */
final readonly class TombstoneMoment {
	/**
	 * Name a tombstone pass.
	 *
	 * @param int      $sourceId     The source.
	 * @param DateTime $tombstonedAt The tombstone time the pass writes.
	 */
	public function __construct(
		public int $sourceId,
		public DateTime $tombstonedAt,
	) {
	}//end __construct()
}//end class
