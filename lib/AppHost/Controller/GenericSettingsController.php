<?php

/**
 * OpenRegister AppHost — Generic Settings Controller
 *
 * Engine-owned settings API (index/create/load) delegating to
 * {@see \OCA\OpenRegister\AppHost\Service\AppHostSettingsService}. A leaf app
 * aliases its conventional `OCA\{App}\Controller\SettingsController` here.
 *
 * Auth posture is owned here and preserves the bespoke fleet behaviour exactly:
 *   - `index()` is `#[NoAdminRequired]` BUT strips admin-sensitive fields
 *     (the register binding) for non-admin callers, so the register UUID is
 *     never exposed to regular authenticated users (ADR-005 / IDOR-safe).
 *   - `create()` and `load()` carry NO no-admin attribute → Nextcloud's
 *     default full-admin requirement applies; only admins may mutate config
 *     or trigger a (re)import.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\AppHost\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost\Controller;

use OCA\OpenRegister\AppHost\Service\AppHostSettingsService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCA\OpenRegister\AppHost\Exception\FeatureToggleRefusedException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Generic settings controller for AppHost-adopting apps.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/changes/apphost-boilerplate-controllers/tasks.md#task-1.3
 */
class GenericSettingsController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param string $appName The calling (leaf) app id.
	 * @param IRequest $request HTTP request.
	 * @param AppHostSettingsService $settingsService Generic settings service bound to this app.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly AppHostSettingsService $settingsService,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * Retrieve all current settings.
	 *
	 * Admin-sensitive fields (the register binding) are stripped for non-admin
	 * users so the register UUID is not exposed to regular authenticated users.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/apphost-boilerplate-controllers/tasks.md#task-1.3
	 */
	#[NoAdminRequired]
	public function index(): JSONResponse {
		$settings = $this->settingsService->getSettings();
		$isAdmin = ($settings['isAdmin'] ?? false);

		if ($isAdmin === false) {
			unset($settings['register']);
		}

		return new JSONResponse(array_merge($settings, $this->settingsService->featureSettings()));
	}//end index()

	/**
	 * Update settings with the provided data. Full admin required (no attribute).
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/apphost-boilerplate-controllers/tasks.md#task-1.3
	 */
	public function create(): JSONResponse {
		$data = $this->request->getParams();
		// The toggles first: an undeclared key refuses the whole request, settings included.
		$refusal = $this->updateFeatures(data: $data);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->savedSettings(data: $data);
	}//end create()

	/**
	 * Save the settings in a request and answer with the whole configuration.
	 *
	 * @param array<string, mixed> $data The request parameters.
	 *
	 * @return JSONResponse
	 */
	private function savedSettings(array $data): JSONResponse {
		$config = array_merge($this->settingsService->updateSettings($data), $this->settingsService->featureSettings());

		return new JSONResponse(
			[
				'success' => true,
				'config' => $config,
			]
		);
	}//end savedSettings()

	/**
	 * Apply the feature toggles of the request, if it carries any.
	 *
	 * @param array<string, mixed> $data The request parameters.
	 *
	 * @return JSONResponse|null A 422 refusal for an undeclared toggle, else null.
	 */
	private function updateFeatures(array $data): ?JSONResponse {
		try {
			if (is_array($data['features'] ?? null) === true) {
				$this->settingsService->updateFeatures($data['features']);
			}
		} catch (FeatureToggleRefusedException $e) {
			return new JSONResponse(data: ['message' => $e->getMessage(), 'error' => 'feature-toggle-refused'], statusCode: 422);
		}

		return null;
	}//end updateFeatures()

	/**
	 * Update settings with the provided data — canonical ADR-066 write verb
	 * (`settings#update`, PUT /api/settings). Full admin required (no
	 * attribute). Same write path as {@see create()}, which remains for the
	 * fleet's legacy POST dialect.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/apphost-settings-plane/specs/apphost-settings-plane/spec.md — Requirement: Generic settings surface
	 */
	public function update(): JSONResponse {
		return $this->create();
	}//end update()

	/**
	 * Re-import the configuration from the app's register JSON. Full admin
	 * required (no attribute). Forces a fresh import regardless of version.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/apphost-boilerplate-controllers/tasks.md#task-1.3
	 */
	public function load(): JSONResponse {
		$result = $this->settingsService->loadConfiguration(force: true);

		return new JSONResponse($result);
	}//end load()
}//end class
