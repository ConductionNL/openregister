<?php

/**
 * The export of a caller without a session: the public principal's own, paged path.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Export\ExportPage;
use OCA\OpenRegister\Service\Export\ExportRequest;
use OCA\OpenRegister\Service\Export\ExportRightServiceInterface;
use OCA\OpenRegister\Service\Export\PublicExportService;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The public export: the schema's grant must name `public`, only open formats are
 * written, and one bounded page leaves per response (design D-2 to D-4).
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class PublicObjectExport {

	/**
	 * Constructor.
	 *
	 * @param ExportServiceLookup $lookup Resolves the public export service.
	 */
	public function __construct(
		private readonly ExportServiceLookup $lookup,
	) {
	}//end __construct()

	/**
	 * One page of the export for the public principal, or its refusal.
	 *
	 * @param ObjectExport $export What to export.
	 * @param ExportCall   $call   The requested format and URI.
	 *
	 * @return DataDownloadResponse|JSONResponse The page, or the refusal.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function export(ObjectExport $export, ExportCall $call): DataDownloadResponse|JSONResponse {
		$service = $this->service();
		// No service, no export: the grant check lives there.
		if ($service === null) {
			return self::serviceUnavailable();
		}

		$format = (string)$call->format();
		$result = $service->export(request: self::request(export: $export), format: $format);
		if ($result->content === null) {
			return new JSONResponse(data: $result->refusalBody(), statusCode: $result->statusCode());
		}

		$headers = $result->headers(requestUri: $call->requestUri());
		return self::withHeaders(response: $export->download(format: $format, content: $result->content), headers: $headers);
	}//end export()

	/**
	 * The public export service, or null (logged) when it cannot be resolved.
	 *
	 * @return PublicExportService|null The service.
	 */
	private function service(): ?PublicExportService {
		$service = $this->lookup->find(
			class: PublicExportService::class,
			failure: '[ObjectExportController] Public export service unresolvable, refusing the export'
		);
		if ($service instanceof PublicExportService) {
			return $service;
		}

		return null;
	}//end service()

	/**
	 * The 503 answer when the public export service cannot be resolved.
	 *
	 * @return JSONResponse The answer.
	 */
	private static function serviceUnavailable(): JSONResponse {
		return new JSONResponse(
			data: ['error' => 'EXPORT_REFUSED', 'verb' => ExportRightServiceInterface::ACTION, 'rule' => 'right-service-unavailable'],
			statusCode: 503
		);
	}//end serviceUnavailable()

	/**
	 * The public export request: the export's filters and the requested page.
	 *
	 * @param ObjectExport $export What to export.
	 *
	 * @return ExportRequest The request.
	 */
	private static function request(ObjectExport $export): ExportRequest {
		return (new ExportRequest(register: $export->register, schema: $export->schema, filters: $export->filters))
			->withPage(page: ExportPage::publicFrom(requested: ($export->filters['_page'] ?? null)));
	}//end request()

	/**
	 * The page's paging headers on the download.
	 *
	 * @param DataDownloadResponse  $response The download.
	 * @param array<string, string> $headers  The paging headers.
	 *
	 * @return DataDownloadResponse The download with headers.
	 */
	private static function withHeaders(DataDownloadResponse $response, array $headers): DataDownloadResponse {
		foreach ($headers as $name => $value) {
			$response->addHeader($name, $value);
		}

		return $response;
	}//end withHeaders()
}//end class
