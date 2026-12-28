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
	 * The preview lifecycle.
	 *
	 * @var ImportPreviewServiceInterface
	 */
	public readonly ImportPreviewServiceInterface $service;

	/**
	 * The file reader, for hashing and staging.
	 *
	 * @var SourceRowReaderInterface
	 */
	public readonly SourceRowReaderInterface $reader;

	/**
	 * Plans the import of a whole base export.
	 *
	 * @var BaseImportPlanner|null
	 */
	public readonly ?BaseImportPlanner $basePlanner;

	/**
	 * Reads a running NocoDB base with a personal token.
	 *
	 * @var NocoDbConnection|null
	 */
	public readonly ?NocoDbConnection $baseConnection;

	/**
	 * Queues a confirmed whole-base import.
	 *
	 * @var BaseImportRun|null
	 */
	public readonly ?BaseImportRun $baseRun;

	/**
	 * Rolls a whole-base import back.
	 *
	 * @var BaseImportRollback|null
	 */
	public readonly ?BaseImportRollback $baseRollback;

	/**
	 * Bundle the services.
	 *
	 * @param ImportPreviewFiles $preview The preview lifecycle and the file reader.
	 * @param ImportPreviewBases $bases   The whole-base import services.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
	 */
	public function __construct(ImportPreviewFiles $preview, ImportPreviewBases $bases) {
		$this->service        = $preview->service;
		$this->reader         = $preview->reader;
		$this->basePlanner    = $bases->planning->basePlanner;
		$this->baseConnection = $bases->planning->baseConnection;
		$this->baseRun        = $bases->running->baseRun;
		$this->baseRollback   = $bases->running->baseRollback;
	}//end __construct()
}//end class
