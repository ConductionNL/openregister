<?php

/**
 * OpenRegister HarvestCollision
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sync
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sync;

use OCA\OpenRegister\Db\Source;

/**
 * Where a harvested item collided: the source it came from and the local object it collided with.
 *
 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md#requirement-a-collision-follows-the-sources-strategy-or-a-decision-table-req-haf-007
 */
final readonly class HarvestCollision {

	/**
	 * Pair the source with the local object the collision concerns.
	 *
	 * @param Source      $source     The source the item came from.
	 * @param string|null $objectUuid The local object the collision concerns (null: none).
	 */
	public function __construct(
		public Source $source,
		public ?string $objectUuid,
	) {
	}//end __construct()
}//end class
