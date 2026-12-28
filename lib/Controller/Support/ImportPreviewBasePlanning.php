<?php

/**
 * OpenRegister import preview base planning
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Import\BaseImportPlanner;
use OCA\OpenRegister\Service\Import\NocoDbConnection;

/**
 * How a whole-base import is planned and read: the planner and the NocoDB connection.
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
 */
final class ImportPreviewBasePlanning {
	/**
	 * Bundle the services.
	 *
	 * @param BaseImportPlanner|null $basePlanner    Plans the import of a whole base export.
	 * @param NocoDbConnection|null  $baseConnection Reads a running NocoDB base with a personal token.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
	 */
	public function __construct(
		public readonly ?BaseImportPlanner $basePlanner = null,
		public readonly ?NocoDbConnection $baseConnection = null,
	) {
	}//end __construct()
}//end class
