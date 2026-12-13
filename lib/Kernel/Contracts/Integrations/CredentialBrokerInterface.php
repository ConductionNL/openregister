<?php
/**
 * CredentialBrokerInterface: the credential broker other areas mint, use and forget credentials through.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Credential\CredentialMint;
use OCA\OpenRegister\Service\Credential\CredentialMintOptions;

/**
 * Mints a credential, brokers a call on it, resolves an inject-only secret and removes it again.
 *
 * Integrations owns the credential broker; Configuration (export keys, one-use job keys,
 * the federated configuration store) asks through this port. Every guard of the broker
 * applies unchanged: the port only names what the callers use.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
interface CredentialBrokerInterface {

	/**
	 * Register slug holding the credential metadata objects.
	 *
	 * @var string
	 */
	public const REGISTER = 'credential-broker';

	/**
	 * Schema slug of the credential metadata objects.
	 *
	 * @var string
	 */
	public const SCHEMA = 'brokeredcredential';

	/**
	 * Broker a single constrained outbound call on a credential's behalf.
	 *
	 * @param string                $credentialId The credential object UUID.
	 * @param string                $appId        The calling app id (the caller's own id in process).
	 * @param string                $method       The HTTP method.
	 * @param string                $path         The provider-relative path, never a full URL.
	 * @param array<string, string> $headers      Extra request headers (the auth header is the broker's).
	 * @param string|null           $body         The raw request body.
	 * @param string|null           $actingUserId The asserted user of a sessionless caller; ignored with a session.
	 *
	 * @return array{status: int, headers: array<string, mixed>, body: string} The upstream status, headers and body.
	 *
	 * @throws \OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException When a guard fails closed.
	 * @throws \OCA\OpenRegister\Service\Credential\CredentialUpstreamException When the call fails at the transport level.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function request(
		string $credentialId,
		string $appId,
		string $method,
		string $path,
		array $headers=[],
		?string $body=null,
		?string $actingUserId=null,
	): array;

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
	 * Replace the stored secret of an inject-only credential under the same id, after the broker admitted the caller.
	 *
	 * @param \OCA\OpenRegister\Service\Credential\InjectableSecretRequest $request The credential, the calling app and the identities a sessionless caller asserts.
	 * @param string $secret The new secret.
	 *
	 * @return void
	 *
	 * @throws \OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException When a guard refuses, the credential is not a plain inject-only secret, or the write is refused.
	 *
	 * @spec openspec/changes/broker-rewrites-an-injectable-secret-in-place/specs/credential-broker/spec.md#requirement-an-allowed-app-rewrites-an-inject-only-secret-in-place
	 */
	public function rewriteInjectable(\OCA\OpenRegister\Service\Credential\InjectableSecretRequest $request, #[\SensitiveParameter] string $secret): void;

	/**
	 * Persist a credential object and store its secret.
	 *
	 * @param CredentialMint        $mint    The name, provider, owner and connection metadata.
	 * @param CredentialMintOptions $options The allowed apps, the secret, the scope and the organisation.
	 *
	 * @return ObjectEntity The persisted credential object; its UUID is the credential id.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function mintCredential(CredentialMint $mint, #[\SensitiveParameter] CredentialMintOptions $options): ObjectEntity;

	/**
	 * The provider of a credential, or null when there is no such credential or it cannot be read.
	 *
	 * @param string $credentialId The credential object UUID.
	 *
	 * @return string|null The provider id.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function providerOf(string $credentialId): ?string;

	/**
	 * Remove a credential object and its stored secret; both are attempted.
	 *
	 * @param string $credentialId The credential object UUID.
	 * @param string $scope        The scope the secret is stored under (`personal` or `organisation`).
	 *
	 * @return void
	 *
	 * @throws \RuntimeException When the object or the secret could not be removed.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function forget(string $credentialId, string $scope): void;
}//end interface
