<?php

/**
 * OpenRegister TransparencyReportController
 *
 * `GET /api/reports/woo-compliance`: Woo publication timeliness over one
 * register/schema and year, with the caller's rights. `format` picks the
 * answer: `json` (default) the compliance figures per category and in total,
 * `plooi` the publication package (a JSON download), and `pdf`, `html`,
 * `xlsx`, `ods` or `csv` the annual report through the report writers.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Search\Controller
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Controller;

use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Search\Controller\Support\ReportGenerationFailures;
use OCA\OpenRegister\Search\Service\Reporting\ReportRenderService;
use OCA\OpenRegister\Search\Service\Reporting\TransparencyComplianceReport;
use OCA\OpenRegister\Search\Service\Reporting\TransparencyReportFields;
use OCA\OpenRegister\Search\Service\Reporting\TransparencyReportRequest;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IURLGenerator;
use Psr\Log\LoggerInterface;

/**
 * Serves the Woo compliance figures, annual report and publication package.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
 */
class TransparencyReportController extends Controller {
	/**
	 * The annual report formats, through the report writers.
	 *
	 * @var list<string>
	 */
	private const REPORT_FORMATS = ['pdf', 'html', 'xlsx', 'ods', 'csv'];

	/**
	 * Maps a failure to its response.
	 *
	 * @var ReportGenerationFailures
	 */
	private readonly ReportGenerationFailures $failures;

	/**
	 * Constructor.
	 *
	 * @param IRequest            $request The current request.
	 * @param TransparencyComplianceReport $report  Judges the documents and builds the answers.
	 * @param ReportRenderService $render  Writes the annual report.
	 * @param IURLGenerator       $urls    Builds each document's reference.
	 * @param LoggerInterface     $logger  Logs an unexpected failure.
	 */
	public function __construct(
		IRequest $request,
		private readonly TransparencyComplianceReport $report,
		private readonly ReportRenderService $render,
		private readonly IURLGenerator $urls,
		LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->failures = new ReportGenerationFailures(logger: $logger);
	}//end __construct()

	/**
	 * Woo compliance over one register/schema and year.
	 *
	 * Reads `register` (required), `schema` (optional when the register has
	 * one schema), `year` (required), `format` and the field names
	 * `categoryField`, `publishedField`, `deadlineField`, `titleField`.
	 *
	 * @return JSONResponse|DataDownloadResponse 400 on a bad request, 403 when a field or the schema is not readable.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
	 */
	public function compliance(): JSONResponse|DataDownloadResponse {
		$register = trim((string)$this->request->getParam('register', ''));
		$year = trim((string)$this->request->getParam('year', ''));
		$format = strtolower(trim((string)$this->request->getParam('format', 'json')));

		if ($register === '' || preg_match('/^\d{4}$/', $year) !== 1) {
			return $this->failures->badRequest(message: '`register` and `year` (YYYY) are required');
		}

		try {
			return $this->checkedAnswer(request: $this->reportRequest(register: $register, year: (int)$year), format: $format);
		} catch (\Throwable $e) {
			return $this->failures->response(templateId: 'woo-compliance', error: $e);
		}
	}//end compliance()

	/**
	 * The report request for a register and year, with the schema and field names the request carries.
	 *
	 * @param string $register The register reference.
	 * @param int    $year     The reporting year.
	 *
	 * @return TransparencyReportRequest
	 *
	 * @throws \InvalidArgumentException When a field name is not valid.
	 */
	private function reportRequest(string $register, int $year): TransparencyReportRequest {
		$schema = trim((string)$this->request->getParam('schema', ''));
		$fields = TransparencyReportFields::fromParams(params: $this->request->getParams());

		return new TransparencyReportRequest(registerRef: $register, schemaRef: $schema, year: $year, fields: $fields);
	}//end reportRequest()

	/**
	 * The answer in the asked format, or a 400 when the format is not a known one.
	 *
	 * @param TransparencyReportRequest $request The register, schema, year, field names and today.
	 * @param string                    $format  The asked format.
	 *
	 * @return JSONResponse|DataDownloadResponse
	 */
	private function checkedAnswer(TransparencyReportRequest $request, string $format): JSONResponse|DataDownloadResponse {
		if (in_array($format, ['json', 'plooi', ...self::REPORT_FORMATS], true) === false) {
			return $this->failures->badRequest(message: '`format` must be one of json, plooi, '.implode(', ', self::REPORT_FORMATS));
		}

		return $this->answer(request: $request, format: $format);
	}//end checkedAnswer()

	/**
	 * The answer in the asked format, already checked to be a known one.
	 *
	 * @param TransparencyReportRequest $request The register, schema, year, field names and today.
	 * @param string                    $format  The format.
	 *
	 * @return JSONResponse|DataDownloadResponse
	 */
	private function answer(TransparencyReportRequest $request, string $format): JSONResponse|DataDownloadResponse {
		if ($format === 'json') {
			return new JSONResponse($this->report->compliance(request: $request));
		}

		if ($format === 'plooi') {
			return $this->plooiDownload(request: $request);
		}

		$content = $this->report->annualContent(request: $request);
		$rendered = $this->render->renderContent(content: $content, format: $format);

		return new DataDownloadResponse(data: $rendered['bytes'], filename: $rendered['filename'], contentType: $rendered['mime']);
	}//end answer()

	/**
	 * The publication package as a JSON download, each document referenced by its object URL.
	 *
	 * @param TransparencyReportRequest $request The register, schema, year, field names and today.
	 *
	 * @return DataDownloadResponse
	 */
	private function plooiDownload(TransparencyReportRequest $request): DataDownloadResponse {
		$package = $this->report->publicationPackage(
			request: $request,
			reference: fn (string $reg, string $sch, string $id): string => $this->urls->linkToRouteAbsolute(
				AppIdentity::APP_ID.'.objects.show',
				['register' => $reg, 'schema' => $sch, 'id' => $id]
			)
		);

		return new DataDownloadResponse(
			data: (string)json_encode($package, (JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)),
			filename: sprintf('woo-publicatie_%s_%d.json', $package['register'], $request->year),
			contentType: 'application/json'
		);
	}//end plooiDownload()
}//end class
