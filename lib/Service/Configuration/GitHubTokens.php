<?php

/**
 * OpenRegister GitHubTokens
 *
 * The GitHub tokens: the per-user token and the check that a token is accepted.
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
use OCP\Http\Client\IClient;
use OCP\IAppConfig;
use OCP\IConfig;
use Psr\Log\LoggerInterface;

/**
 * The GitHub tokens: the per-user token and the check that a token is accepted.
 *
 * Split out of GitHubHandler, which delegates to it; behaviour is unchanged.
 *
 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
 */
final class GitHubTokens {
	/**
	 * HTTP client, taken from the shared transport.
	 *
	 * @var IClient
	 */
	private readonly IClient $client;

	/**
	 * App-level configuration (the server token), taken from the shared transport.
	 *
	 * @var IAppConfig
	 */
	private readonly IAppConfig $appConfig;

	/**
	 * Logger, taken from the shared transport.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param GitHubRequests $requests The shared API transport (also gives the client, app config and logger).
	 * @param IConfig $config Per-user configuration.
	 */
	public function __construct(
		private readonly GitHubRequests $requests,
		private readonly IConfig $config,
	) {
		$this->client = $requests->client;
		$this->appConfig = $requests->appConfig;
		$this->logger = $requests->logger;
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
	public function validateToken(?string $userId = null): bool {
		try {
			$token = $this->validationToken(userId: $userId);
			if ($token === null || $token === '') {
				return false;
			}

			// A simple API request tells whether the token is accepted.
			$response = $this->client->request('GET', GitHubRequests::API_BASE.'/user', ['headers' => $this->requests->bearerHeaders(token: $token)]);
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
	 * The server-wide GitHub token, empty when none is configured.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	public function getServerToken(): string {
		return $this->appConfig->getValueString('openregister', 'github_api_token', '');
	}//end getServerToken()
}//end class
