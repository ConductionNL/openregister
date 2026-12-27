<?php

/**
 * OpenRegister OpenAnonymiser ExApp
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Anonymisation
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Anonymisation;

use OCA\OpenRegister\Exception\AnalyzeRequestRejectedException;
use OCP\App\IAppManager;
use OCP\Http\Client\IResponse;
use OCP\Server;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The OpenAnonymiser ExApp as AppAPI sees it: which variant is active, why
 * none is, and a signed request to the active one.
 *
 * Split out of AnonymisationBackendService, which probes and selects the
 * backends; the log lines keep that service's prefix, since it is still the
 * service an administrator reads them from.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Anonymisation
 *
 * @spec openspec/specs/anonymiser-backend-selection/spec.md#requirement-exapp-availability-must-be-derived-from-appapi--iappmanager-with-a-documented-fallback-when-appapi-is-not-detectable
 */
class OpenAnonymiserExApp {
	/**
	 * App id of the AppAPI app required for ExApp detection.
	 */
	private const APP_API = 'app_api';

	/**
	 * App id of the full OpenAnonymiser ExApp (preferred variant).
	 */
	private const EXAPP_FULL = 'openanonymiser';

	/**
	 * App id of the light OpenAnonymiser ExApp.
	 */
	private const EXAPP_LIGHT = 'openanonymiser_light';

	/**
	 * AppAPI's PublicFunctions class, named as a string: AppAPI is an optional app.
	 */
	private const APPAPI_PUBLIC_FUNCTIONS = 'OCA\\AppAPI\\PublicFunctions';

	/**
	 * Constructor.
	 *
	 * @param IAppManager     $appManager App manager used for ExApp detection.
	 * @param LoggerInterface $logger     Logger.
	 */
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Why the OpenAnonymiser ExApp cannot be used, or null when a variant is enabled.
	 *
	 * Issues no external HTTP request.
	 *
	 * @return string|null One of the ProbeResult::ERROR_* codes, or null when an ExApp is enabled.
	 *
	 * @spec openspec/specs/anonymiser-backend-selection/spec.md#requirement-exapp-availability-must-be-derived-from-appapi--iappmanager-with-a-documented-fallback-when-appapi-is-not-detectable
	 */
	public function absenceError(): ?string {
		// AppAPI must be present for any ExApp detection.
		if ($this->appManager->isEnabledForUser(self::APP_API) === false) {
			return ProbeResult::ERROR_APPAPI_MISSING;
		}

		$fullEnabled  = $this->appManager->isEnabledForUser(self::EXAPP_FULL);
		$lightEnabled = $this->appManager->isEnabledForUser(self::EXAPP_LIGHT);

		if ($fullEnabled !== true && $lightEnabled !== true) {
			return $this->notEnabledError();
		}

		$this->noteBothEnabled(fullEnabled: $fullEnabled, lightEnabled: $lightEnabled);
		return null;
	}//end absenceError()

	/**
	 * Log, for debugging, that both variants are enabled and the full one is used.
	 *
	 * @param bool $fullEnabled  Whether the full variant is enabled.
	 * @param bool $lightEnabled Whether the light variant is enabled.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/anonymiser-backend-selection/spec.md#requirement-exapp-availability-must-be-derived-from-appapi--iappmanager-with-a-documented-fallback-when-appapi-is-not-detectable
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Both flags are the facts the log line reports on.
	 */
	private function noteBothEnabled(bool $fullEnabled, bool $lightEnabled): void {
		if ($fullEnabled === true && $lightEnabled === true) {
			$this->logger->debug('[AnonymisationBackendService] both OpenAnonymiser variants enabled; using full, light also-detected');
		}
	}//end noteBothEnabled()

	/**
	 * Why no OpenAnonymiser variant is enabled: installed-but-disabled, or not installed.
	 *
	 * @return string ProbeResult::ERROR_EXAPP_DISABLED or ProbeResult::ERROR_EXAPP_NOT_INSTALLED.
	 */
	private function notEnabledError(): string {
		$anyInstalled = ($this->appManager->isInstalled(self::EXAPP_FULL) === true
			|| $this->appManager->isInstalled(self::EXAPP_LIGHT) === true);

		if ($anyInstalled === true) {
			return ProbeResult::ERROR_EXAPP_DISABLED;
		}

		return ProbeResult::ERROR_EXAPP_NOT_INSTALLED;
	}//end notEnabledError()

	/**
	 * The app id of the active OpenAnonymiser ExApp.
	 *
	 * Prefers the full `openanonymiser` variant over `openanonymiser_light`.
	 *
	 * @return string|null The ExApp app id, or null when AppAPI is absent or no variant is enabled.
	 *
	 * @spec openspec/specs/anonymiser-backend-selection/spec.md#requirement-a-detected-openanonymiser-exapp-must-be-auto-configured-as-the-active-method-with-the-full-variant-preferred-and-operator-choice-always-overriding
	 */
	public function activeAppId(): ?string {
		if ($this->appManager->isEnabledForUser(self::APP_API) === false) {
			return null;
		}

		if ($this->appManager->isEnabledForUser(self::EXAPP_FULL) === true) {
			return self::EXAPP_FULL;
		}

		if ($this->appManager->isEnabledForUser(self::EXAPP_LIGHT) === true) {
			return self::EXAPP_LIGHT;
		}

		return null;
	}//end activeAppId()

	/**
	 * Issue one signed request to the active OpenAnonymiser ExApp via AppAPI.
	 *
	 * Uses `OCA\AppAPI\PublicFunctions::exAppRequest()`, resolved lazily so
	 * OpenRegister carries no hard dependency on AppAPI (ADR-017). ExApps reject
	 * unsigned requests, so routing and auth headers are left to AppAPI.
	 *
	 * @param AnonymiserCall $call The route, body parameters and HTTP method.
	 *
	 * @return array<string, mixed>|null Decoded JSON response, or null on failure.
	 *
	 * @throws AnalyzeRequestRejectedException When the ExApp answers 4xx: it was reached and refused the request.
	 *
	 * @spec openspec/specs/app-connections/spec.md#requirement-openregister-reports-what-only-it-can-observe-req-or-conn-003
	 */
	public function request(AnonymiserCall $call): ?array {
		$appId = $this->reachableAppId();
		if ($appId === null) {
			return null;
		}

		try {
			return $this->requestExApp(appId: $appId, call: $call);
		} catch (AnalyzeRequestRejectedException $e) {
			throw $e;
		} catch (Throwable $e) {
			$this->logger->error('[AnonymisationBackendService] ExApp request to ' . $appId . ' failed: ' . $e->getMessage());
			return null;
		}//end try
	}//end request()

	/**
	 * The active ExApp id when AppAPI can reach it, else null.
	 *
	 * @return string|null The ExApp id, or null without an enabled ExApp or without AppAPI's PublicFunctions.
	 */
	private function reachableAppId(): ?string {
		$appId = $this->activeAppId();
		if ($appId === null || $this->publicFunctionsAvailable() === false) {
			return null;
		}

		return $appId;
	}//end reachableAppId()

	/**
	 * Whether AppAPI's PublicFunctions class exists; logs a warning when it does not.
	 *
	 * Checked by name to avoid a compile-time dependency on the optional AppAPI app.
	 *
	 * @return bool True when the ExApp can be reached through AppAPI.
	 */
	private function publicFunctionsAvailable(): bool {
		if (class_exists(self::APPAPI_PUBLIC_FUNCTIONS) === false) {
			$this->logger->warning('[AnonymisationBackendService] AppAPI PublicFunctions unavailable; cannot reach ExApp');
			return false;
		}

		return true;
	}//end publicFunctionsAvailable()

	/**
	 * Ask the ExApp through AppAPI's PublicFunctions and decode what it answers.
	 *
	 * @param string         $appId The active ExApp id.
	 * @param AnonymiserCall $call  The route, body parameters and HTTP method.
	 *
	 * @return array<string, mixed>|null Decoded JSON response, or null on an error answer.
	 *
	 * @throws AnalyzeRequestRejectedException When the ExApp answers 4xx.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AppAPI's PublicFunctions is an optional app's class, resolved at call time
	 * only after class_exists(); constructor injection would fail on every instance without AppAPI.
	 */
	private function requestExApp(string $appId, AnonymiserCall $call): ?array {
		// phpcs:ignore CustomSniffs.Nextcloud.NoServiceLocator.GlobalContainerLookup -- Optional AppAPI PublicFunctions: guarded by class_exists and try/catch, absent unless the ExApp stack is installed.
		$publicFunctions = Server::get(self::APPAPI_PUBLIC_FUNCTIONS);
		$response        = $publicFunctions->exAppRequest($appId, $call->route, null, $call->method, $call->params);

		if (is_array($response) === true) {
			// ExAppRequest returns an array only to signal an error.
			$this->logger->error('[AnonymisationBackendService] ExApp request error: ' . ($response['error'] ?? 'unknown'));
			return null;
		}

		if (($response instanceof IResponse) === false) {
			return null;
		}

		return $this->decode(response: $response, appId: $appId);
	}//end requestExApp()

	/**
	 * Decode an ExApp response, or refuse it when the ExApp rejected the request.
	 *
	 * A 4xx means the ExApp was reached and refused the request (or#4115), so it
	 * is thrown rather than read as an unreachable ExApp: the caller must neither
	 * retry another transport nor fall back to regex.
	 *
	 * @param IResponse $response The ExApp response.
	 * @param string    $appId    The ExApp id, for the log line.
	 *
	 * @return array<string, mixed>|null The decoded body, or null on a non-2xx or non-JSON answer.
	 *
	 * @throws AnalyzeRequestRejectedException When the ExApp answers 4xx.
	 *
	 * @spec openspec/specs/app-connections/spec.md#requirement-openregister-reports-what-only-it-can-observe-req-or-conn-003
	 */
	private function decode(IResponse $response, string $appId): ?array {
		$this->refuseRequestError(response: $response);

		$status = $response->getStatusCode();
		if ($status < 200 || $status >= 300) {
			$this->logger->error('[AnonymisationBackendService] ExApp ' . $appId . ' returned HTTP ' . $status);
			return null;
		}

		$decoded = json_decode((string)$response->getBody(), true);
		if (is_array($decoded) === true) {
			return $decoded;
		}

		return null;
	}//end decode()

	/**
	 * Throw when the ExApp answered 4xx: it was reached and refused the request.
	 *
	 * @param IResponse $response The ExApp response.
	 *
	 * @return void
	 *
	 * @throws AnalyzeRequestRejectedException When the ExApp answers 4xx.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) The exception's own status predicate.
	 */
	private function refuseRequestError(IResponse $response): void {
		$status = $response->getStatusCode();
		if (AnalyzeRequestRejectedException::isRequestError(status: $status) === false) {
			return;
		}

		$body   = $response->getBody();
		$detail = '';
		if (is_string($body) === true) {
			$detail = $body;
		}

		throw new AnalyzeRequestRejectedException(service: 'OpenAnonymiser', status: $status, detail: $detail);
	}//end refuseRequestError()
}//end class
