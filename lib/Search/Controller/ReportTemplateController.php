<?php

/**
 * Report template controller: generates a report from a template.
 *
 *   POST /api/reports/generate
 *   {"templateId": "<uuid>", "dateRange": {"from": "2026-01-01", "to": "2026-12-31"}, "format": "pdf"}
 *
 * `year` may stand in for `dateRange` (the calendar year). The response is
 * the rendered file as a download, or, for `format=json`, the report as the
 * response body (the shape is in the rapportage-bi-export spec). The template is loaded with the caller's
 * rights and every section counts with them; a section the caller may not
 * read refuses the whole report (403) rather than leaving it out.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Search\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Controller;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Search\Controller\Support\ReportGenerationFailures;
use OCA\OpenRegister\Search\Controller\Support\ReportsControllerServices;
use OCA\OpenRegister\Search\Service\Reporting\ReportFiscalYear;
use OCA\OpenRegister\Search\Service\Reporting\ReportParameters;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use OCA\OpenRegister\Service\Resilience\Sheddable;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * REST endpoint that renders a report template over a period.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) It joins the request, the template loader, the parameters and the generator.
 */
class ReportTemplateController extends Controller {
	/**
	 * Answers a generation that failed.
	 *
	 * @var ReportGenerationFailures
	 */
	private readonly ReportGenerationFailures $failures;

	/**
	 * Constructor.
	 *
	 * @param IRequest                  $request   The current request.
	 * @param ReportTemplateGenerator   $generator Generates the report.
	 * @param ReportsControllerServices $services  The template loader and the logger.
	 */
	public function __construct(
		IRequest $request,
		private readonly ReportTemplateGenerator $generator,
		private readonly ReportsControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

		$this->failures = new ReportGenerationFailures(logger: $services->logger);
	}//end __construct()

	/**
	 * POST /api/reports/generate: render a template over a period.
	 *
	 * @return DataDownloadResponse|JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	#[Sheddable]
	public function generate() {
		$templateId = trim((string)$this->request->getParam(key: 'templateId', default: ''));
		if ($templateId === '') {
			return new JSONResponse(data: ['error' => '`templateId` is required'], statusCode: Http::STATUS_BAD_REQUEST);
		}

		$format = strtolower((string)$this->request->getParam(key: 'format', default: 'pdf'));
		try {
			return $this->renderedResponse(rendered: $this->rendered(templateId: $templateId, format: $format), format: $format);
		} catch (\Throwable $e) {
			return $this->failures->response(templateId: $templateId, error: $e);
		}
	}//end generate()

	/**
	 * The rendered report as a response: its figures as JSON, or the file as a download.
	 *
	 * @param array{bytes: string, filename: string, mime: string} $rendered The rendered report.
	 * @param string                                               $format   The output format.
	 *
	 * @return JSONResponse|DataDownloadResponse
	 *
	 * @throws \JsonException When a JSON report does not decode.
	 */
	private function renderedResponse(array $rendered, string $format): JSONResponse|DataDownloadResponse {
		if ($format === 'json') {
			// A screen or a widget reads the figures straight from the body.
			return new JSONResponse(data: json_decode($rendered['bytes'], true, 512, JSON_THROW_ON_ERROR));
		}

		return new DataDownloadResponse(data: $rendered['bytes'], filename: $rendered['filename'], contentType: $rendered['mime']);
	}//end renderedResponse()

	/**
	 * Render a template, with the sent parameter values and period, in a format.
	 *
	 * @param string $templateId Numeric id, uuid or slug.
	 * @param string $format     The output format.
	 *
	 * @return array{bytes: string, filename: string, mime: string} The rendered report.
	 */
	private function rendered(string $templateId, string $format): array {
		$template = $this->boundTemplate(identifier: $templateId);

		return $this->generator->generate(template: $template, period: $this->period(template: $template), format: $format);
	}//end rendered()

	/**
	 * The template with the sent parameter values bound into its filters.
	 *
	 * @param string $identifier Numeric id, uuid or slug.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When `parameters` is not a map or a value is refused.
	 * @throws DoesNotExistException When the caller cannot see the template or it does not exist.
	 */
	private function boundTemplate(string $identifier): array {
		$values = $this->request->getParam(key: 'parameters', default: []);
		if (is_array($values) === false) {
			throw new InvalidArgumentException('`parameters` MUST be a map of parameter name to value');
		}

		return (new ReportParameters())->bind(template: $this->templateData(identifier: $identifier), values: $values);
	}//end boundTemplate()

	/**
	 * The requested period: `dateRange.from`/`to`, else the `fiscalYear` on the
	 * template's `fiscalYearStart` month, else the calendar `year`.
	 *
	 * @param array<string, mixed> $template The template, for its fiscal year start.
	 *
	 * @return ReportPeriod
	 *
	 * @throws InvalidArgumentException When none is given or a bound is invalid.
	 *
	 * @spec openspec/changes/report-period-options/specs/rapportage-bi-export/spec.md#requirement-a-report-template-may-use-the-previous-period-several-years-and-a-fiscal-year
	 */
	private function period(array $template): ReportPeriod {
		$range = $this->request->getParam(key: 'dateRange');
		if (is_array($range) === true) {
			return new ReportPeriod(from: (string)($range['from'] ?? ''), to: (string)($range['to'] ?? ''));
		}

		$fiscal = (string)$this->request->getParam(key: 'fiscalYear', default: '');
		if (preg_match('/^\d{4}$/', $fiscal) === 1) {
			return (new ReportFiscalYear(startMonth: (int)($template['fiscalYearStart'] ?? 1)))->period(year: (int)$fiscal);
		}

		$year = (string)$this->request->getParam(key: 'year', default: '');
		if (preg_match('/^\d{4}$/', $year) === 1) {
			return new ReportPeriod(from: $year . '-01-01', to: $year . '-12-31');
		}

		throw new InvalidArgumentException('`dateRange` ({from, to}) or `year` is required');
	}//end period()

	/**
	 * Load the template's data with the caller's rights.
	 *
	 * @param string $identifier Numeric id, uuid or slug.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws DoesNotExistException When the caller cannot see it or it does not exist.
	 */
	private function templateData(string $identifier): array {
		$arg = $identifier;
		if (ctype_digit($identifier) === true) {
			$arg = (int)$identifier;
		}

		$data = $this->services->objectMapper->find($arg)->getObject();

		return $data;
	}//end templateData()

}//end class
