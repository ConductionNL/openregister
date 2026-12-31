<?php

/**
 * OpenRegister OAuth2TokenExchanges
 *
 * The two OAuth2 token endpoint exchanges the broker can make.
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
 * The OAuth2 token endpoint exchanges of the broker: refreshing a token set and the
 * client-credentials grant. Each absent one makes its path deny.
 *
 * Split out of CredentialTokenSources (unit interfacing: its constructor took five parameters).
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final readonly class OAuth2TokenExchanges {
	/**
	 * Bundle the exchanges.
	 *
	 * @param OAuth2RefreshService|null      $oauth2Refresh     Refreshes and rotates an oauth2-token-set credential; absent, that path denies.
	 * @param ClientCredentialsExchange|null $clientCredentials Exchanges a client id and secret for a token; absent, that kind denies.
	 */
	public function __construct(
		public OAuth2RefreshService|null $oauth2Refresh = null,
		public ClientCredentialsExchange|null $clientCredentials = null,
	) {
	}//end __construct()
}//end class
