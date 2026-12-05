<?php

/**
 * OpenRegister WooReportController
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
 * @spec openspec/changes/rapportage-bi-export/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Controller;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Search\Controller\Support\ReportGenerationFailures;
use OCA\OpenRegister\Search\Service\Reporting\ReportRenderService;
use OCA\OpenRegister\Search\Service\Reporting\WooComplianceReport;
use OCA\OpenRegister\Search\Service\Reporting\WooReportFields;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IURLGenerator;
use Psr\Log\LoggerInterface;

/**
 * Serves the Woo compliance figures, annual report and publication package.
 *
 * @spec openspec/changes/rapportage-bi-export/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
 */
class WooReportController extends Controller {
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
	 * @param WooComplianceReport $report  Judges the documents and builds the answers.
	 * @param ReportRenderService $render  Writes the annual report.
	 * @param IURLGenerator       $urls    Builds each document's reference.
	 * @param LoggerInterface     $logger  Logs an unexpected failure.
	 */
	public function __construct(
		IRequest $request,
		private readonly WooComplianceReport $report,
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
	 * @spec openspec/changes/rapportage-bi-export/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
	 */
	public function compliance(): JSONResponse|DataDownloadResponse {
		$register = trim((string)$this->request->getParam('register', ''));
		$schema = trim((string)$this->request->getParam('schema', ''));
		$year = trim((string)$this->request->getParam('year', ''));
		$format = strtolower(trim((string)$this->request->getParam('format', 'json')));

		try {
			if ($register === '' || preg_match('/^\d{4}$/', $year) !== 1) {
				throw new InvalidArgumentException('`register` and `year` (YYYY) are required');
			}

			$fields = WooReportFields::fromParams(params: $this->request->getParams());
			return $this->answer(register: $register, schema: $schema, year: (int)$year, format: $format, fields: $fields);
		} catch (\Throwable $e) {
			return $this->failures->response(templateId: 'woo-compliance', error: $e);
		}
	}//end compliance()

	/**
	 * The answer in the asked format.
	 *
	 * @param string          $register The register's slug or id.
	 * @param string          $schema   The schema's slug or id, or empty.
	 * @param int             $year     The year.
	 * @param string          $format   The format.
	 * @param WooReportFields $fields   The field names.
	 *
	 * @return JSONResponse|DataDownloadResponse
	 *
	 * @throws InvalidArgumentException On an unknown format.
	 */
	private function answer(string $register, string $schema, int $year, string $format, WooReportFields $fields): JSONResponse|DataDownloadResponse {
		$today = new DateTimeImmutable('now');
		if ($format === 'json') {
			return new JSONResponse(
				$this->report->compliance(registerRef: $register, schemaRef: $schema, year: $year, fields: $fields, today: $today)
			);
		}

		if ($format === 'plooi') {
			$package = $this->report->publicationPackage(
				registerRef: $register,
				schemaRef: $schema,
				year: $year,
				fields: $fields,
				today: $today,
				reference: fn (string $reg, string $sch, string $id): string => $this->urls->linkToRouteAbsolute(
					AppIdentity::APP_ID.'.objects.show',
					['register' => $reg, 'schema' => $sch, 'id' => $id]
				)
			);

			return new DataDownloadResponse(
				data: (string)json_encode($package, (JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)),
				filename: sprintf('woo-publicatie_%s_%d.json', $package['register'], $year),
				contentType: 'application/json'
			);
		}

		if (in_array($format, self::REPORT_FORMATS, true) === false) {
			throw new InvalidArgumentException('`format` must be one of json, plooi, '.implode(', ', self::REPORT_FORMATS));
		}

		$content = $this->report->annualContent(registerRef: $register, schemaRef: $schema, year: $year, fields: $fields, today: $today);
		$rendered = $this->render->renderContent(content: $content, format: $format);

		return new DataDownloadResponse(data: $rendered['bytes'], filename: $rendered['filename'], contentType: $rendered['mime']);
	}//end answer()
}//end class
