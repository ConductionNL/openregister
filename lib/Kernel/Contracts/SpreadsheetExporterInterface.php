<?php

/**
 * SpreadsheetExporterInterface: export the objects of a register and schema as a workbook.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectExportRequest;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * Exports the objects of a register and schema as a workbook, which the caller writes as xlsx or ods. One role of ObjectExporterInterface.
 */
interface SpreadsheetExporterInterface {

	/**
	 * Export data to Excel format
	 *
	 * @param ObjectExportRequest $request The register, schema, filters and user (permission checks) of the export.
	 *
	 * @return Spreadsheet
	 */
	public function exportToExcel(ObjectExportRequest $request): Spreadsheet;
}//end interface
