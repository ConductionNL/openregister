<?php

/**
 * CredentialGuardParts — builds the broker guards for one call.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

use Throwable;

/**
 * Guard 1 (admission), Guard 2 (the provider guard) and the secret reader for one
 * broker call, wired from the broker's own dependencies.
 *
 * The broker builds one per call, telling it whether the guards may see the session
 * user (they may not inside a background call or an HMAC match), so every guard of
 * that call sees the same user.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final class CredentialGuardParts {

	/**
	 * Constructor.
	 *
	 * @param CredentialSources    $sources       Object store, vault and provider catalogue.
	 * @param CredentialPrincipals $principals    Session user, organisation membership, shares and grants.
	 * @param CredentialOutbound   $outbound      HTTP client, tokens and logger.
	 * @param bool                 $ignoreSession True when the guards must not see the session user.
	 */
	public function __construct(
		private readonly CredentialSources $sources,
		private readonly CredentialPrincipals $principals,
		private readonly CredentialOutbound $outbound,
		private readonly bool $ignoreSession,
	) {
	}//end __construct()

	/**
	 * The call paths, minting and records of this call, built over these guards.
	 *
	 * @return CredentialBrokerParts The parts.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function parts(): CredentialBrokerParts {
		return new CredentialBrokerParts(guards: $this, sources: $this->sources, principals: $this->principals, outbound: $this->outbound);
	}//end parts()

	/**
	 * Whether a candidate matches a stored inject-only secret, answered without throwing.
	 *
	 * An empty acting identity is refused; any refusal or failure becomes
	 * `refused: <exception class>`, so an HMAC check never leaks why it failed.
	 *
	 * @param string   $credentialId The credential, by uuid or by name.
	 * @param string   $appId        The calling app.
	 * @param string   $actingUserId The identity the check acts as.
	 * @param callable $matches      Gets the stored secret, answers whether it matches.
	 *
	 * @return string `valid`, `invalid` or `refused: <reason>`.
	 *
	 * @spec openspec/changes/credential-broker-webhook-verification/specs/credential-broker/spec.md#requirement-the-broker-verifies-an-inbound-hmac-without-the-secret-leaving-openregister
	 */
	public function matchInjectOnly(string $credentialId, string $appId, string $actingUserId, callable $matches): string {
		try {
			if (trim($actingUserId) === '') {
				$this->refuse(reason: 'an HMAC check must name the identity it acts as', credentialId: $credentialId);
			}

			return $this->parts()->injectablePath()->match(
				credentialId: $credentialId,
				appId: $appId,
				actingUserId: $actingUserId,
				matches: $matches
			);
		} catch (Throwable $e) {
			return 'refused: ' . get_class($e);
		}
	}//end matchInjectOnly()

	/**
	 * Logs a refusal with its real reason and throws the static access-denied answer.
	 *
	 * @param string $reason       The real reason, logged server-side only.
	 * @param string $credentialId The credential the refusal is about.
	 *
	 * @return never
	 *
	 * @throws CredentialAccessDeniedException Always.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function refuse(string $reason, string $credentialId): never {
		$this->outbound->logger->warning(CredentialAccessDeniedException::LOG_PREFIX . $reason, ['credential' => $credentialId]);
		throw new CredentialAccessDeniedException(message: 'Request not permitted');
	}//end refuse()

	/**
	 * Guard 1, bound to the session user this call may see.
	 *
	 * @return CredentialAdmission The access guard.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function admission(): CredentialAdmission {
		$sessionUser = null;
		if ($this->ignoreSession === false) {
			$sessionUser = $this->principals->userSession->getUser();
		}

		$shares = new CredentialShareAdmission(
			principals: $this->principals,
			sessionUser: $sessionUser,
			sharePrincipals: $this->principals->sharePrincipals,
			objectGrants: $this->principals->objectGrants,
		);
		$lookup = new CredentialLookup(objectService: $this->sources->objectService, logger: $this->outbound->logger);

		return new CredentialAdmission(lookup: $lookup, shares: $shares);
	}//end admission()

	/**
	 * Guard 2 and the provider's kind.
	 *
	 * @return CredentialProviderGuard The provider guard.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function providers(): CredentialProviderGuard {
		return new CredentialProviderGuard(sources: $this->sources, outbound: $this->outbound);
	}//end providers()

	/**
	 * Reads a credential's stored secret.
	 *
	 * @return CredentialSecretReader The secret reader.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function secrets(): CredentialSecretReader {
		return new CredentialSecretReader(sources: $this->sources, outbound: $this->outbound);
	}//end secrets()
}//end class
