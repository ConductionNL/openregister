<?php

/**
 * OpenRegister HarvestWriteTarget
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
 * Where a harvested item is written: the source whose target register and
 * schema receive it, and the local object it updates (null: a new object).
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */
final readonly class HarvestWriteTarget {

	/**
	 * Pair the source with the local object the write updates.
	 *
	 * @param Source      $source     The source (target register and schema).
	 * @param string|null $objectUuid The local object to update (null: create).
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	public function __construct(
		public Source $source,
		public ?string $objectUuid,
	) {
	}//end __construct()
}//end class
