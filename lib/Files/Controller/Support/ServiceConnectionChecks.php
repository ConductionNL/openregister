<?php

/**
 * OpenRegister service connection checks
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Files\Controller\Support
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

namespace OCA\OpenRegister\Files\Controller\Support;

use OCA\OpenRegister\Service\Anonymisation\AnonymisationBackendServiceInterface;
use OCA\OpenRegister\Service\Anonymisation\BackendMethodsInterface;
use Psr\Container\ContainerInterface;

/**
 * Health checks of the extraction and anonymisation services behind the file settings.
 *
 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-2
 */
final class ServiceConnectionChecks {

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
	 * Name where the optional anonymisation backend comes from.
	 *
	 * @param ContainerInterface $container DI container, for the optional extraction backends.
	 */
	public function __construct(private readonly ContainerInterface $container)
	{
	}//end __construct()

	/**
	 * Check a Dolphin endpoint, authenticated with its API key.
	 *
	 * @param string $apiEndpoint Dolphin API endpoint URL
	 * @param string $apiKey      Dolphin API key
	 *
	 * @return array{success: bool, message?: string, error?: string} Health check result.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-2
	 */
	public function dolphin(string $apiEndpoint, string $apiKey): array {
		return $this->performHealthCheck(probe: self::dolphinProbe(apiEndpoint: $apiEndpoint, apiKey: $apiKey));
	}//end dolphin()

	/**
	 * Ask the AppAPI whether the OpenAnonymiser ExApp is there.
	 *
	 * @return array{success: bool, message?: string, error?: string} The answer.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-2
	 */
	public function openAnonymiser(): array {
		$service = $this->container->get(AnonymisationBackendServiceInterface::class);
		$probe   = $service->testConnection(method: BackendMethodsInterface::METHOD_OPENANONYMISER);

		return self::openAnonymiserResult(reachable: $probe->reachable, error: $probe->error);
	}//end openAnonymiser()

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
	 * Presidio's health check, with its supported entities when it is up.
	 *
	 * @param string $apiEndpoint Presidio API endpoint URL
	 *
	 * @return array The health check result, with `capabilities` on success.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-2
	 */
	public function presidio(string $apiEndpoint): array {
		$result = $this->performHealthCheck(
			probe: new ServiceHealthProbe(serviceName: 'Presidio', url: $apiEndpoint . '/health')
		);

		if ($result['success'] === true) {
			// Try to get supported entities.
			$result['capabilities'] = $this->fetchPresidioCapabilities(apiEndpoint: $apiEndpoint);
		}

		return $result;
	}//end presidio()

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
}//end class
