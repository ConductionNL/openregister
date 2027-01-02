<?php

/**
 * CredentialBrokerParts — builds the collaborators the credential broker delegates to.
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
 * The broker's call paths, minting and records for one call, built over the guards
 * of that call.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final class CredentialBrokerParts {

	/**
	 * Constructor.
	 *
	 * @param CredentialGuardParts $guards     The guards of this call.
	 * @param CredentialSources    $sources    Object store, vault and provider catalogue.
	 * @param CredentialPrincipals $principals Session user and organisation membership.
	 * @param CredentialOutbound   $outbound   HTTP client, tokens and logger.
	 */
	public function __construct(
		private readonly CredentialGuardParts $guards,
		private readonly CredentialSources $sources,
		private readonly CredentialPrincipals $principals,
		private readonly CredentialOutbound $outbound,
	) {
	}//end __construct()

	/**
	 * The proxied call path.
	 *
	 * @return BrokerCallPath The call path for this call.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function callPath(): BrokerCallPath {
		return new BrokerCallPath(
			admission: $this->guards->admission(),
			providers: $this->guards->providers(),
			dispatch: new BrokerCallDispatch(secrets: $this->guards->secrets(), principals: $this->principals, outbound: $this->outbound),
			guard: new BrokerCallGuard(logger: $this->outbound->logger)
		);
	}//end callPath()

	/**
	 * The inject-only paths.
	 *
	 * @return InjectableSecretPath The inject-only paths for this call.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function injectablePath(): InjectableSecretPath {
		return new InjectableSecretPath(
			admission: $this->guards->admission(),
			providers: $this->guards->providers(),
			secrets: $this->guards->secrets(),
			store: new InjectableSecretStore(
				reads: new InjectableSecretRead(sources: $this->sources, outbound: $this->outbound),
				writes: new InjectableSecretWrites(writer: $this->outbound->tokens->secretWriter, logger: $this->outbound->logger)
			)
		);
	}//end injectablePath()

	/**
	 * Minting into the given register and schema.
	 *
	 * @param string $register The credentials register.
	 * @param string $schema   The credential schema.
	 *
	 * @return CredentialMinting The minting path.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function minting(string $register, string $schema): CredentialMinting {
		return new CredentialMinting(sources: $this->sources, outbound: $this->outbound, register: $register, schema: $schema);
	}//end minting()

	/**
	 * The credential records: provider lookup and forgetting.
	 *
	 * @return CredentialRecords The records.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function records(): CredentialRecords {
		return new CredentialRecords(objectService: $this->sources->objectService, store: $this->sources->credentialStore);
	}//end records()
}//end class
