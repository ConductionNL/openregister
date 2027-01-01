<?php

/**
 * BaseImportParts: the collaborators a whole-base import run is built from.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

/**
 * Holds the schema writer, the table importer and the post steps of one import run.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
 */
class BaseImportParts {

	/**
	 * Writes the register and schemas.
	 *
	 * @var BaseSchemaWriter
	 */
	public readonly BaseSchemaWriter $schemaWriter;

	/**
	 * Imports each table.
	 *
	 * @var BaseTableImporter
	 */
	public readonly BaseTableImporter $tableImporter;

	/**
	 * Writes the history tables and views.
	 *
	 * @var BaseImportPostSteps
	 */
	public readonly BaseImportPostSteps $postSteps;

	/**
	 * Constructor.
	 *
	 * @param BaseImportRunServices $services The job records, the queue, the planner and the writers.
	 * @param BaseImportExtras|null $extras   Views, attachments and history writers; null where a test built the run without them.
	 */
	public function __construct(BaseImportRunServices $services, ?BaseImportExtras $extras=null) {
		$this->schemaWriter  = new BaseSchemaWriter(transfer: $services->writers->transfer, configurations: $services->writers->configurations);
		$this->tableImporter = new BaseTableImporter(services: $services, files: $extras?->files);
		$this->postSteps     = new BaseImportPostSteps(views: $extras?->views, history: $extras?->history);
	}//end __construct()
}//end class
