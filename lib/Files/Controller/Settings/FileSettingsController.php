<?php

/**
 * OpenRegister File Settings Controller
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

namespace OCA\OpenRegister\Files\Controller\Settings;

use OCA\OpenRegister\Files\Controller\Support\FileExtractionStats;
use OCA\OpenRegister\Files\Controller\Support\FileSettingsControllerServices;
use OCA\OpenRegister\Files\Controller\Support\FileSettingsDocument;
use OCA\OpenRegister\Files\Controller\Support\ServiceHealthProbe;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use Exception;
use OCA\OpenRegister\Service\Anonymisation\AnonymisationBackendServiceInterface;
use OCA\OpenRegister\Service\Anonymisation\BackendMethodsInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Controller for file processing settings.
 *
 * Handles:
 * - File extraction configuration
 * - Text extraction services (Dolphin, etc.)
 * - File indexing operations
 * - File processing statistics
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Settings
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Service health check methods contribute inherent complexity
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
 */
class FileSettingsController extends Controller {

	/**
	 * The cURL options of a JSON GET with a ten-second timeout.
	 *
	 * @var array<int, mixed>
	 */
	private const JSON_GET_OPTIONS = [
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_HTTPHEADER => [
			'Content-Type: application/json',
		],
		CURLOPT_TIMEOUT => 10,
	];

	/**
	 * The container, the settings service and the logger.
	 *
	 * @var FileSettingsControllerServices
	 */
	private readonly FileSettingsControllerServices $services;

	/**
	 * Reads and writes the file settings.
	 *
	 * @var FileSettingsDocument
	 */
	private readonly FileSettingsDocument $settingsDocument;

	/**
	 * The file extraction statistics.
	 *
	 * @var FileExtractionStats
	 */
	private readonly FileExtractionStats $extractionStats;

	/**
	 * Constructor.
	 *
	 * @param IRequest                       $request  The request.
	 * @param FileSettingsControllerServices $services The container, the settings service and the logger.
	 */
	public function __construct(
		IRequest $request,
		FileSettingsControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->services = $services;
		$this->settingsDocument = new FileSettingsDocument(services: $services);
		$this->extractionStats = new FileExtractionStats(container: $services->container);
	}//end __construct()

	/**
	 * Get File Management settings
	 *
	 * The settings carry `documentStore`: where the managed documents live. It is
	 * read from the storage on each call and never stored with the settings.
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse File settings
	 *
	 * @psalm-return JSONResponse<200|500, array, array{}>
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-2
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function getFileSettings(): JSONResponse {
		return $this->settingsDocument->read();
	}//end getFileSettings()

	/**
	 * Update File Management settings
	 *
	 * @return JSONResponse JSON response with updated file settings
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-2
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function updateFileSettings(): JSONResponse {
		return $this->settingsDocument->update(params: $this->request->getParams());
	}//end updateFileSettings()

	/**
	 * Test Dolphin API connection
	 *
	 * @param string $apiEndpoint Dolphin API endpoint URL
	 * @param string $apiKey Dolphin API key
	 *
	 * @return JSONResponse
	 *
	 * @psalm-return JSONResponse<200|400|500, array{success: bool, error?: string,
	 *     message?: 'Dolphin connection successful'}, array{}>
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-2
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function testDolphinConnection(string $apiEndpoint, string $apiKey): JSONResponse {
		try {
			// Validate inputs.
			if (empty($apiEndpoint) === true || empty($apiKey) === true) {
				return $this->error(message: 'API endpoint and API key are required', status: 400);
			}

			$result = $this->performHealthCheck(probe: self::dolphinProbe(apiEndpoint: $apiEndpoint, apiKey: $apiKey));

			return new JSONResponse(data: $result);
		} catch (Exception $e) {
			return $this->error(message: $e->getMessage());
		}//end try
	}//end testDolphinConnection()

	/**
	 * The health probe for a Dolphin endpoint, authenticated with its API key.
	 *
	 * @param string $apiEndpoint Dolphin API endpoint URL
	 * @param string $apiKey      Dolphin API key
	 *
	 * @return ServiceHealthProbe The probe.
	 */
	private static function dolphinProbe(string $apiEndpoint, string $apiKey): ServiceHealthProbe {
		$headers = [
			'Authorization: Bearer ' . $apiKey,
			'Content-Type: application/json',
		];

		return new ServiceHealthProbe(serviceName: 'Dolphin', url: $apiEndpoint . '/health', headers: $headers);
	}//end dolphinProbe()

	/**
	 * Test Presidio API connection
	 *
	 * @param string $apiEndpoint Presidio API endpoint URL
	 *
	 * @return JSONResponse
	 *
	 * @psalm-return JSONResponse<200|400|500, array{success: bool, error?: string,
	 *     message?: string, capabilities?: array}, array{}>
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-2
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function testPresidioConnection(string $apiEndpoint): JSONResponse {
		try {
			// Validate inputs.
			if (empty($apiEndpoint) === true) {
				return $this->error(message: 'API endpoint is required', status: 400);
			}

			return new JSONResponse(data: $this->presidioHealth(apiEndpoint: $apiEndpoint));
		} catch (Exception $e) {
			return $this->error(message: $e->getMessage());
		}//end try
	}//end testPresidioConnection()

	/**
	 * Presidio's health check, with its supported entities when it is up.
	 *
	 * @param string $apiEndpoint Presidio API endpoint URL
	 *
	 * @return array The health check result, with `capabilities` on success.
	 */
	private function presidioHealth(string $apiEndpoint): array {
		$result = $this->performHealthCheck(
			probe: new ServiceHealthProbe(serviceName: 'Presidio', url: $apiEndpoint . '/health')
		);

		if ($result['success'] === true) {
			// Try to get supported entities.
			$result['capabilities'] = $this->fetchPresidioCapabilities(apiEndpoint: $apiEndpoint);
		}

		return $result;
	}//end presidioHealth()

	/**
	 * Test OpenAnonymiser ExApp availability.
	 *
	 * OpenAnonymiser is now detected via AppAPI, not an HTTP endpoint.
	 * Prefer the admin endpoint `POST /api/admin/anonymisation/test-connection`
	 * with `{method: "openanonymiser"}`. This route is retained for backward
	 * compatibility and delegates to AnonymisationBackendService; the
	 * $apiEndpoint parameter is ignored and no external HTTP request is issued.
	 *
	 * @param string $apiEndpoint Ignored; retained for backward compatibility.
	 *
	 * @return JSONResponse
	 *
	 * @deprecated OpenAnonymiser is now detected via AppAPI, not an HTTP endpoint.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The route keeps its old
	 *     parameter so existing callers still match; the probe no longer needs it.
	 *
	 * @psalm-return JSONResponse<200|500, array{success: bool, error?: string,
	 *     message?: string}, array{}>
	 *
	 * @spec openspec/changes/archive/2026-11-29-anonymiser-backend-selection/tasks.md#task-4.4
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function testOpenAnonymiserConnection(string $apiEndpoint = ''): JSONResponse {
		try {
			/*
			 * @var AnonymisationBackendServiceInterface $service
			 */

			$service = $this->services->container->get(AnonymisationBackendServiceInterface::class);
			$probe = $service->testConnection(method: BackendMethodsInterface::METHOD_OPENANONYMISER);

			return new JSONResponse(data: self::openAnonymiserResult(reachable: $probe->reachable, error: $probe->error));
		} catch (Exception $e) {
			return $this->error(message: $e->getMessage());
		}//end try
	}//end testOpenAnonymiserConnection()

	/**
	 * The connection-test answer for an OpenAnonymiser probe.
	 *
	 * @param bool        $reachable Whether the AppAPI probe reached the ExApp.
	 * @param string|null $error     The probe's error, if any.
	 *
	 * @return array{success: bool, message?: string, error?: string} The answer.
	 */
	private static function openAnonymiserResult(bool $reachable, ?string $error): array {
		if ($reachable === true) {
			return ['success' => true, 'message' => 'OpenAnonymiser ExApp detected via AppAPI'];
		}

		return ['success' => false, 'error' => ($error ?? 'OpenAnonymiser ExApp not available')];
	}//end openAnonymiserResult()

	/**
	 * Get file extraction statistics
	 *
	 * Combines two data sources:
	 * - FileMapper: total files and their size in Nextcloud (oc_filecache, bypasses rights logic)
	 * - TextExtractionService and ChunkMapper: extraction state (oc_openregister_chunks)
	 *
	 * Extraction keeps no per-file queue state, so pendingFiles, failed and
	 * processing are always 0, and extractedTextStorageMB is not measured.
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse File extraction statistics including:
	 *                      - totalFiles: all files in Nextcloud (from oc_filecache)
	 *                      - processedFiles, completed: files that have text chunks
	 *                      - untrackedFiles: user files without text chunks
	 *                      - indexed, vectorized: indexed and vectorized chunks
	 *                      - totalChunks, totalEntities: chunk and entity rows
	 *
	 * @psalm-return JSONResponse<200,
	 *     array{success: true, totalFiles: int, processedFiles: int,
	 *     pendingFiles: 0, untrackedFiles: int,
	 *     extractedTextStorageMB: string, totalFilesStorageMB: string,
	 *     completed: int, failed: 0, indexed: int,
	 *     processing: 0, vectorized: int, totalChunks?: int,
	 *     totalEntities?: int, error?: string},
	 *     array{}>
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-2
	 */
	public function getFileExtractionStats(): JSONResponse {
		return $this->extractionStats->answer();
	}//end getFileExtractionStats()

	/**
	 * Perform a health check HTTP request against a service endpoint.
	 *
	 * Executes a GET request to the given URL with optional headers and returns
	 * a standardized result array indicating success or failure.
	 *
	 * @param ServiceHealthProbe $probe The service name, the URL to check and its optional headers.
	 *
	 * @return array{success: bool, message?: string, error?: string} Health check result.
	 *
	 * @spec exclude Private helper: shared cURL health-check used by the connection-test endpoints;
	 *              the file-index HTTP surface is owned by retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-2.
	 */
	private function performHealthCheck(ServiceHealthProbe $probe): array {
		$ch = curl_init($probe->url);
		curl_setopt_array($ch, $this->healthCheckCurlOptions(probe: $probe));

		curl_exec($ch);
		$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
		$curlError = curl_error($ch);
		// No curl_close(): deprecated since PHP 8.0 and a no-op — the
		// CurlHandle object is freed when it goes out of scope.
		if ($curlError !== '') {
			return [
				'success' => false,
				'error' => 'Connection failed: ' . $curlError,
			];
		}

		return $this->healthCheckStatusResult(probe: $probe, httpCode: $httpCode);
	}//end performHealthCheck()

	/**
	 * The cURL options of a health check request; without headers it sends a JSON content type.
	 *
	 * @param ServiceHealthProbe $probe The service name, the URL to check and its optional headers.
	 *
	 * @return array<int, mixed> The cURL options.
	 *
	 * @spec exclude Private helper of performHealthCheck();
	 *              the file-index HTTP surface is owned by retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-2.
	 */
	private function healthCheckCurlOptions(ServiceHealthProbe $probe): array {
		$headers = $probe->headers;
		if (empty($headers) === true) {
			$headers = ['Content-Type: application/json'];
		}

		return [
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_HTTPHEADER => $headers,
			CURLOPT_TIMEOUT => 10,
			CURLOPT_SSL_VERIFYPEER => true,
		];
	}//end healthCheckCurlOptions()

	/**
	 * The health check result for the HTTP status a reachable service answered with.
	 *
	 * @param ServiceHealthProbe $probe    The probed service.
	 * @param int                $httpCode The HTTP status code it answered with.
	 *
	 * @return array{success: bool, message?: string, error?: string} Health check result.
	 *
	 * @spec exclude Private helper of performHealthCheck();
	 *              the file-index HTTP surface is owned by retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-2.
	 */
	private function healthCheckStatusResult(ServiceHealthProbe $probe, int $httpCode): array {
		if ($httpCode === 200 || $httpCode === 201) {
			return [
				'success' => true,
				'message' => $probe->serviceName . ' connection successful',
			];
		}

		return [
			'success' => false,
			'error' => $probe->serviceName . ' API returned HTTP ' . $httpCode,
		];
	}//end healthCheckStatusResult()

	/**
	 * Fetch Presidio supported entity capabilities.
	 *
	 * Makes a separate request to the Presidio /supportedentities endpoint
	 * and returns the capabilities array.
	 *
	 * @param string $apiEndpoint The Presidio API base endpoint URL.
	 *
	 * @return array Capabilities array, potentially containing 'supported_entities'.
	 *
	 * @spec exclude Private helper: fetches Presidio supported-entities for the connection test;
	 *              the file-index HTTP surface is owned by retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-2.
	 */
	private function fetchPresidioCapabilities(string $apiEndpoint): array {
		$entities = self::fetchJson(url: $apiEndpoint . '/supportedentities');
		if (is_array($entities) === true) {
			return ['supported_entities' => $entities];
		}

		return [];
	}//end fetchPresidioCapabilities()

	/**
	 * GET a URL as JSON with a ten-second timeout.
	 *
	 * @param string $url The URL.
	 *
	 * @return mixed The decoded body, or null when the request failed or the body is not JSON.
	 */
	private static function fetchJson(string $url): mixed {
		$ch = curl_init($url);
		curl_setopt_array($ch, self::JSON_GET_OPTIONS);
		$response = curl_exec($ch);
		// No curl_close(): deprecated since PHP 8.0 and a no-op — the
		// CurlHandle object is freed when it goes out of scope.
		if (is_string($response) === false) {
			return null;
		}

		return json_decode($response, true);
	}//end fetchJson()

	/**
	 * A failed response: `success` false and the error.
	 *
	 * @param string $message The error.
	 * @param int    $status  The HTTP status.
	 *
	 * @return JSONResponse
	 */
	private function error(string $message, int $status=500): JSONResponse {
		return new JSONResponse(data: ['success' => false, 'error' => $message], statusCode: $status);
	}//end error()
}//end class
