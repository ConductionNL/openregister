<?php

/**
 * OpenRegister Presidio health probe
 *
 * Probes the configured Presidio endpoint's /health over HTTP for the anonymisation backend selection.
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

use OCA\OpenRegister\Kernel\Contracts\Core\FileSettingsReaderInterface;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use Throwable;

/**
 * The Presidio backend's reachability, read from its /health answer.
 */
final class PresidioHealthProbe {
	/**
	 * Constructor.
	 *
	 * @param IClientService              $clientService       HTTP clients.
	 * @param FileSettingsReaderInterface $fileSettingsHandler Reads the configured Presidio endpoint.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IClientService $clientService,
		private readonly FileSettingsReaderInterface $fileSettingsHandler,
	) {
	}//end __construct()

	/**
	 * Probe the configured Presidio endpoint over HTTP.
	 *
	 * @return ProbeResult Reachable with latency on success, else a mapped error code.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ProbeResult::errorFromHttpMessage is a stateless mapper over its argument.
	 */
	public function probe(): ProbeResult {
		$settings = $this->fileSettingsHandler->getFileSettingsOnly();
		$endpoint = trim((string)($settings['presidioApiEndpoint'] ?? ''));

		if ($endpoint === '') {
			return $this->unreachable(error: ProbeResult::ERROR_NOT_CONFIGURED);
		}

		$start = microtime(true);
		try {
			$response = $this->requestHealth(endpoint: $endpoint);
			$latency  = (int)round((microtime(true) - $start) * 1000.0);

			return $this->healthResult(latency: $latency, statusCode: $response->getStatusCode());
		} catch (Throwable $e) {
			return $this->unreachable(error: ProbeResult::errorFromHttpMessage(message: $e->getMessage()));
		}
	}//end probe()

	/**
	 * Ask the Presidio endpoint for its health.
	 *
	 * Follows the instance's outbound rules: a Presidio on a local or private
	 * address answers only when the administrator set `allow_local_remote_servers`.
	 *
	 * @param string $endpoint The configured endpoint, trimmed and non-empty.
	 *
	 * @return IResponse The health answer.
	 */
	private function requestHealth(string $endpoint): IResponse {
		$client = $this->clientService->newClient();

		return $client->get(
			rtrim($endpoint, '/') . '/health',
			[
				'timeout' => 10,
				'connect_timeout' => 5,
			]
		);
	}//end requestHealth()

	/**
	 * Read a Presidio health answer: reachable on a 2xx, else a 5xx or 4xx error, with the latency either way.
	 *
	 * @param int $latency    The round trip in milliseconds.
	 * @param int $statusCode The HTTP status of the answer.
	 *
	 * @return ProbeResult The probe result.
	 */
	private function healthResult(int $latency, int $statusCode): ProbeResult {
		if ($statusCode >= 200 && $statusCode < 300) {
			return new ProbeResult(reachable: true, latencyMs: $latency, error: null, probedAt: $this->now());
		}

		if ($statusCode >= 500) {
			return $this->unreachable(error: ProbeResult::ERROR_HTTP_5XX, latencyMs: $latency);
		}

		return $this->unreachable(error: ProbeResult::ERROR_HTTP_4XX, latencyMs: $latency);
	}//end healthResult()

	/**
	 * An unreachable probe result, probed now.
	 *
	 * @param string   $error     One of the ProbeResult::ERROR_* codes.
	 * @param int|null $latencyMs The round trip when the backend answered, else null.
	 *
	 * @return ProbeResult The probe result.
	 */
	private function unreachable(string $error, ?int $latencyMs = null): ProbeResult {
		return new ProbeResult(
			reachable: false,
			latencyMs: $latencyMs,
			error: $error,
			probedAt: $this->now(),
		);
	}//end unreachable()

	/**
	 * Current time as an ISO-8601 string.
	 *
	 * @return string The timestamp.
	 */
	private function now(): string {
		return gmdate('c');
	}//end now()
}//end class
