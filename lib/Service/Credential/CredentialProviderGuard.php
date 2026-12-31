<?php

/**
 * CredentialProviderGuard — Guards 2 and 3 of the credential broker: the allowed app and the provider.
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
 * Checks that the calling app may use an admitted credential, and resolves the
 * credential's provider: the reviewed catalogue first, then an admitted app
 * declaration. Every refusal logs a secret-free reason and throws the static
 * access-denied exception, exactly as the broker does.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final class CredentialProviderGuard {

	/**
	 * Constructor.
	 *
	 * @param CredentialSources  $sources  The provider catalogue and the declaration admission.
	 * @param CredentialOutbound $outbound The logger the refusals go to.
	 */
	public function __construct(
		private readonly CredentialSources $sources,
		private readonly CredentialOutbound $outbound,
	) {
	}//end __construct()

	/**
	 * Guard 2: refuse a calling app the credential does not list in `allowedApps`.
	 *
	 * @param array<string, mixed> $data         The admitted credential's data.
	 * @param string               $appId        The calling app.
	 * @param string               $credentialId The `credential` object UUID.
	 *
	 * @return void
	 *
	 * @throws CredentialAccessDeniedException When the app is not allowed.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function assertAppAllowed(array $data, string $appId, string $credentialId): void {
		$allowedApps = ($data['allowedApps'] ?? []);
		if (is_array($allowedApps) === false || in_array($appId, $allowedApps, true) === false) {
			$this->deny(reason: 'app "' . $appId . '" not in allowedApps', credentialId: $credentialId);
		}
	}//end assertAppAllowed()

	/**
	 * Guard 3: the credential's provider, from the read-only catalogue first, then an admitted declaration.
	 *
	 * The reviewed catalogue always wins: its identifiers carry no colon, and it is
	 * consulted before the declaration layer is reached. Anything not admitted denies.
	 *
	 * @param array<string, mixed> $data         The admitted credential's data.
	 * @param string               $credentialId The `credential` object UUID.
	 *
	 * @return array<string, mixed> The provider entry.
	 *
	 * @throws CredentialAccessDeniedException When the provider is unknown or not admitted.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function provider(array $data, string $credentialId): array {
		$providerId = (string) ($data['provider'] ?? '');
		$provider   = $this->sources->catalogue->get($providerId);
		if ($provider !== null) {
			return $provider;
		}

		$declared = $this->sources->declared;
		if ($declared === null || $declared->isDeclaredIdentifier(identifier: $providerId) === false) {
			$this->deny(reason: 'unknown provider "' . $providerId . '"', credentialId: $credentialId);
		}

		return $this->admittedDeclaredProvider(declared: $declared, data: $data, credentialId: $credentialId);
	}//end provider()

	/**
	 * The kind of an admitted credential's provider.
	 *
	 * @param array<string, mixed> $data         The admitted credential's data.
	 * @param string               $credentialId The `credential` object UUID.
	 *
	 * @return CredentialKind The provider's kind.
	 *
	 * @throws CredentialAccessDeniedException When the provider is unknown or not admitted.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function kindOf(array $data, string $credentialId): CredentialKind {
		return new CredentialKind(provider: $this->provider(data: $data, credentialId: $credentialId));
	}//end kindOf()

	/**
	 * The entry of an admitted declared provider, for a credential scoped to the declaring app only.
	 *
	 * The credential must allow exactly the declaring app. Guard 2 has already checked the
	 * calling app is in `allowedApps`, so together they keep a declared provider usable by
	 * the app that declared it and nobody else, whatever path minted the credential.
	 *
	 * @param DeclaredProviderResolver $declared     The declaration admission.
	 * @param array<string, mixed>     $data         The admitted credential's data.
	 * @param string                   $credentialId The `credential` object UUID.
	 *
	 * @return array<string, mixed> The declared provider entry.
	 *
	 * @throws CredentialAccessDeniedException When the declaration is not admitted or the credential reaches other apps.
	 *
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-a-declared-provider-is-usable-only-by-the-app-that-declared-it
	 */
	private function admittedDeclaredProvider(DeclaredProviderResolver $declared, array $data, string $credentialId): array {
		$state  = $declared->resolve(identifier: (string) ($data['provider'] ?? ''));
		$reason = self::declaredProviderRefusal(state: $state, data: $data);
		if ($reason !== null || $state['entry'] === null) {
			$this->deny(reason: (string) $reason, credentialId: $credentialId);
		}

		return $state['entry'];
	}//end admittedDeclaredProvider()

	/**
	 * Why a credential may not use its declared provider, or null when it may.
	 *
	 * @param array{status: string, origin: string, lane: string, entry: array<string, mixed>|null} $state The declaration admission.
	 * @param array<string, mixed>                                                                $data  The admitted credential's data.
	 *
	 * @return string|null The secret-free reason; null when the declaration is admitted and the credential reaches only its declaring app.
	 *
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-a-declared-provider-is-usable-only-by-the-app-that-declared-it
	 */
	private static function declaredProviderRefusal(array $state, array $data): ?string {
		$providerId = (string) ($data['provider'] ?? '');
		if ($state['entry'] === null) {
			return 'declared provider "' . $providerId . '" is not admitted (' . $state['status'] . ')';
		}

		if (($data['allowedApps'] ?? null) !== [$state['origin']]) {
			return 'declared provider "' . $providerId . '" is usable only by its declaring app';
		}

		return null;
	}//end declaredProviderRefusal()

	/**
	 * Log a secret-free reason and throw the static access-denied exception, for this
	 * guard and for the broker paths that refuse after it.
	 *
	 * @param string $reason       The real, secret-free reason (server-side only).
	 * @param string $credentialId The credential UUID, for correlation.
	 *
	 * @return never
	 *
	 * @throws CredentialAccessDeniedException Always.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function deny(string $reason, string $credentialId): never {
		$this->outbound->logger->warning(
			CredentialAccessDeniedException::LOG_PREFIX . $reason,
			['credential' => $credentialId]
		);
		throw new CredentialAccessDeniedException(message: 'Request not permitted');
	}//end deny()
}//end class
