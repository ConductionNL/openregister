<?php

/**
 * Guards 2 to 4 of the credential broker: the allowed app, the provider and its kind.
 *
 * Moved out of CredentialBrokerService unchanged: the calling app must be in the
 * credential's allowedApps, the provider must be in the catalogue or be an admitted
 * app-declared provider usable only by its declaring app, and the provider's kind is
 * read the same way for every path. A denial is logged with its real reason and thrown
 * as a static CredentialAccessDeniedException, exactly as the broker did.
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
 * The allowed-app, provider and provider-kind guards of the credential broker.
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-declared-provider-is-guarded-by-the-same-four-guards-as-a-reviewed-provider
 */
final class CredentialProviderGuard {

	/**
	 * The pre-existing credential kind: one opaque string in one header.
	 *
	 * @var string
	 */
	public const KIND_SECRET = 'secret';

	/**
	 * The credential kind whose stored secret is a whole OAuth2 token set.
	 *
	 * @var string
	 */
	public const KIND_OAUTH2_SET = 'oauth2-token-set';

	/**
	 * The credential kind whose stored secret is an OAuth2 client secret.
	 *
	 * @var string
	 */
	public const KIND_CLIENT_CREDENTIALS = 'client-credentials';

	/**
	 * Constructor.
	 *
	 * @param CredentialSources $sources The provider catalogue and the declared-provider admission.
	 * @param LoggerInterface   $logger  Where a denial is logged with its real reason.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly CredentialSources $sources,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Guard 2: the calling app must be listed in the credential's allowedApps.
	 *
	 * @param array<string, mixed> $data         The admitted credential's data.
	 * @param string               $appId        The calling app id.
	 * @param string               $credentialId The credential uuid.
	 *
	 * @return void
	 *
	 * @throws CredentialAccessDeniedException When the app is not allowed.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-declared-provider-is-guarded-by-the-same-four-guards-as-a-reviewed-provider
	 */
	public function assertAppAllowed(array $data, string $appId, string $credentialId): void {
		$allowedApps = ($data['allowedApps'] ?? []);
		if (is_array($allowedApps) === false || in_array($appId, $allowedApps, true) === false) {
			$this->deny(reason: 'app "' . $appId . '" not in allowedApps', credentialId: $credentialId);
		}
	}//end assertAppAllowed()

	/**
	 * Guard 3: the credential's provider, from the catalogue or as an admitted declared provider.
	 *
	 * @param array<string, mixed> $data         The admitted credential's data.
	 * @param string               $credentialId The credential uuid.
	 *
	 * @return array<string, mixed> The provider entry.
	 *
	 * @throws CredentialAccessDeniedException When the provider is unknown or not admitted.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-declared-provider-is-guarded-by-the-same-four-guards-as-a-reviewed-provider
	 */
	public function resolveProvider(array $data, string $credentialId): array {
		$providerId = (string)($data['provider'] ?? '');
		$provider   = $this->sources->catalogue->get($providerId);
		if ($provider !== null) {
			return $provider;
		}

		$declared = $this->sources->declared;
		if ($declared === null || $declared->isDeclaredIdentifier(identifier: $providerId) === false) {
			$this->deny(reason: 'unknown provider "' . $providerId . '"', credentialId: $credentialId);
		}

		return $this->admittedDeclaredProvider(declared: $declared, data: $data, credentialId: $credentialId);
	}//end resolveProvider()

	/**
	 * An app-declared provider, only when it is admitted and the credential is its declaring app's alone.
	 *
	 * @param DeclaredProviderResolver $declared     The declared-provider admission.
	 * @param array<string, mixed>     $data         The admitted credential's data.
	 * @param string                   $credentialId The credential uuid.
	 *
	 * @return array<string, mixed> The admitted provider entry.
	 *
	 * @throws CredentialAccessDeniedException When it is not admitted or not limited to its declaring app.
	 */
	private function admittedDeclaredProvider(DeclaredProviderResolver $declared, array $data, string $credentialId): array {
		$providerId = (string)($data['provider'] ?? '');
		$state      = $declared->resolve(identifier: $providerId);
		if ($state['entry'] === null) {
			$this->deny(
				reason: 'declared provider "' . $providerId . '" is not admitted (' . $state['status'] . ')',
				credentialId: $credentialId
			);
		}

		if (($data['allowedApps'] ?? null) !== [$state['origin']]) {
			$this->deny(
				reason: 'declared provider "' . $providerId . '" is usable only by its declaring app',
				credentialId: $credentialId
			);
		}

		return $state['entry'];
	}//end admittedDeclaredProvider()

	/**
	 * The provider's credential kind; an unknown or missing kind is the plain secret kind.
	 *
	 * @param array<string, mixed> $provider The provider entry.
	 *
	 * @return string One of the KIND_* values, the outside-vault kind or the GitHub App kind.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-injection-is-selected-by-kind
	 */
	public function kindOf(array $provider): string {
		$kind  = trim((string)($provider['kind'] ?? ''));
		$known = [
			self::KIND_OAUTH2_SET,
			OutsideCustody::KIND,
			GitHubAppInstallationTokens::KIND,
			self::KIND_CLIENT_CREDENTIALS,
		];
		if (in_array($kind, $known, true) === true) {
			return $kind;
		}

		return self::KIND_SECRET;
	}//end kindOf()

	/**
	 * Whether a provider is inject-only: never proxied, its secret reachable only app-side.
	 *
	 * @param array<string, mixed> $provider The provider entry.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-an-inject-only-credential-is-never-proxied
	 */
	public function isInjectOnly(array $provider): bool {
		return ($provider['inject_only'] ?? false) === true;
	}//end isInjectOnly()

	/**
	 * Whether a kind's secret is rotated by the broker and so never handed out.
	 *
	 * @param string $kind The credential kind.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-token-set-is-never-resolved-app-side
	 */
	public function secretStaysInside(string $kind): bool {
		return $kind === self::KIND_OAUTH2_SET || $kind === self::KIND_CLIENT_CREDENTIALS;
	}//end secretStaysInside()

	/**
	 * Log the real reason and refuse with the static message.
	 *
	 * @param string $reason       The reason, logged only.
	 * @param string $credentialId The credential uuid.
	 *
	 * @return never
	 *
	 * @throws CredentialAccessDeniedException Always.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-declared-provider-is-guarded-by-the-same-four-guards-as-a-reviewed-provider
	 */
	public function deny(string $reason, string $credentialId): never {
		$this->logger->warning(
			'[CredentialBrokerService] request denied: ' . $reason,
			['credential' => $credentialId]
		);
		throw new CredentialAccessDeniedException(message: 'Request not permitted');
	}//end deny()
}//end class
