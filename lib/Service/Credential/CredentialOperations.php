<?php

/**
 * The credential broker's operations behind its guards: secret writes, minting and records.
 *
 * Builds the three collaborators the broker hands an admitted request to, from the same
 * sources and outbound services the broker holds. The broker runs every guard before it
 * asks for one of them, so nothing here decides access.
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
 * @spec openspec/specs/credential-broker/spec.md#requirement-an-allowed-app-rewrites-an-inject-only-secret-in-place
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerStoreInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\HmacSignature;

/**
 * Builds the broker's secret writes, minting and records.
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-an-allowed-app-rewrites-an-inject-only-secret-in-place
 */
final class CredentialOperations {

	/**
	 * Constructor.
	 *
	 * @param CredentialSources  $sources  The credential metadata, secret store and provider catalogue.
	 * @param CredentialOutbound $outbound The HTTP client, token services and logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly CredentialSources $sources,
		private readonly CredentialOutbound $outbound,
	) {
	}//end __construct()

	/**
	 * The writes to an admitted inject-only credential, through the configured secret writer.
	 *
	 * @return InjectableSecretWrites
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-an-allowed-app-rewrites-an-inject-only-secret-in-place
	 */
	public function writes(): InjectableSecretWrites {
		return new InjectableSecretWrites(writer: $this->outbound->tokens->secretWriter, logger: $this->outbound->logger);
	}//end writes()

	/**
	 * The minting of a new credential object in the broker's register and schema.
	 *
	 * @return CredentialMinting
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-credential-metadata-schema
	 */
	public function minting(): CredentialMinting {
		return new CredentialMinting(
			sources: $this->sources,
			outbound: $this->outbound,
			register: CredentialBrokerStoreInterface::REGISTER,
			schema: CredentialBrokerStoreInterface::SCHEMA
		);
	}//end minting()

	/**
	 * The reads and removals of stored credential records.
	 *
	 * @return CredentialRecords
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-credential-metadata-schema
	 */
	public function records(): CredentialRecords {
		return new CredentialRecords(objectService: $this->sources->objectService, store: $this->sources->credentialStore);
	}//end records()

	/**
	 * The secret-store slot of an admitted credential.
	 *
	 * @param string               $uuid The credential's uuid.
	 * @param array<string, mixed> $data The admitted credential's data.
	 *
	 * @return CredentialSlot The slot.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-an-allowed-app-rewrites-an-inject-only-secret-in-place
	 */
	public function slotOf(string $uuid, array $data): CredentialSlot {
		return $this->writes()::slotOf(uuid: $uuid, data: $data);
	}//end slotOf()

	/**
	 * The host-lock and allow-rule checks of a brokered call (Guards 3 and 4).
	 *
	 * @return BrokerCallGuard
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-declared-provider-is-guarded-by-the-same-four-guards-as-a-reviewed-provider
	 */
	public function callGuard(): BrokerCallGuard {
		return new BrokerCallGuard(logger: $this->outbound->logger);
	}//end callGuard()

	/**
	 * The outbound HTTP call that carries an admitted request.
	 *
	 * @return BrokerHttpCall
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-upstream-transport-failures-carry-a-secret-free-real-reason
	 */
	public function httpCall(): BrokerHttpCall {
		return new BrokerHttpCall(clientService: $this->outbound->clientService, logger: $this->outbound->logger);
	}//end httpCall()

	/**
	 * The access to an OAuth2 token set, refreshed when its margin requires.
	 *
	 * @return OAuth2TokenSetAccess
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-token-set-is-never-resolved-app-side
	 */
	public function tokenSetAccess(): OAuth2TokenSetAccess {
		return new OAuth2TokenSetAccess(tokens: $this->outbound->tokens, logger: $this->outbound->logger);
	}//end tokenSetAccess()

	/**
	 * Whether an inbound HMAC signature matches a stored secret.
	 *
	 * @param HmacSignature $signature The algorithm, encoding, message and claimed signature.
	 * @param string        $stored    The stored secret.
	 *
	 * @return bool True on a match.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function hmacMatches(HmacSignature $signature, #[\SensitiveParameter] string $stored): bool {
		return (new HmacSecretMatch())->matches(signature: $signature, stored: $stored) === true;
	}//end hmacMatches()
}//end class
