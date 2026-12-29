<?php

/**
 * OAuth2CredentialMinter: mints the credential of a new OAuth2 connection with its non-secret metadata.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-the-callback-exchanges-the-code-and-mints-a-token-set-credential
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

use OCA\OpenRegister\Kernel\Contracts\Value\CredentialMint;
use OCA\OpenRegister\Kernel\Contracts\Value\CredentialMintOptions;
use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerStoreInterface;

/**
 * Mints a brand-new connection, in the scope the flow names.
 *
 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-the-callback-exchanges-the-code-and-mints-a-token-set-credential
 */
class OAuth2CredentialMinter {

	/**
	 * Constructor.
	 *
	 * @param CredentialBrokerStoreInterface $broker Mints the credential.
	 */
	public function __construct(
		private readonly CredentialBrokerStoreInterface $broker,
	) {
	}//end __construct()

	/**
	 * Mint a brand-new connection, in the scope the flow names.
	 *
	 * @param OAuth2FlowClaims $flow     The verified state claims.
	 * @param OAuth2TokenSet   $tokenSet The token set to store.
	 *
	 * @return string The new credential UUID.
	 *
	 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-the-callback-exchanges-the-code-and-mints-a-token-set-credential
	 */
	public function mint(OAuth2FlowClaims $flow, OAuth2TokenSet $tokenSet): string {
		$providerId = $flow->string(key: 'p');
		$minted = $this->broker->mintCredential(
			mint: new CredentialMint(
				name: $flow->string(key: 'nm', default: $providerId),
				provider: $providerId,
				owner: $flow->string(key: 'u'),
				metadata: $this->metadata(flow: $flow, tokenSet: $tokenSet)
			),
			options: $this->options(flow: $flow, tokenSet: $tokenSet)
		);

		return (string)$minted->getUuid();
	}//end mint()

	/**
	 * What the credential is minted with besides its name: the apps, the secret, the scope and the organisation.
	 *
	 * @param OAuth2FlowClaims $flow     The verified state claims.
	 * @param OAuth2TokenSet   $tokenSet The token set to store.
	 *
	 * @return CredentialMintOptions
	 */
	private function options(OAuth2FlowClaims $flow, OAuth2TokenSet $tokenSet): CredentialMintOptions {
		return new CredentialMintOptions(
			allowedApps: $flow->allowedApps(),
			secret: $tokenSet->toStoredJson(),
			scope: $flow->string(key: 's', default: 'personal'),
			organisation: $flow->organisation()
		);
	}//end options()

	/**
	 * The non-secret metadata a new connection is minted with.
	 *
	 * @param OAuth2FlowClaims $flow The verified state claims.
	 * @param OAuth2TokenSet $tokenSet The token set to store.
	 *
	 * @return array<string, mixed> The metadata.
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-non-secret-connection-metadata-lives-on-the-credential-object
	 */
	private function metadata(OAuth2FlowClaims $flow, OAuth2TokenSet $tokenSet): array {
		$metadata = ['kind' => OAuth2ConnectService::KIND, 'status' => 'active', 'scopes' => $tokenSet->getScopes(), 'account' => $tokenSet->getAccount()];
		$metadata['expiresAt'] = $tokenSet->getExpiresAt()?->format(DATE_ATOM);
		$metadata['clientId'] = $flow->string(key: 'cl');
		$metadata['clientCredentialRef'] = $flow->string(key: 'cr');

		$instanceBaseUrl = $flow->pinnedHost();
		if ($instanceBaseUrl !== null) {
			$metadata['instanceBaseUrl'] = $instanceBaseUrl;
		}

		return $metadata;
	}//end metadata()

}//end class
