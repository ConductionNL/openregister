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
