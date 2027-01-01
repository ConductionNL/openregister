<?php
/**
 * CredentialBrokerInjectionInterface: resolving and rewriting a secret that a caller injects into its own request.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Integrations
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/credential-broker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Integrations;

use OCA\OpenRegister\Service\Credential\InjectableSecretRequest;

/**
 * Resolving and rewriting a secret that a caller injects into its own request.
 *
 * A role of CredentialBrokerInterface; type a caller against the role it uses instead of the whole interface.
 */
interface CredentialBrokerInjectionInterface {

	/**
	 * Resolve the raw secret of an inject-only credential, after the broker admitted the caller.
	 *
	 * @param string      $credentialId         The credential object UUID.
	 * @param string      $appId                The calling app id.
	 * @param string|null $actingUserId         The asserted user of a sessionless caller.
	 * @param string|null $actingOrganisationId The asserted organisation of a sessionless caller.
	 *
	 * @return string|null The raw secret, or null when the credential is a proxy credential.
	 *
	 * @throws \OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException When a guard refuses the caller.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function resolveInjectable(
		string $credentialId,
		string $appId,
		?string $actingUserId=null,
		?string $actingOrganisationId=null,
	): ?string;

	/**
	 * Resolve the raw secret of an inject-only credential from one request, after the broker admitted the caller.
	 *
	 * @param InjectableSecretRequest $request The credential, the calling app and the asserted identities.
	 *
	 * @return string|null The raw secret, or null when the credential is a proxy credential.
	 *
	 * @throws \OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException When a guard refuses the caller.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function resolveInjectableFor(InjectableSecretRequest $request): ?string;

	/**
	 * Replace the stored secret of an inject-only credential under the same id, after the broker admitted the caller.
	 *
	 * @param InjectableSecretRequest $request The credential, the calling app and the asserted identities.
	 * @param string                  $secret  The new secret.
	 *
	 * @return void
	 *
	 * @throws \OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException When a guard or the write refuses.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-an-allowed-app-rewrites-an-inject-only-secret-in-place
	 */
	public function rewriteInjectable(InjectableSecretRequest $request, #[\SensitiveParameter] string $secret): void;
}//end interface
