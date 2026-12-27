<?php

/**
 * OpenRegister CredentialTokenSources
 *
 * Where the broker gets a token or secret it does not hold itself.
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

/**
 * The token sources of the broker: OAuth2 refresh, an outside vault, GitHub App installation tokens,
 * the client-credentials exchange and the in-place secret writer. Each absent one makes its path deny.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final readonly class CredentialTokenSources {
	/**
	 * Bundle the token sources.
	 *
	 * @param OAuth2RefreshService|null        $oauth2Refresh     Refreshes and rotates an oauth2-token-set credential; absent, that path denies.
	 * @param OutsideCustody|null              $outsideCustody    Reads a secret held in an outside vault; absent, an outside credential denies.
	 * @param GitHubAppInstallationTokens|null $githubAppTokens   Mints installation tokens for a github-app credential; absent, that kind denies.
	 * @param ClientCredentialsExchange|null   $clientCredentials Exchanges a client id and secret for a token; absent, that kind denies.
	 * @param InjectableSecretWriter|null      $secretWriter      Rewrites an inject-only secret in place; absent, a rewrite denies.
	 */
	public function __construct(
		public OAuth2RefreshService|null $oauth2Refresh = null,
		public OutsideCustody|null $outsideCustody = null,
		public GitHubAppInstallationTokens|null $githubAppTokens = null,
		public ClientCredentialsExchange|null $clientCredentials = null,
		public InjectableSecretWriter|null $secretWriter = null,
	) {
	}//end __construct()
}//end class
