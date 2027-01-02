<?php

/**
 * Report template controller: generates a report from a template.
 *
 *   POST /api/reports/generate
 *   {"templateId": "<uuid>", "dateRange": {"from": "2026-01-01", "to": "2026-12-31"}, "format": "pdf"}
 *
 * `year` may stand in for `dateRange` (the calendar year), and flat `from`
 * and `to` may too, for a widget whose params carry the dashboard's dates.
 * The response is the rendered file as a download, or, for `format=json`, the
 * report as the response body (the shape is in the rapportage-bi-export spec).
 * With `section` (a section key or position) a json request answers that one
 * section, which is how a dashboard widget's `endpointSource` reads a template.
 * A json render is kept for a minute per reader in the report cache, and the
 * `X-OR-Cache` header says whether it was a hit. The template is loaded with the caller's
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
use OCA\OpenRegister\Search\Service\Reporting\ReportJsonCache;
use OCA\OpenRegister\Search\Service\Reporting\ReportJsonSection;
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
	 * @param ReportJsonCache           $cache     Keeps json renders for a widget's repeated reads.
	 */
	public function __construct(
		IRequest $request,
		private readonly ReportTemplateGenerator $generator,
		private readonly ReportsControllerServices $services,
		private readonly ReportJsonCache $cache,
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

		return $this->render(templateId: $templateId, format: strtolower((string)$this->request->getParam(key: 'format', default: 'pdf')));
	}//end generate()

	/**
	 * Render the template over its period: the figures as JSON, else the file as a download, or the failure's answer.
	 *
	 * @param string $templateId The template's numeric id, uuid or slug.
	 * @param string $format     The output format, lowercased.
	 *
	 * @return DataDownloadResponse|JSONResponse
	 */
	private function render(string $templateId, string $format): DataDownloadResponse|JSONResponse {
		try {
			$template = $this->boundTemplate(identifier: $templateId);
			$period = $this->period(template: $template);
			if ($format === 'json') {
				// A screen or a widget reads the figures straight from the body.
				return $this->jsonAnswer(template: $template, period: $period);
			}

			$rendered = $this->generator->generate(template: $template, period: $period, format: $format);
		} catch (\Throwable $e) {
			return $this->failures->response(templateId: $templateId, error: $e);
		}

		return new DataDownloadResponse(data: $rendered['bytes'], filename: $rendered['filename'], contentType: $rendered['mime']);
	}//end render()

	/**
	 * The json report, or the one section asked for, from the report cache when it holds it
	 * (a `fresh` request skips the read and refreshes the kept render).
	 *
	 * @param array<string, mixed> $template The bound template.
	 * @param ReportPeriod         $period   The period.
	 *
	 * @return JSONResponse
	 *
	 * @throws \JsonException When the render is not valid json.
	 */
	private function jsonAnswer(array $template, ReportPeriod $period): JSONResponse {
		$key      = $this->cache->key(template: $template, period: $period);
		$fresh    = filter_var($this->request->getParam(key: 'fresh', default: false), FILTER_VALIDATE_BOOLEAN);
		$document = ($fresh === true) ? null : $this->cache->get(key: $key);
		$state    = 'hit';
		if ($document === null) {
			$state = ($fresh === true) ? 'fresh' : 'miss';
			$rendered = $this->generator->generate(template: $template, period: $period, format: 'json');
			$document = json_decode($rendered['bytes'], true, 512, JSON_THROW_ON_ERROR);
			$this->cache->set(key: $key, document: $document);
		}

		$response = $this->sectionAnswer(document: $document);
		$response->addHeader('X-OR-Cache', $state);
		return $response;
	}//end jsonAnswer()

	/**
	 * The whole document, or only the section the `section` parameter names, in the comparison `period` names (404 when there is none).
	 *
	 * @param array<string, mixed> $document The json report.
	 *
	 * @return JSONResponse
	 */
	private function sectionAnswer(array $document): JSONResponse {
		$wanted = trim((string)$this->request->getParam(key: 'section', default: ''));
		if ($wanted === '') {
			return new JSONResponse(data: $document);
		}

		$period  = trim((string)$this->request->getParam(key: 'period', default: ''));
		$section = (new ReportJsonSection(period: $period))->pick(document: $document, wanted: $wanted);
		if ($section === null) {
			return new JSONResponse(data: ['error' => $this->missingSection(wanted: $wanted, period: $period)], statusCode: Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse(data: $section);
	}//end sectionAnswer()

	/**
	 * The 404 message for a section the report does not have, naming the period when one was asked.
	 *
	 * @param string $wanted The section key or position.
	 * @param string $period The comparison asked for, or ''.
	 *
	 * @return string
	 */
	private function missingSection(string $wanted, string $period): string {
		if ($period === '') {
			return 'The report has no section ' . $wanted;
		}

		return 'The report has no section ' . $wanted . ' for the period ' . $period;
	}//end missingSection()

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
	 * template's `fiscalYearStart` month, else flat `from`/`to`, else the calendar `year`.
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

		$plain = $this->plainPeriod();
		if ($plain !== null) {
			return $plain;
		}

		throw new InvalidArgumentException('`dateRange` ({from, to}), `from` and `to`, or `year` is required');
	}//end period()

	/**
	 * The period from flat `from`/`to` (a widget's params), else from the calendar `year`; null when neither is sent.
	 *
	 * @return ReportPeriod|null
	 *
	 * @throws InvalidArgumentException When a bound is invalid.
	 */
	private function plainPeriod(): ?ReportPeriod {
		$from = (string)$this->request->getParam(key: 'from', default: '');
		if ($from !== '') {
			return new ReportPeriod(from: $from, to: (string)$this->request->getParam(key: 'to', default: ''));
		}

		$year = (string)$this->request->getParam(key: 'year', default: '');
		if (preg_match('/^\d{4}$/', $year) === 1) {
			return new ReportPeriod(from: $year . '-01-01', to: $year . '-12-31');
		}

		return null;
	}//end plainPeriod()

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
