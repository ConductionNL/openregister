<?php

/**
 * OpenRegister Sync Queue Filter
 *
 * Which records of a source's queue a caller sees.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sync
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sync;

/**
 * The status a queue read is narrowed to, and whether the caller sees every record.
 *
 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
 */
final readonly class SyncQueueFilter {

	/**
	 * Constructor.
	 *
	 * @param string|null $status  Only records in this status, or null for all.
	 * @param bool        $isAdmin Whether the caller sees every record; otherwise only those whose object they may update.
	 */
	public function __construct(
		public ?string $status=null,
		public bool $isAdmin=false,
	) {
	}//end __construct()
}//end class
