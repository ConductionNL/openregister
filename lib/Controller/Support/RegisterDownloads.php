<?php

/**
 * OpenRegister register downloads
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

use DateTime;
use Exception;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\ExportTooLargeException;
use OCA\OpenRegister\Exception\OfficeServerRequiredException;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectExportRequest;

/**
 * The files the registers controller hands out: exports and import templates.
 *
 * The controller finds the register and schema; this class renders them.
 *
 * @spec openspec/specs/export-pdf-format/spec.md
 */
final class RegisterDownloads {
	private const XLSX_MIME = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

	/**
	 * Keep the services the downloads read.
	 *
	 * @param RegistersControllerServices $services The controller's services, with the session for the current user.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md
	 */
	public function __construct(
		private readonly RegistersControllerServices $services,
	) {
	}//end __construct()

	/**
	 * A register's objects as an Excel download.
	 *
	 * @param Register $register The register.
	 *
	 * @return DataDownloadResponse The download.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md
	 */
	public function excel(Register $register): DataDownloadResponse {
		$spreadsheet = $this->services->exchange->transfer->get()->exportService->exportToExcel(
			request: new ObjectExportRequest(register: $register, currentUser: $this->services->session->userSession->getUser()),
		);
		$filename    = $this->stamped(stem: $register->getSlug() ?? 'register', extension: 'xlsx');
		return new DataDownloadResponse($this->xlsxBytes(spreadsheet: $spreadsheet), $filename, self::XLSX_MIME);
	}//end excel()

	/**
	 * One schema of a register as a CSV download.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return DataDownloadResponse The download.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md
	 */
	public function csv(Register $register, Schema $schema): DataDownloadResponse {
		$csv = $this->services->exchange->transfer->get()->exportService->exportToCsv(
			request: new ObjectExportRequest(register: $register, schema: $schema, currentUser: $this->services->session->userSession->getUser()),
		);
		$stem = $this->schemaStem(register: $register, schema: $schema);
		return new DataDownloadResponse($csv, $this->stamped(stem: $stem, extension: 'csv'), 'text/csv');
	}//end csv()

	/**
	 * One schema of a register as a PDF download.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return JSONResponse|DataDownloadResponse The download, or the refusal when the export is too large or needs an office server.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md
	 */
	public function pdf(Register $register, Schema $schema): JSONResponse|DataDownloadResponse {
		try {
			$pdf = $this->pdfOf(register: $register, schema: $schema);
		} catch (ExportTooLargeException $e) {
			return $this->tooLarge(refusal: $e);
		} catch (OfficeServerRequiredException $e) {
			return new JSONResponse(data: $e->toResponseData(), statusCode: OfficeServerRequiredException::HTTP_STATUS);
		}

		$stem = $this->schemaStem(register: $register, schema: $schema);
		return new DataDownloadResponse($pdf, $this->stamped(stem: $stem, extension: 'pdf'), 'application/pdf');
	}//end pdf()

	/**
	 * The schema's objects as a PDF, as the signed-in user may read them.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return string The PDF bytes.
	 *
	 * @throws ExportTooLargeException When the export is above the limit.
	 * @throws OfficeServerRequiredException When no office server renders the PDF.
	 */
	private function pdfOf(Register $register, Schema $schema): string {
		return $this->services->exchange->transfer->get()->exportService->exportToPdf(
			request: new ObjectExportRequest(
				register: $register,
				schema: $schema,
				currentUser: $this->services->session->userSession->getUser(),
			)
		);
	}//end pdfOf()

	/**
	 * A register's configuration as a JSON download.
	 *
	 * @param Register $register       The register.
	 * @param bool     $includeObjects Whether the export carries the register's objects.
	 *
	 * @return DataDownloadResponse The download.
	 *
	 * @throws Exception When the configuration cannot be encoded as JSON.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md
	 */
	public function configuration(Register $register, bool $includeObjects): DataDownloadResponse {
		$exportData  = $this->services->exchange->integrations->bundles->exportRegister(
			register: $register,
			includeObjects: $includeObjects
		);
		$jsonContent = json_encode($exportData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
		if ($jsonContent === false) {
			throw new Exception('Failed to encode register data to JSON');
		}

		$filename = $this->stamped(stem: $register->getSlug() ?? 'register', extension: 'json');
		return new DataDownloadResponse($jsonContent, $filename, 'application/json');
	}//end configuration()

	/**
	 * An empty CSV import template for a schema.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return DataDownloadResponse The download.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md
	 */
	public function templateCsv(Register $register, Schema $schema): DataDownloadResponse {
		$content = $this->services->exchange->transfer->get()->exportService->buildTemplateCsv(
			request: new ObjectExportRequest(register: $register, schema: $schema, currentUser: $this->services->session->userSession->getUser()),
		);
		return new DataDownloadResponse($content, $this->templateName(schema: $schema) . '.csv', 'text/csv');
	}//end templateCsv()

	/**
	 * An empty spreadsheet import template for a schema.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return DataDownloadResponse The download.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md
	 */
	public function templateXlsx(Register $register, Schema $schema): DataDownloadResponse {
		$spreadsheet = $this->services->exchange->transfer->get()->exportService->buildTemplateSpreadsheet(
			request: new ObjectExportRequest(register: $register, schema: $schema, currentUser: $this->services->session->userSession->getUser()),
		);
		$content     = $this->xlsxBytes(spreadsheet: $spreadsheet);
		return new DataDownloadResponse($content, $this->templateName(schema: $schema) . '.xlsx', self::XLSX_MIME);
	}//end templateXlsx()

	/**
	 * The answer to an export over the row limit.
	 *
	 * @param ExportTooLargeException $refusal The refusal.
	 *
	 * @return JSONResponse The answer.
	 */
	private function tooLarge(ExportTooLargeException $refusal): JSONResponse {
		return new JSONResponse(
			data: [
				'error'    => 'export_too_large',
				'message'  => $refusal->getMessage(),
				'rowCount' => $refusal->getRowCount(),
				'maxRows'  => $refusal->getMaxRows(),
			],
			statusCode: ExportTooLargeException::HTTP_STATUS
		);
	}//end tooLarge()

	/**
	 * The bytes of a spreadsheet as an xlsx file.
	 *
	 * @param Spreadsheet $spreadsheet The spreadsheet.
	 *
	 * @return string The bytes.
	 */
	private function xlsxBytes(Spreadsheet $spreadsheet): string {
		$writer = new Xlsx($spreadsheet);
		ob_start();
		$writer->save('php://output');
		return (string) ob_get_clean();
	}//end xlsxBytes()

	/**
	 * The name stem of a register and schema pair.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return string The stem.
	 */
	private function schemaStem(Register $register, Schema $schema): string {
		return ($register->getSlug() ?? 'register') . '_' . ($schema->getSlug() ?? 'schema');
	}//end schemaStem()

	/**
	 * A file name carrying the moment of the export.
	 *
	 * @param string $stem      The name stem.
	 * @param string $extension The extension.
	 *
	 * @return string The file name.
	 */
	private function stamped(string $stem, string $extension): string {
		return sprintf('%s_%s.%s', $stem, (new DateTime())->format('Y-m-d_His'), $extension);
	}//end stamped()

	/**
	 * The file name of a schema's import template, without extension.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return string The name.
	 */
	private function templateName(Schema $schema): string {
		return ($schema->getSlug() ?? 'schema') . '_template';
	}//end templateName()
}//end class
