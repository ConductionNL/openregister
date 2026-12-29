<?php

/**
 * The access token of an oauth2-token-set credential, refreshed when it has expired.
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
 * @link https://conduction.nl
 *
 * @spec openspec/specs/credential-broker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

use Psr\Log\LoggerInterface;

/**
 * Reads the access token of an oauth2-token-set credential through the refresh service, failing closed.
 *
 * Moved out of CredentialBrokerService unchanged.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final class OAuth2TokenSetAccess {
	/**
	 * Constructor.
	 *
	 * @param CredentialTokenSources $tokens Where the refresh service comes from.
	 * @param LoggerInterface        $logger Logger for secret-free denial reasons.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function __construct(
		private readonly CredentialTokenSources $tokens,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * A current access token of an OAuth2 token-set credential, refreshed when due.
	 *
	 * @param BrokerCallRun $run The admitted call.
	 *
	 * @return string The access token.
	 *
	 * @throws CredentialAccessDeniedException When the provider has no oauth2 block or the refresh service is unavailable.
	 * @throws CredentialRelinkRequiredException When the credential's grant is gone.
	 * @throws CredentialUpstreamException When a required refresh could not be completed.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function accessToken(BrokerCallRun $run): string {
		if (is_array(($run->provider['oauth2'] ?? null)) === false) {
			$this->deny(reason: 'provider declares the oauth2-token-set kind but carries no oauth2 block', credentialId: $run->credentialId);
		}

		if ($this->tokens->oauth2->oauth2Refresh === null) {
			// Fail CLOSED. Without the refresh service the stored document is a
			// token SET, not a bearer token, so falling through to the `secret`
			// branch would inject a JSON blob into an Authorization header and read
			// the provider's refusal as a credential problem.
			$this->deny(reason: 'oauth2 refresh service is unavailable', credentialId: $run->credentialId);
		}

		$address = new TokenSetAddress(credentialId: $run->credentialId, scope: $run->scope);

		return $this->tokens->oauth2->oauth2Refresh->accessTokenFor(
			target: new OAuth2RefreshTarget(credential: $run->data, provider: $run->provider, address: $address, actingUserId: $run->actingUserId)
		);
	}//end accessToken()

	/**
	 * Log the real reason and refuse with the static message.
	 *
	 * @param string $reason       The real, secret-free reason (server-side only).
	 * @param string $credentialId The credential UUID (for correlation).
	 *
	 * @return never
	 *
	 * @throws CredentialAccessDeniedException Always.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function deny(string $reason, string $credentialId): never {
		$this->logger->warning(
			'[CredentialBrokerService] request denied: ' . $reason,
			['credential' => $credentialId]
		);
		throw new CredentialAccessDeniedException(message: 'Request not permitted');
	}//end deny()
}//end class
