<?php

/**
 * The figures of the Monitoring tab on the OpenRegister admin page.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/production-observability/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Observability\MonitoringOverview;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Administrator-only: the method declares no `#[NoAdminRequired]`, so Nextcloud
 * refuses a non-administrator with 403 before this controller is built.
 *
 * @spec openspec/changes/production-observability/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
 */
class MonitoringController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest           $request  The request.
	 * @param MonitoringOverview $overview The figures.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly MonitoringOverview $overview,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * GET /api/monitoring: the last request window with the alert thresholds, the
	 * content totals and how the metrics endpoint is reached.
	 *
	 * @return JSONResponse The figures.
	 *
	 * @auth admin-only declares no NoAdminRequired attribute, so the middleware
	 *       refuses a non-administrator before this controller is built. A read
	 *       without side effects, so no CSRF token is required.
	 *
	 * @spec openspec/changes/production-observability/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
	 */
	#[NoCSRFRequired]
	public function index(): JSONResponse {
		return new JSONResponse(data: $this->overview->summary());
	}//end index()
}//end class
