<?php

/**
 * OpenRegister Resolution Step
 *
 * A validated resolution about to be carried out: the action, a merge's field choices and the linked local object.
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

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * The validated action, a merge's field choices and the local object it applies to.
 *
 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
 */
final readonly class ResolutionStep {

	/**
	 * Constructor.
	 *
	 * @param string                $action One of SyncRecordResolver::ACTIONS.
	 * @param array<string, string> $fields A merge's field choices, property => local|harvested.
	 * @param ObjectEntity|null     $local  The linked local object, or null when there is none.
	 */
	public function __construct(
		public string $action,
		public array $fields,
		public ?ObjectEntity $local,
	) {
	}//end __construct()
}//end class
