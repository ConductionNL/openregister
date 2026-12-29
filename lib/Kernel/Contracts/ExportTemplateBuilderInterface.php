<?php

/**
 * ExportTemplateBuilderInterface: build an empty import template for a schema.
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
 * Builds the empty CSV and spreadsheet import templates of a schema: the header row only. One role of ObjectExporterInterface.
 */
interface ExportTemplateBuilderInterface {

	/**
	 * Render an empty CSV import template for a schema
	 *
	 * Emits a UTF-8 BOM-prefixed CSV string containing only the header row
	 * derived from the schema's properties. Mirrors the BOM convention used
	 * by the export pipeline so Excel opens the file with the correct encoding.
	 *
	 * @param ObjectExportRequest $request The register context, the schema whose property keys become the header row (required), and the user (admin
	 *                                     metadata columns).
	 *
	 * @return string CSV content with a UTF-8 BOM prefix and a single header row
	 *
	 * @throws \InvalidArgumentException When the request names no schema.
	 */
	public function buildTemplateCsv(ObjectExportRequest $request): string;

	/**
	 * Build an empty import template spreadsheet for a schema
	 *
	 * Generates a spreadsheet that contains only the header row derived from the
	 * schema's properties (the same headers `exportToExcel` would emit), with no
	 * data rows. The returned spreadsheet can be written to either XLSX or CSV.
	 *
	 * @param ObjectExportRequest $request The register context (translation columns), the schema whose property keys become the header row
	 *                                     (required), and the user (admin metadata columns).
	 *
	 * @return Spreadsheet Spreadsheet with a single sheet containing only header cells
	 *
	 * @throws \InvalidArgumentException When the request names no schema.
	 */
	public function buildTemplateSpreadsheet(ObjectExportRequest $request): Spreadsheet;
}//end interface
