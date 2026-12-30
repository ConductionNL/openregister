<?php

/**
 * OpenRegister QualityController
 *
 * HTTP entry point for the read-only MDM quality surface: schema-scoped
 * quality statistics ({@see stats()}) and the lowest-quality object listing
 * ({@see index()}), both delegating to
 * {@see \OCA\OpenRegister\Service\Quality\QualityStatisticsService}. Neither
 * endpoint writes, re-scores, or merges — they read the already-materialised
 * `qualityScore` / `qualityStatus` fields via `ObjectService` (RBAC + tenant
 * scoped).
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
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
 * @spec openspec/changes/mdm-surface-api/tasks.md#task-2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Service\Quality\QualityListingRequest;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Quality\QualityListingWindow;
use OCA\OpenRegister\Service\Quality\QualityStatisticsReport;
use OCA\OpenRegister\Kernel\Contracts\Core\QualityStatisticsServiceInterface;
use DateTimeImmutable;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use RuntimeException;

class QualityController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest                          $request    The current request.
	 * @param QualityStatisticsServiceInterface $statistics Quality listing service.
	 * @param QualityStatisticsReport           $report     Renders the quality-statistics template on the report engine.
	 */
	public function __construct(
		IRequest $request,
		private readonly QualityStatisticsServiceInterface $statistics,
		private readonly QualityStatisticsReport $report,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Schema-scoped quality statistics: average, per-status buckets,
	 * a 10-bucket score histogram, and total, rendered by the report
	 * engine from the `quality-statistics` template over all time.
	 *
	 * @param string $register Register reference.
	 * @param string $schema Schema reference.
	 *
	 * @return JSONResponse JSON response with the statistics envelope.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
	 */
	public function stats(string $register, string $schema): JSONResponse {
		return $this->respond(
			query: fn (): array => $this->report->statisticsFor(
				register: $register,
				schema: $schema,
				today: new DateTimeImmutable('today')
			)
		);
	}//end stats()

	/**
	 * Lowest-quality object listing (worst-first by default). Accepts
	 * `qualityStatus` (filter), `sort` (`qualityScore`|`qualityStatus`),
	 * `order` (`asc`|`desc`), and `limit`/`offset` pagination params.
	 *
	 * @param string $register Register reference.
	 * @param string $schema Schema reference.
	 *
	 * @return JSONResponse JSON response with the paginated listing.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/changes/mdm-surface-api/tasks.md#task-2
	 */
	public function index(string $register, string $schema): JSONResponse {
		return $this->respond(query: fn (): array => $this->lowestQuality(register: $register, schema: $schema));
	}//end index()

	/**
	 * Query the lowest-quality listing with the request's filter, sort and page.
	 *
	 * @param string $register Register reference.
	 * @param string $schema Schema reference.
	 *
	 * @return array<string, mixed> The paginated listing.
	 */
	private function lowestQuality(string $register, string $schema): array {
		return $this->statistics->lowestQuality(
			request: new QualityListingRequest(
				register: $register,
				schema: $schema,
				qualityStatus: $this->qualityStatusParam(),
				window: new QualityListingWindow(
					sort: (string)$this->request->getParam('sort', 'qualityScore'),
					order: (string)$this->request->getParam('order', 'asc'),
					limit: $this->limitParam(),
					offset: max(0, (int)$this->request->getParam('offset', 0))
				)
			)
		);
	}//end lowestQuality()

	/**
	 * The optional `qualityStatus` filter, as a string when given.
	 *
	 * @return string|null The filter, or null when absent.
	 */
	private function qualityStatusParam(): ?string {
		$qualityStatus = $this->request->getParam('qualityStatus');
		if ($qualityStatus === null) {
			return null;
		}

		return (string)$qualityStatus;
	}//end qualityStatusParam()

	/**
	 * The page size, falling back to 20 when not positive.
	 *
	 * @return integer The page size.
	 */
	private function limitParam(): int {
		$limit = (int)$this->request->getParam('limit', 20);
		if ($limit <= 0) {
			return 20;
		}

		return $limit;
	}//end limitParam()

	/**
	 * Run a statistics query and translate its refusals to HTTP.
	 *
	 * @param callable():array $query The statistics query.
	 *
	 * @return JSONResponse The result, a 403 when not authorised, or a 404.
	 */
	private function respond(callable $query): JSONResponse {
		try {
			return new JSONResponse($query());
		} catch (NotAuthorizedException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		} catch (RuntimeException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		}
	}//end respond()
}//end class
