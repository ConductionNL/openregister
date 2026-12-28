<?php

/**
 * OpenRegister TransparencyReportAnswers
 *
 * The Woo transparency report in a format the controller already checked:
 * `json` the compliance figures, `plooi` the publication package as a JSON
 * download, and any report format the annual report through the report writers.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Search\Controller\Support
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

namespace OCA\OpenRegister\Search\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Search\Service\Reporting\ReportRenderService;
use OCA\OpenRegister\Search\Service\Reporting\TransparencyComplianceReport;
use OCA\OpenRegister\Search\Service\Reporting\TransparencyReportRequest;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IURLGenerator;

/**
 * Builds the Woo transparency report answer in a known format.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
 */
final class TransparencyReportAnswers {
	/**
	 * Constructor.
	 *
	 * @param TransparencyComplianceReport $report Judges the documents and builds the answers.
	 * @param ReportRenderService          $render Writes the annual report.
	 * @param IURLGenerator                $urls   Builds each document's reference.
	 */
	public function __construct(
		private readonly TransparencyComplianceReport $report,
		private readonly ReportRenderService $render,
		private readonly IURLGenerator $urls,
	) {
	}//end __construct()

	/**
	 * The answer in the asked format, already checked to be a known one.
	 *
	 * @param TransparencyReportRequest $request The register, schema, year, field names and today.
	 * @param string                    $format  The format: json, plooi or a report format.
	 *
	 * @return JSONResponse|DataDownloadResponse
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
	 */
	public function answer(TransparencyReportRequest $request, string $format): JSONResponse|DataDownloadResponse {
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
