<?php

/**
 * SystemOperationCredentials — the two sessionless uses of an inject-only credential.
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

use Psr\Log\LoggerInterface;
use Throwable;

/**
 * A credential is normally used by its owner, a member of its organisation, or a
 * background caller that names one of those. Two callers have no such identity and
 * are served here, and only here:
 *
 *   - a public webhook receiver, which needs to know whether a delivery was signed
 *     with the secret held under the credential bound to its connection
 *     ({@see verifyWebhookSignature()}); the secret is used inside OpenRegister and
 *     only a boolean leaves;
 *   - a background job of an app on the credential's `allowedApps`, which needs the
 *     inject-only secret for its outbound call ({@see resolveForSystemOperation()}).
 *
 * Both run only with NO user session and only INSIDE OpenRegister's system-operation
 * scope. The credential's owner (personal scope) or its organisation (organisation
 * scope) is then the acting identity, and the broker's own guards run unchanged:
 * the allowed-app guard, the inject-only rule, the token-set and outside-vault
 * refusals. Every call writes one audit line naming the credential, the purpose, the
 * calling app, the acting identity and the result; never the secret.
 *
 * @spec openspec/changes/sessionless-inject-resolve/specs/credential-broker/spec.md#requirement-a-sessionless-credential-use-runs-only-inside-a-system-operation
 */
final class SystemOperationCredentials {
	/**
	 * Constructor.
	 *
	 * @param CredentialBrokerService  $broker    The broker whose guards decide the resolve.
	 * @param SystemOperationAdmission $admission The sessionless preconditions and acting identity.
	 * @param WebhookSignatureSchemes  $schemes   The HMAC schemes.
	 * @param LoggerInterface          $logger    The audit trail.
	 */
	public function __construct(
		private readonly CredentialBrokerService $broker,
		private readonly SystemOperationAdmission $admission,
		private readonly WebhookSignatureSchemes $schemes,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether a webhook delivery was signed with the secret held under a credential.
	 *
	 * The caller passes the credential bound to ITS webhook connection, never one named
	 * by the request. Returns false on a signature that does not verify and on every
	 * refusal; the reason is in the audit line.
	 *
	 * @param string               $credentialId The credential bound to the receiving connection.
	 * @param string               $appId        The calling app's own id.
	 * @param string               $scheme       `github`, `jira` or `tempo`.
	 * @param string               $payload      The raw request body.
	 * @param array<string, mixed> $headers      The request headers.
	 *
	 * @return bool True when the delivery is signed with the credential's secret.
	 *
	 * @spec openspec/changes/sessionless-inject-resolve/specs/credential-broker/spec.md#requirement-a-webhook-signature-is-verified-inside-openregister
	 */
	public function verifyWebhookSignature(
		string $credentialId,
		string $appId,
		string $scheme,
		string $payload,
		array $headers
	): bool {
		$audit = new SystemOperationAudit(credentialId: $credentialId, appId: $appId, purpose: 'webhook-signature:' . $scheme);
		try {
			if ($this->schemes->supports(scheme: $scheme) === false) {
				throw new SystemOperationRefusal(reason: 'unknown signature scheme');
			}

			$secret = $this->broker->resolveInjectableFor(request: $this->admission->admit(audit: $audit, forWebhook: true));
			if ($secret === null) {
				throw new SystemOperationRefusal(reason: 'a proxy credential is not used to verify a webhook');
			}

			$verified = $this->schemes->verify(scheme: $scheme, secret: $secret, payload: $payload, headers: $headers);
		} catch (Throwable $exception) {
			$this->record(audit: $audit, result: 'refused', reason: self::reasonOf(exception: $exception));
			return false;
		}

		$result = 'signature mismatch';
		if ($verified === true) {
			$result = 'verified';
		}

		$this->record(audit: $audit, result: $result);

		return $verified;
	}//end verifyWebhookSignature()

	/**
	 * Resolve an inject-only credential for a background job of an allowed app.
	 *
	 * Answers exactly what {@see CredentialBrokerService::resolveInjectable()} answers for
	 * the credential's owner or organisation: the secret of an inject-only credential, or
	 * null for a proxy credential (use {@see CredentialBrokerService::request()} instead).
	 *
	 * @param string $credentialId The credential.
	 * @param string $appId        The calling app's own id; must be on the credential's allowedApps.
	 * @param string $purpose      A short label for the audit line, such as `issue-tracker-poll`.
	 *
	 * @return string|null The secret, or null for a proxy credential.
	 *
	 * @throws CredentialAccessDeniedException When refused: a session is present, no system operation is active,
	 *                                         the app is not allowed, the owner is unknown or disabled, or a broker
	 *                                         guard refuses.
	 *
	 * @spec openspec/changes/sessionless-inject-resolve/specs/credential-broker/spec.md#requirement-a-background-job-of-an-allowed-app-resolves-an-inject-only-credential
	 */
	public function resolveForSystemOperation(string $credentialId, string $appId, string $purpose): ?string {
		$audit = new SystemOperationAudit(credentialId: $credentialId, appId: $appId, purpose: $purpose);
		try {
			$secret = $this->broker->resolveInjectableFor(request: $this->admission->admit(audit: $audit, forWebhook: false));
		} catch (Throwable $exception) {
			$this->record(audit: $audit, result: 'refused', reason: self::reasonOf(exception: $exception));
			if ($exception instanceof CredentialAccessDeniedException) {
				throw new CredentialAccessDeniedException(message: 'Request not permitted');
			}

			throw $exception;
		}

		$result = 'resolved';
		if ($secret === null) {
			$result = 'proxy credential, not resolved';
		}

		$this->record(audit: $audit, result: $result);

		return $secret;
	}//end resolveForSystemOperation()

	/**
	 * Write the audit line for one call. Never carries the secret.
	 *
	 * @param SystemOperationAudit $audit  The call.
	 * @param string               $result What happened.
	 * @param string               $reason Why it was refused, when it was.
	 *
	 * @return void
	 */
	private function record(SystemOperationAudit $audit, string $result, string $reason = ''): void {
		$this->logger->info(
			'[CredentialBroker] system-operation credential use',
			[
				'credential' => $audit->credentialId,
				'purpose' => $audit->purpose,
				'app' => $audit->appId,
				'actingIdentity' => $audit->actingIdentity,
				'result' => $result,
				'reason' => $reason,
			]
		);
	}//end record()

	/**
	 * A secret-free reason for a refusal: this class's own reason, or the exception class.
	 *
	 * @param Throwable $exception The refusal.
	 *
	 * @return string
	 */
	private static function reasonOf(Throwable $exception): string {
		if ($exception instanceof SystemOperationRefusal) {
			return $exception->reason;
		}

		if ($exception instanceof CredentialAccessDeniedException) {
			return 'a broker guard refused';
		}

		return 'failed: ' . $exception::class;
	}//end reasonOf()
}//end class
