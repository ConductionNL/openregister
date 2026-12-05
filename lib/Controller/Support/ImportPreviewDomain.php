<?php

/**
 * OpenRegister import preview domain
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
use OCA\OpenRegister\Service\Import\BaseImportRollback;
use OCA\OpenRegister\Service\Import\BaseImportRun;
use OCA\OpenRegister\Service\Import\NocoDbConnection;

use OCA\OpenRegister\Service\Import\ImportPreviewServiceInterface;
use OCA\OpenRegister\Service\Import\SourceRowReaderInterface;

/**
 * The domain services of the import preview API.
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
 */
final class ImportPreviewDomain {
	/**
	 * Bundle the services.
	 *
	 * @param ImportPreviewServiceInterface $service The preview lifecycle.
	 * @param SourceRowReaderInterface      $reader  The file reader, for hashing and staging.
	 * @param BaseImportPlanner|null $basePlanner Plans the import of a whole base export.
	 * @param BaseImportRun|null     $baseRun     Queues a confirmed whole-base import.
	 * @param BaseImportRollback|null $baseRollback Rolls a whole-base import back.
	 * @param NocoDbConnection|null   $baseConnection Reads a running NocoDB base with a personal token.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
	 */
	public function __construct(
		public readonly ImportPreviewServiceInterface $service,
		public readonly SourceRowReaderInterface $reader,
		public readonly ?BaseImportPlanner $basePlanner = null,
		public readonly ?BaseImportRun $baseRun = null,
		public readonly ?BaseImportRollback $baseRollback = null,
		public readonly ?NocoDbConnection $baseConnection = null,
	) {
	}//end __construct()
}//end class
