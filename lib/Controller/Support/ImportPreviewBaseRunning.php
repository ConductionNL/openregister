<?php

/**
 * OpenRegister import preview base running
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

use OCA\OpenRegister\Service\Import\BaseImportRollback;
use OCA\OpenRegister\Service\Import\BaseImportRun;

/**
 * How a whole-base import runs and is rolled back.
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
 */
final class ImportPreviewBaseRunning {
	/**
	 * Bundle the services.
	 *
	 * @param BaseImportRun|null      $baseRun      Queues a confirmed whole-base import.
	 * @param BaseImportRollback|null $baseRollback Rolls a whole-base import back.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
	 */
	public function __construct(
		public readonly ?BaseImportRun $baseRun = null,
		public readonly ?BaseImportRollback $baseRollback = null,
	) {
	}//end __construct()
}//end class
