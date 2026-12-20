<?php

/**
 * OAuth2ReauthorisationGuard — finds the credential a re-authorisation repairs.
 *
 * Split out of {@see OAuth2ConnectionWriter}. A re-authorisation overwrites a
 * credential in place, so the provider and, where one is pinned, the instance host
 * are refused if they would change: that would re-point a credential rather than
 * repair it. The refusal runs before any exchange.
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

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use RuntimeException;

/**
 * Loads the credential a re-authorisation targets, refusing one it would re-point.
 *
 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-a-re-authorised-credential-returns-to-active-in-place
 */
class OAuth2ReauthorisationGuard {
	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objectService Loads the credential being re-authorised.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
	) {
	}//end __construct()

	/**
	 * Load the credential a re-authorisation targets, refusing one it would re-point.
	 *
	 * @param OAuth2FlowClaims $flow The verified state claims.
	 * @param string|null $instanceBaseUrl The host named in the claims.
	 *
	 * @return array<string, mixed>|null The existing credential's data, or null for a new connection.
	 *
	 * @throws RuntimeException When the credential is gone, or the re-authorisation would re-point it.
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-a-re-authorised-credential-returns-to-active-in-place
	 */
	public function target(OAuth2FlowClaims $flow, ?string $instanceBaseUrl): ?array {
		$credentialId = $flow->trimmed(key: 'cid');
		if ($credentialId === '') {
			return null;
		}

		$data = $this->storedData(credentialId: $credentialId);
		if ((string)($data['provider'] ?? '') !== $flow->string(key: 'p')) {
			throw new RuntimeException(message: 'a re-authorisation may not change a credential\'s provider');
		}

		$this->assertSameHost(data: $data, instanceBaseUrl: $instanceBaseUrl);

		return $data;
	}//end target()

	/**
	 * The stored data of the credential a re-authorisation names.
	 *
	 * @param string $credentialId The credential UUID.
	 *
	 * @return array<string, mixed> The property bag, without `@self`.
	 *
	 * @throws RuntimeException When the credential no longer exists.
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-a-re-authorised-credential-returns-to-active-in-place
	 */
	private function storedData(string $credentialId): array {
		$entity = (new OAuth2CredentialObjects(objectService: $this->objectService))->find(credentialId: $credentialId);
		if ($entity === null) {
			throw new RuntimeException(message: 'the credential being re-authorised no longer exists');
		}

		$data = $entity->jsonSerialize();
		unset($data['@self']);

		return $data;
	}//end storedData()

	/**
	 * Refuse a re-authorisation that would move a credential's pinned host.
	 *
	 * @param array<string, mixed> $data The stored property bag.
	 * @param string|null $instanceBaseUrl The host named in the claims.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When a pinned host would change.
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-a-per-account-host-is-pinned-at-mint-and-immutable-afterwards
	 */
	private function assertSameHost(array $data, ?string $instanceBaseUrl): void {
		$pinned = trim((string)($data['instanceBaseUrl'] ?? ''));
		if ($pinned !== '' && $pinned !== $instanceBaseUrl) {
			throw new RuntimeException(message: 'a re-authorisation may not change a credential\'s pinned host');
		}
	}//end assertSameHost()
}//end class
