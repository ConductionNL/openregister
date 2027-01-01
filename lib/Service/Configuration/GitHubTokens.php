<?php

/**
 * OpenRegister GitHub tokens
 *
 * Stores a user's GitHub token and checks whether a token is accepted.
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
use OCA\OpenRegister\Kernel\Contracts\GitHub\GitHubTokensInterface;
use OCP\Http\Client\IClient;
use OCP\IAppConfig;
use OCP\IConfig;
use Psr\Log\LoggerInterface;

/**
 * The app's and a user's GitHub token: read, store, remove and check a token, and the headers of an API request.
 *
 * Split from GitHubHandler, which delegates its token methods here through
 * GitHubTokensInterface. The reader and the publisher take their request headers from it.
 *
 * @spec openspec/specs/configuration-import/spec.md
 */
final class GitHubTokens implements GitHubTokensInterface
{
	/**
	 * GitHub API base URL
	 */
	public const API_BASE = 'https://api.github.com';

	/**
	 * Prefix of every log line.
	 */
	private const LOG_TAG = '[GitHubHandler] ';

	/**
	 * Constructor.
	 *
	 * @param IClient         $client    HTTP client.
	 * @param IAppConfig      $appConfig App configuration, for the app's GitHub token.
	 * @param IConfig         $config    User configuration, for a user's GitHub token.
	 * @param LoggerInterface $logger    Logger.
	 */
	public function __construct(
		private readonly IClient $client,
		private readonly IAppConfig $appConfig,
		private readonly IConfig $config,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Get user-specific GitHub token
	 *
	 * @param string $userId The user ID
	 *
	 * @return null|string The token or null if not set
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	#[\Override]
	public function getUserToken(string $userId): ?string {
		$token = $this->config->getUserValue($userId, 'openregister', 'github_token', '');
		if ($token !== '') {
			return $token;
		}

		return null;
	}//end getUserToken()

	/**
	 * Set user-specific GitHub token
	 *
	 * @param string|null $token The token to set, or null to clear
	 * @param string $userId The user ID
	 *
	 * @return void
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	#[\Override]
	public function setUserToken(?string $token, string $userId): void {
		if ($token === null) {
			$this->config->deleteUserValue($userId, 'openregister', 'github_token');
			return;
		}

		$this->config->setUserValue($userId, 'openregister', 'github_token', $token);
	}//end setUserToken()

	/**
	 * Validate GitHub token by making a test API request
	 *
	 * @param string|null $userId The user ID (optional, uses current user if not provided)
	 *
	 * @return bool True if token is valid, false otherwise
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	#[\Override]
	public function validateToken(?string $userId = null): bool {
		try {
			$token = $this->validationToken(userId: $userId);
			if ($token === null || $token === '') {
				return false;
			}

			// A simple API request tells whether the token is accepted.
			$response = $this->client->request('GET', self::API_BASE.'/user', ['headers' => self::bearerHeaders(token: $token)]);
			return $response->getStatusCode() === 200;
		} catch (Exception $e) {
			$context = ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()];
			$this->logger->error(message: '[GitHubHandler] GitHub token validation failed', context: $context);
			return false;
		}
	}//end validateToken()

	/**
	 * The token to validate: the user's token when a user is named, else the app-level token.
	 *
	 * @param string|null $userId The user ID, or null for the app-level token.
	 *
	 * @return string|null
	 */
	private function validationToken(?string $userId): ?string {
		$token = $this->appConfig->getValueString('openregister', 'github_api_token', '');
		if ($userId !== null) {
			$token = $this->getUserToken(userId: $userId);
		}

		return $token;
	}//end validationToken()

	/**
	 * The API headers with a bearer token.
	 *
	 * @param string $token The token.
	 *
	 * @return array<string, string>
	 */
	private static function bearerHeaders(string $token): array {
		return [
			'Accept' => 'application/vnd.github+json',
			'X-GitHub-Api-Version' => '2022-11-28',
			'Authorization' => 'Bearer '.$token,
		];
	}//end bearerHeaders()
	/**
	 * Get authentication headers for GitHub API
	 *
	 * @return array<string, string> GitHub API headers.
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	public function headers(): array {
		$headers = [
			'Accept' => 'application/vnd.github+json',
			'X-GitHub-Api-Version' => '2022-11-28',
		];

		$token = $this->appToken();
		if (empty($token) === false) {
			$headers['Authorization'] = 'Bearer '.$token;
		}

		$this->logTokenUse(hasToken: empty($token) === false);
		return $headers;
	}//end headers()

	/**
	 * The app's GitHub API token, or an empty string when none is configured.
	 *
	 * @return string
	 */
	public function appToken(): string {
		return $this->appConfig->getValueString('openregister', 'github_api_token', '');
	}//end appToken()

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
