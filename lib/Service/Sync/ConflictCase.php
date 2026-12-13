<?php

/**
 * OpenRegister Conflict Case
 *
 * One sync record of a source, the case a resolution is asked for.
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

use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Db\SyncRecord;

/**
 * A source and one of its sync records.
 *
 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
 */
final readonly class ConflictCase {

	/**
	 * Constructor.
	 *
	 * @param Source     $source The source the record belongs to.
	 * @param SyncRecord $record The record.
	 */
	public function __construct(
		public Source $source,
		public SyncRecord $record,
	) {
	}//end __construct()
}//end class
