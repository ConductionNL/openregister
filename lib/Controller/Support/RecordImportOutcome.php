<?php

/**
 * What the record import endpoint writes the rows, exports the failures and reports progress with.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/widget-record-import/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Import\RecordImport\FailedRowExport;
use OCA\OpenRegister\Service\Import\RecordImport\ImportProgress;
use OCA\OpenRegister\Service\Import\RecordImport\RecordImportService;

/**
 * Bundles the import service, the failed-row export and the progress store: running an import and reporting on it.
 *
 * @spec openspec/specs/widget-record-import/spec.md
 */
final class RecordImportOutcome {

	/**
	 * Constructor.
	 *
	 * @param RecordImportService $importer Writes the rows.
	 * @param FailedRowExport     $failures Exports the failed rows.
	 * @param ImportProgress      $progress Where a running import reports the rows it has read.
	 *
	 * @spec openspec/specs/widget-record-import/spec.md
	 */
	public function __construct(
		public readonly RecordImportService $importer,
		public readonly FailedRowExport $failures,
		public readonly ImportProgress $progress,
	) {
	}//end __construct()
}//end class
