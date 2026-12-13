<?php

/**
 * OpenRegister CredentialOutbound
 *
 * How the broker makes the outbound call: the HTTP client, the token refresh and the diagnostics log.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/credential-broker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

use OCP\Http\Client\IClientService;
use Psr\Log\LoggerInterface;

/**
 * How the broker makes the outbound call: the HTTP client, the token refresh and the diagnostics log.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final readonly class CredentialOutbound {
	/**
	 * Bundle the collaborators.
	 *
	 * @param IClientService            $clientService NC HTTP client factory (the outbound call).
	 * @param LoggerInterface           $logger        Logger for secret-free server-side diagnostics.
	 * @param OAuth2RefreshService|null $oauth2Refresh Refreshes and rotates an oauth2-token-set credential; absent, that path denies.
	 * @param OutsideCustody|null       $outsideCustody Reads a secret held in an outside vault; absent, an outside credential denies.
	 * @param GitHubAppInstallationTokens|null $githubAppTokens Mints installation tokens for a github-app credential; absent, that kind denies.
	 * @param ClientCredentialsExchange|null $clientCredentials Exchanges a client id and secret for a token; absent, that kind denies.
	 * @param InjectableSecretWriter|null $secretWriter Rewrites an inject-only secret in place; absent, a rewrite denies.
	 */
	public function __construct(
		public IClientService $clientService,
		public LoggerInterface $logger,
		public ?OAuth2RefreshService $oauth2Refresh = null,
		public ?OutsideCustody $outsideCustody = null,
		public ?GitHubAppInstallationTokens $githubAppTokens = null,
		public ?ClientCredentialsExchange $clientCredentials = null,
		public ?InjectableSecretWriter $secretWriter = null,
	) {
	}//end __construct()
}//end class
