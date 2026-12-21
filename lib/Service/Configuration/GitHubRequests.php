<?php

/**
 * OpenRegister GitHubRequests
 *
 * The GitHub API transport GitHubHandler and its parts share: headers, GET-and-decode, failure logging.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Configuration
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

use Exception;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use OCP\Http\Client\IClient;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * The GitHub API transport GitHubHandler and its parts share: headers, GET-and-decode, failure logging.
 *
 * Split out of GitHubHandler, which delegates to it; behaviour is unchanged.
 *
 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
 */
final class GitHubRequests {
	/**
	 * GitHub API base URL
	 */
	public const API_BASE = 'https://api.github.com';

	/**
	 * The tag every GitHub log message starts with.
	 */
	private const LOG_TAG = '[GitHubHandler] ';

	/**
	 * The exception message of a failed request, before the failure's own message, by action.
	 */
	private const FAILURE_PREFIXES = [
		'get branches' => 'Failed to fetch branches: ',
		'get file content' => 'Failed to fetch file: ',
		'list files' => 'Failed to list configuration files: ',
		'get repository info' => 'Failed to fetch repository info: ',
	];

	/**
	 * Constructor.
	 *
	 * @param IClient $client HTTP client.
	 * @param IAppConfig $appConfig App-level configuration (the server token).
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private readonly IClient $client,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Get authentication headers for GitHub API
	 *
	 * @return array<string, string> GitHub API headers.
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	public function getHeaders(): array {
		$headers = [
			'Accept' => 'application/vnd.github+json',
			'X-GitHub-Api-Version' => '2022-11-28',
		];

		$token = $this->appConfig->getValueString('openregister', 'github_api_token', '');
		if (empty($token) === false) {
			$headers['Authorization'] = 'Bearer '.$token;
		}

		$this->logTokenUse(hasToken: empty($token) === false);
		return $headers;
	}//end getHeaders()

	/**
	 * Log whether a request goes out with the configured token or unauthenticated.
	 *
	 * @param bool $hasToken Whether a token is configured.
	 *
	 * @return void
	 */
	private function logTokenUse(bool $hasToken): void {
		if ($hasToken === true) {
			$this->logger->debug(
				message: self::LOG_TAG.'Using GitHub API token for authentication',
				context: self::logContext(extra: ['has_token' => true])
			);
			return;
		}

		$message = 'No GitHub API token configured - unauthenticated access (60 requests/hour limit)';
		$this->logger->warning(message: self::LOG_TAG.$message, context: self::logContext());
	}//end logTokenUse()

	/**
	 * GET a GitHub API URL with the API headers and decode the JSON body.
	 *
	 * @param string               $url     The URL.
	 * @param array<string, mixed> $options Request options; the headers are added last.
	 *
	 * @return mixed The decoded body.
	 *
	 * @throws GuzzleException If the request fails.
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	public function getJson(string $url, array $options = []): mixed {
		$response = $this->client->request('GET', $url, $options + ['headers' => $this->getHeaders()]);
		return json_decode($response->getBody(), true);
	}//end getJson()

	/**
	 * Log a failed API request and turn it into an exception for the caller.
	 *
	 * @param GuzzleException   $exception The request failure.
	 * @param RepositoryApiCall $call      What failed and the request's log keys, logged after the error.
	 *
	 * @return Exception
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	public function requestFailure(GuzzleException $exception, RepositoryApiCall $call): Exception {
		$this->logger->error(
			message: self::LOG_TAG."GitHub API {$call->action} failed",
			context: self::logContext(extra: ['error' => $exception->getMessage()] + $call->context)
		);
		return new Exception(self::FAILURE_PREFIXES[$call->action].$exception->getMessage());
	}//end requestFailure()

	/**
	 * The HTTP status of a failed request, or null when there was no response.
	 *
	 * @param GuzzleException $exception The request failure.
	 *
	 * @return int|null
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	public function statusOf(GuzzleException $exception): ?int {
		if ($exception instanceof RequestException && $exception->hasResponse() === true) {
			return $exception->getResponse()->getStatusCode();
		}

		return null;
	}//end statusOf()

	/**
	 * The API headers with a bearer token.
	 *
	 * @param string $token The token.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	public function bearerHeaders(string $token): array {
		return [
			'Accept' => 'application/vnd.github+json',
			'X-GitHub-Api-Version' => '2022-11-28',
			'Authorization' => 'Bearer '.$token,
		];
	}//end bearerHeaders()

	/**
	 * The log context every GitHub log line starts with, then the line's own keys.
	 *
	 * @param array<string, mixed> $extra The line's own keys.
	 *
	 * @return array<string, mixed>
	 */
	private static function logContext(array $extra = []): array {
		return ['file' => __FILE__, 'line' => __LINE__] + $extra;
	}//end logContext()
}//end class
