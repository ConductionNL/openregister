<?php

/**
 * IntegrationRegistryController: the integration registry table of the admin
 * page's Integrations tab.
 *
 * Administrators only: there is no NoAdminRequired attribute, so Nextcloud's
 * middleware refuses every other caller before this runs. The rows carry each
 * provider's health and auth status and the deep-links into OpenConnector,
 * which the public `/api/integrations` list keeps to administrators as well.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/admin-settings/spec.md#requirement-the-integration-registry-is-a-tab-of-the-page-not-a-second-admin-form
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Settings\IntegrationRegistryRows;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Serves the integration registry rows to the admin page.
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/admin-settings/spec.md#requirement-the-integration-registry-is-a-tab-of-the-page-not-a-second-admin-form
 */
class IntegrationRegistryController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param string                  $appName The app name.
	 * @param IRequest                $request The request.
	 * @param IntegrationRegistryRows $rows    The registry rows.
	 * @param LoggerInterface         $logger  The logger.
	 *
	 * @return void
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly IntegrationRegistryRows $rows,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * GET /api/settings/integrations: one row per registered provider.
	 *
	 * @return JSONResponse `{rows: [...]}` with 200, or `{message}` with 500 when the registry fails.
	 *
	 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/admin-settings/spec.md#requirement-the-integration-registry-is-a-tab-of-the-page-not-a-second-admin-form
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function index(): JSONResponse {
		try {
			return new JSONResponse(['rows' => $this->rows->rows()], Http::STATUS_OK);
		} catch (\Throwable $e) {
			$this->logger->error('[IntegrationRegistryController] index failed', ['exception' => $e]);
			return new JSONResponse(['message' => 'Failed to list integrations'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}//end index()
}//end class
