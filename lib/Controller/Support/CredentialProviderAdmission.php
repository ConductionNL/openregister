<?php

/**
 * CredentialProviderAdmission — which apps a credential may serve, given its provider.
 *
 * A reviewed catalogue provider keeps the requested allowedApps; an app-declared provider is
 * usable only while admitted and only by the app that declared it, on create and on update.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Credential\DeclaredProviderResolver;

/**
 * The declared-provider rules of the credential create and update endpoints.
 */
final class CredentialProviderAdmission {
	/**
	 * Constructor.
	 *
	 * @param CredentialControllerServices $services The credential controller services (catalogue, declared layer).
	 *
	 * @return void
	 */
	public function __construct(
		private readonly CredentialControllerServices $services,
	) {
	}//end __construct()

	/**
	 * The allowedApps a new credential gets for its provider, or null when the provider is unusable.
	 *
	 * A reviewed catalogue provider keeps the requested apps. An app-declared provider is
	 * accepted only while admitted, and its credential is scoped to the declaring app alone,
	 * whatever the request asked for. Anything else is refused.
	 *
	 * @param string             $provider The requested provider identifier.
	 * @param array<int, string> $allowed  The requested allowedApps.
	 *
	 * @return array<int, string>|null The allowedApps to mint with, or null to refuse.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-a-declared-provider-is-usable-only-by-the-app-that-declared-it
	 */
	public function usableAllowedApps(string $provider, array $allowed): ?array {
		if ($this->services->vault->catalogue->get($provider) !== null) {
			return $allowed;
		}

		$origin = $this->admittedOrigin(provider: $provider);
		if ($origin === null) {
			return null;
		}

		return [$origin];
	}//end usableAllowedApps()

	/**
	 * The app that declared an admitted provider, or null when the provider is not declared,
	 * not admitted, or has no declaring app.
	 *
	 * @param string $provider The requested provider identifier.
	 *
	 * @return string|null The declaring app.
	 *
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-a-declared-provider-is-usable-only-by-the-app-that-declared-it
	 */
	private function admittedOrigin(string $provider): ?string {
		$declared = $this->services->vault->declared;
		if ($declared === null || $declared->isDeclaredIdentifier(identifier: $provider) === false) {
			return null;
		}

		return self::originWhenAdmitted(state: $declared->resolve(identifier: $provider));
	}//end admittedOrigin()

	/**
	 * A resolved provider's declaring app, or null unless it is admitted and names one.
	 *
	 * @param array<string, mixed> $state The resolver's state for the provider.
	 *
	 * @return string|null The declaring app.
	 */
	private static function originWhenAdmitted(array $state): ?string {
		if ($state['status'] !== DeclaredProviderResolver::STATUS_ADMITTED || $state['origin'] === '') {
			return null;
		}

		return $state['origin'];
	}//end originWhenAdmitted()

	/**
	 * Whether an update adds an app other than the declaring one to a declared provider's credential.
	 *
	 * Only additions count: removing apps, or saving the list unchanged, is not a widening.
	 * A reviewed catalogue provider is never affected.
	 *
	 * @param array<string, mixed> $before The credential data as stored.
	 * @param array<string, mixed> $after  The credential data with the update applied.
	 *
	 * @return bool True when the update is refused.
	 *
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-a-declared-provider-is-usable-only-by-the-app-that-declared-it
	 */
	public function widensDeclaredProvider(array $before, array $after): bool {
		$origin = $this->declaringAppOf(provider: (string) ($before['provider'] ?? ''));
		if ($origin === '') {
			return false;
		}

		// Only an app that is neither the declaring one nor already allowed widens it.
		$added = array_diff(
			(new CredentialRequestValues())->allowedApps(value: ($after['allowedApps'] ?? [])),
			(new CredentialRequestValues())->allowedApps(value: ($before['allowedApps'] ?? [])),
			[$origin]
		);

		return $added !== [];
	}//end widensDeclaredProvider()

	/**
	 * The app that declared this provider, or '' for a reviewed catalogue provider or none.
	 *
	 * @param string $provider The provider identifier.
	 *
	 * @return string The declaring app id, or ''.
	 *
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-a-declared-provider-is-usable-only-by-the-app-that-declared-it
	 */
	private function declaringAppOf(string $provider): string {
		$declared = $this->services->vault->declared;
		if ($declared === null || $this->services->vault->catalogue->get($provider) !== null) {
			return '';
		}

		return $declared->declaringApp(identifier: $provider);
	}//end declaringAppOf()
}//end class
