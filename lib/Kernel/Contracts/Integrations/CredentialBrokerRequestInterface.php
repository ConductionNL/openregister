<?php
/**
 * CredentialBrokerRequestInterface: an outbound request made with a brokered credential, the secret never leaving the broker.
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

/**
 * An outbound request made with a brokered credential, the secret never leaving the broker.
 *
 * A role of CredentialBrokerInterface; type a caller against the role it uses instead of the whole interface.
 */
interface CredentialBrokerRequestInterface {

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
	 * @deprecated Use send() with a BrokerCaller and a BrokerOutboundCall; request() leaves in the next major release.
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
	 * Broker a single constrained outbound call: the typed form of request(), with every guard.
	 *
	 * @param BrokerCaller       $caller The credential, the calling app and the acting user (null: a system call).
	 * @param BrokerOutboundCall $call   The method, the provider-relative path, extra headers and the raw body.
	 *
	 * @return array{status: int, headers: array<string, mixed>, body: string} The upstream status, headers and body.
	 *
	 * @throws \OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException When a guard fails closed.
	 * @throws \OCA\OpenRegister\Service\Credential\CredentialUpstreamException When the call fails at the transport level.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function send(BrokerCaller $caller, BrokerOutboundCall $call): array;
}//end interface
