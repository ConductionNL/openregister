<?php

/**
 * SystemOperationCredentials — the scalar-argument entry point to SystemCredentialAccess.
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
 * The same two sessionless uses as {@see SystemCredentialAccess}, taking plain values so a
 * consuming app that cannot hard-depend on OpenRegister's value classes can call it from the
 * server container. Every rule (inside a system operation, no session, allowed app, the
 * credential's owner or organisation as acting identity, one audit line) is that class's.
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-system-operation-resolves-an-inject-only-credential-as-its-owner
 */
class SystemOperationCredentials {
	/**
	 * Short scheme names a caller may pass, mapped to the delivery schemes.
	 *
	 * @var array<string, string>
	 */
	private const SCHEMES = [
		'github' => WebhookDelivery::SCHEME_GITHUB,
		'jira' => WebhookDelivery::SCHEME_JIRA,
		'tempo' => WebhookDelivery::SCHEME_TEMPO,
	];

	/**
	 * Constructor.
	 *
	 * @param SystemCredentialAccess $access The sessionless credential uses.
	 */
	public function __construct(private readonly SystemCredentialAccess $access) {
	}//end __construct()

	/**
	 * Whether a webhook delivery was signed with the secret held under the credential bound to the caller's connection.
	 *
	 * @param string               $credentialId The credential bound to the receiving connection (never from the request).
	 * @param string               $appId        The calling app's own id.
	 * @param string               $scheme       `github`, `jira` or `tempo` (or a WebhookDelivery scheme constant).
	 * @param string               $payload      The raw request body.
	 * @param array<string, mixed> $headers      The request headers, by name in any case.
	 *
	 * @return bool True when the signature verifies; false on a mismatch and on every refusal.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-system-operation-resolves-an-inject-only-credential-as-its-owner
	 */
	public function verifyWebhookSignature(string $credentialId, string $appId, string $scheme, string $payload, array $headers): bool {
		$delivery = new WebhookDelivery(scheme: (self::SCHEMES[$scheme] ?? $scheme), payload: $payload);
		return $this->access->verifyWebhookSignature(
			use: new SystemCredentialUse(credentialId: $credentialId, appId: $appId),
			delivery: $delivery->withHeaders(headers: $headers)
		);
	}//end verifyWebhookSignature()

	/**
	 * Resolve an inject-only credential for a background job of an app on its allowedApps.
	 *
	 * @param string $credentialId The credential.
	 * @param string $appId        The calling app's own id.
	 * @param string $purpose      A short label for the audit line, such as `issue-tracker-poll`.
	 *
	 * @return string|null The secret, or null for a proxy credential.
	 *
	 * @throws CredentialAccessDeniedException When refused.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-system-operation-resolves-an-inject-only-credential-as-its-owner
	 */
	public function resolveForSystemOperation(string $credentialId, string $appId, string $purpose): ?string {
		return $this->access->resolveForBackgroundJob(use: new SystemCredentialUse(credentialId: $credentialId, appId: $appId), purpose: $purpose);
	}//end resolveForSystemOperation()
}//end class
