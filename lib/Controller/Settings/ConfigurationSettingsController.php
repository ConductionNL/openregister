<?php

/**
 * OpenRegister Configuration Settings Controller
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Controller
 * @package   OCA\OpenRegister\Controller\Settings
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Settings;

use Exception;
use OCA\OpenRegister\Controller\Support\ConfigurationSettingsControllerServices;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\AppSettingsInterface;
use OCA\OpenRegister\Service\Settings\RetentionBelowGovernmentFloorException;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Controller for system configuration settings.
 *
 * Handles:
 * - RBAC settings
 * - Organisation settings
 * - Multitenancy configuration
 * - Object settings
 * - Retention policies
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Settings
 */
class ConfigurationSettingsController extends Controller {
	/**
	 * Settings service.
	 *
	 * @var AppSettingsInterface
	 */
	private readonly AppSettingsInterface $settingsService;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request.
	 * @param ConfigurationSettingsControllerServices $services The controller's collaborators.
	 */
	public function __construct(
		IRequest $request,
		ConfigurationSettingsControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->settingsService = $services->settingsService;
		$this->logger = $services->logger;
	}//end __construct()

	/**
	 * Get RBAC settings only
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with RBAC settings
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function getRbacSettings(): JSONResponse {
		try {
			$data = $this->settingsService->getRbacSettingsOnly();
			return new JSONResponse(data: $data);
		} catch (Exception $e) {
			return $this->failure(action: __FUNCTION__, e: $e);
		}
	}//end getRbacSettings()

	/**
	 * Update RBAC settings only
	 *
	 * @return JSONResponse JSON response with updated RBAC settings
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function updateRbacSettings(): JSONResponse {
		try {
			$data = $this->request->getParams();
			$result = $this->settingsService->updateRbacSettingsOnly($data);
			return new JSONResponse(data: $result);
		} catch (Exception $e) {
			return $this->failure(action: __FUNCTION__, e: $e);
		}
	}//end updateRbacSettings()

	/**
	 * Get Organisation settings only
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with organisation settings
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 */
	public function getOrganisationSettings(): JSONResponse {
		try {
			$data = $this->settingsService->getOrganisationSettingsOnly();
			return new JSONResponse(data: $data);
		} catch (Exception $e) {
			return $this->failure(action: __FUNCTION__, e: $e);
		}
	}//end getOrganisationSettings()

	/**
	 * Update Organisation settings only
	 *
	 * @return JSONResponse JSON response with updated organisation settings
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function updateOrganisationSettings(): JSONResponse {
		try {
			$data = $this->request->getParams();
			$result = $this->settingsService->updateOrganisationSettingsOnly($data);
			return new JSONResponse(data: $result);
		} catch (Exception $e) {
			return $this->failure(action: __FUNCTION__, e: $e);
		}
	}//end updateOrganisationSettings()

	/**
	 * Get Multitenancy settings only
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with multitenancy settings
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 */
	public function getMultitenancySettings(): JSONResponse {
		try {
			$data = $this->settingsService->getMultitenancySettingsOnly();
			return new JSONResponse(data: $data);
		} catch (Exception $e) {
			return $this->failure(action: __FUNCTION__, e: $e);
		}
	}//end getMultitenancySettings()

	/**
	 * Update Multitenancy settings only
	 *
	 * @return JSONResponse JSON response with updated multitenancy settings
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function updateMultitenancySettings(): JSONResponse {
		try {
			$data = $this->request->getParams();
			$result = $this->settingsService->updateMultitenancySettingsOnly($data);
			return new JSONResponse(data: $result);
		} catch (Exception $e) {
			return $this->failure(action: __FUNCTION__, e: $e);
		}
	}//end updateMultitenancySettings()

	/**
	 * Get Object settings only
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with object settings
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	public function getObjectSettings(): JSONResponse {
		try {
			$settings = $this->settingsService->getObjectSettingsOnly();
			return new JSONResponse(data: ['success' => true, 'data' => $settings]);
		} catch (Exception $e) {
			return $this->objectSettingsFailure(action: __FUNCTION__, e: $e);
		}
	}//end getObjectSettings()

	/**
	 * Update Object Management settings
	 *
	 * @return JSONResponse JSON response with updated object settings
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function updateObjectSettings(): JSONResponse {
		try {
			$data = $this->withProviderId(data: $this->request->getParams());
			$result = $this->settingsService->updateObjectSettingsOnly($data);
			return new JSONResponse(
				data: ['success' => true, 'message' => 'Object settings updated successfully', 'data' => $result]
			);
		} catch (Exception $e) {
			return $this->objectSettingsFailure(action: __FUNCTION__, e: $e);
		}
	}//end updateObjectSettings()

	/**
	 * Replace the provider object the frontend sent with its id.
	 *
	 * @param array<string, mixed> $data The request parameters.
	 *
	 * @return array<string, mixed> The parameters with the provider id only.
	 */
	private function withProviderId(array $data): array {
		if (is_array($data['provider'] ?? null) === true) {
			$data['provider'] = $data['provider']['id'] ?? null;
		}

		return $data;
	}//end withProviderId()

	/**
	 * The 500 answer for an object settings read or write that threw.
	 *
	 * @param string    $action The controller action that failed.
	 * @param Exception $e      The exception.
	 *
	 * @return JSONResponse The failure.
	 */
	private function objectSettingsFailure(string $action, Exception $e): JSONResponse {
		$this->logFailure(action: $action, e: $e);
		return new JSONResponse(data: ['success' => false, 'error' => $e->getMessage()], statusCode: 500);
	}//end objectSettingsFailure()

	/**
	 * The 500 answer for a settings read or write that threw.
	 *
	 * @param string    $action The controller action that failed.
	 * @param Exception $e      The exception.
	 *
	 * @return JSONResponse The failure.
	 */
	private function failure(string $action, Exception $e): JSONResponse {
		$this->logFailure(action: $action, e: $e);
		return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: 500);
	}//end failure()

	/**
	 * Log a settings action that threw, so a 500 leaves a trace in the server log.
	 *
	 * @param string    $action The controller action that failed.
	 * @param Exception $e      The exception.
	 *
	 * @return void
	 */
	private function logFailure(string $action, Exception $e): void {
		$this->logger->error('[ConfigurationSettingsController] {action} failed', ['action' => $action, 'exception' => $e]);
	}//end logFailure()

	/**
	 * PATCH Object settings (delegates to updateObjectSettings)
	 *
	 * @return JSONResponse JSON response with patched object settings
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function patchObjectSettings(): JSONResponse {
		return $this->updateObjectSettings();
	}//end patchObjectSettings()

	/**
	 * Get Retention settings only
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with retention settings
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function getRetentionSettings(): JSONResponse {
		try {
			$data = $this->settingsService->getRetentionSettingsOnly();
			return new JSONResponse(data: $data);
		} catch (Exception $e) {
			return $this->failure(action: __FUNCTION__, e: $e);
		}
	}//end getRetentionSettings()

	/**
	 * Update Retention settings only
	 *
	 * @return JSONResponse JSON response with updated retention settings
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function updateRetentionSettings(): JSONResponse {
		try {
			$data = $this->request->getParams();
			$result = $this->settingsService->updateRetentionSettingsOnly($data);
			return new JSONResponse(data: $result);
		} catch (RetentionBelowGovernmentFloorException $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: Http::STATUS_BAD_REQUEST);
		} catch (Exception $e) {
			return $this->failure(action: __FUNCTION__, e: $e);
		}
	}//end updateRetentionSettings()

	/**
	 * Get archival settings (destruction scheduling, selectielijst, etc.)
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with archival settings
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function getArchivalSettings(): JSONResponse {
		try {
			$data = $this->settingsService->getArchivalSettingsOnly();
			return new JSONResponse(data: $data);
		} catch (Exception $e) {
			return $this->failure(action: __FUNCTION__, e: $e);
		}
	}//end getArchivalSettings()

	/**
	 * Update archival settings
	 *
	 * @return JSONResponse JSON response with updated archival settings
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function updateArchivalSettings(): JSONResponse {
		try {
			$data = $this->request->getParams();
			$result = $this->settingsService->updateArchivalSettingsOnly($data);
			return new JSONResponse(data: $result);
		} catch (Exception $e) {
			return $this->failure(action: __FUNCTION__, e: $e);
		}
	}//end updateArchivalSettings()
}//end class
