<?php

/**
 * SystemCredentialAccess — the two sessionless credential uses a system operation may make.
 *
 * The broker's resolve paths refuse a caller that has neither a session nor an asserted
 * acting user ("request denied: unauthenticated"). Two kinds of work legitimately run with
 * neither, and both run inside OpenRegister's system-operation scope:
 *
 *   (a) a public webhook receiver checking the signature of a delivery, and
 *   (b) an app's background job that needs an inject-only secret it is allowed to use.
 *
 * This class serves exactly those two, and nothing else. In both the credential's own
 * owner (personal scope) or organisation (organisation scope) is recorded as the acting
 * identity, and the broker's own guards then run unchanged on that identity: the
 * allowed-app guard, the inject-only rule, the token-set / client-secret / outside-vault
 * refusals. Both refuse with a session present (the session path stays the broker's) and
 * outside a system operation. Every call is written to the log as an audit line with the
 * credential id, the purpose, the calling app and the result, never the secret.
 *
 * (a) never returns the secret: it compares an HMAC server-side and answers a boolean.
 * (b) returns the secret to the trusted in-process caller exactly as resolveInjectable()
 * does, so inject-only stays inject-only and a proxy credential still answers null.
 *
 * Neither method is HTTP-routed: request input can name neither the credential nor the
 * calling app. The app reads the credential id from its own configuration.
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
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-system-operation-resolves-an-inject-only-credential-as-its-owner
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

use Throwable;

/**
 * Sessionless credential use inside a system operation: webhook verification and background resolves.
 *
 * Callers (an app's public webhook receiver or background job), inside
 * `SystemOperationContextInterface::run()`:
 *
 *     $use = new SystemCredentialUse(credentialId: $refFromAppConfig, appId: 'integriq');
 *     $ok  = $access->verifyWebhookSignature(
 *         use: $use,
 *         delivery: (new WebhookDelivery(scheme: WebhookDelivery::SCHEME_JIRA, payload: $rawBody))->withHeaders($headers)
 *     );
 *     $key = $access->resolveForBackgroundJob(use: $use);
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-system-operation-resolves-an-inject-only-credential-as-its-owner
 */
class SystemCredentialAccess {
	/**
	 * The audit purpose of a background resolve.
	 */
	private const PURPOSE_BACKGROUND = 'background-job';

	/**
	 * The audit purpose of a webhook verification (the scheme is appended).
	 */
	private const PURPOSE_WEBHOOK = 'webhook-verification:';

	/**
	 * Constructor.
	 *
	 * @param CredentialBrokerService $broker The broker whose guards decide.
	 * @param SystemCredentialChecks  $checks The caller check and the credential records.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly CredentialBrokerService $broker,
		private readonly SystemCredentialChecks $checks,
	) {
	}//end __construct()

	/**
	 * (a) Verify a webhook delivery's signature against the one credential the app bound to it.
	 *
	 * Answers false on every failure: a wrong or missing signature, an unknown scheme, a
	 * credential the app may not use, a proxy credential, no system operation, a session.
	 * The secret is read, used for one HMAC comparison and dropped; it is never returned,
	 * logged or echoed.
	 *
	 * @param SystemCredentialUse $use      The credential id the app stored for this webhook, and the app.
	 * @param WebhookDelivery     $delivery The scheme, raw body and headers.
	 *
	 * @return bool True only when the signature matches.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-system-operation-resolves-an-inject-only-credential-as-its-owner
	 */
	public function verifyWebhookSignature(SystemCredentialUse $use, WebhookDelivery $delivery): bool {
		$purpose = self::PURPOSE_WEBHOOK . $delivery->scheme;
		try {
			$secret = $this->admittedSecret(use: $use, purpose: $purpose);
		} catch (Throwable) {
			return false;
		}

		$result = match (true) {
			$secret === null => 'refused: not an inject-only credential',
			(new WebhookSignatures())->matches(delivery: $delivery, secret: $secret) => 'valid',
			default => 'invalid',
		};
		$this->checks->records->audit(use: $use, outcome: ['purpose' => $purpose, 'result' => $result]);

		return $result === 'valid';
	}//end verifyWebhookSignature()

	/**
	 * (b) Resolve an inject-only secret for a background job of an app the credential allows.
	 *
	 * The secret goes back to the trusted in-process caller, which injects it into its
	 * outbound call, exactly as {@see CredentialBrokerService::resolveInjectable()}. A proxy
	 * credential answers null (call the broker's request path instead).
	 *
	 * @param SystemCredentialUse $use     The credential id from the app's own configuration, and the app.
	 * @param string              $purpose A short label for the audit line, such as `issue-tracker-poll`.
	 *
	 * @return string|null The secret, or null for a proxy credential.
	 *
	 * @throws CredentialAccessDeniedException Outside a system operation, with a session, or when a broker guard refuses.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-system-operation-resolves-an-inject-only-credential-as-its-owner
	 */
	public function resolveForBackgroundJob(SystemCredentialUse $use, string $purpose = self::PURPOSE_BACKGROUND): ?string {
		$secret = $this->admittedSecret(use: $use, purpose: $purpose);
		$result = match ($secret) {
			null => 'proxy credential',
			default => 'resolved',
		};
		$this->checks->records->audit(use: $use, outcome: ['purpose' => $purpose, 'result' => $result]);

		return $secret;
	}//end resolveForBackgroundJob()

	/**
	 * Resolve through the broker's guards with the credential's owner or organisation as the acting identity.
	 *
	 * @param SystemCredentialUse $use     The credential and calling app.
	 * @param string              $purpose The audit purpose.
	 *
	 * @return string|null The secret, or null for a proxy credential.
	 *
	 * @throws CredentialAccessDeniedException When refused here or by a broker guard (audited).
	 */
	private function admittedSecret(SystemCredentialUse $use, string $purpose): ?string {
		$identity = $this->identityFor(use: $use, purpose: $purpose);
		$request  = new InjectableSecretRequest(
			credentialId: $use->credentialId,
			appId: $use->appId,
			actingUserId: $identity['owner'],
			actingOrganisationId: $identity['organisation']
		);
		try {
			return $this->broker->resolveInjectableFor(request: $request);
		} catch (Throwable $e) {
			$this->checks->records->audit(use: $use, outcome: ['purpose' => $purpose, 'result' => 'refused: ' . get_class($e)]);
			throw new CredentialAccessDeniedException(message: 'Request not permitted');
		}
	}//end admittedSecret()

	/**
	 * The acting identity for this use: the credential's owner and organisation.
	 *
	 * @param SystemCredentialUse $use     The credential and calling app.
	 * @param string              $purpose The audit purpose.
	 *
	 * @return array{owner: string|null, organisation: string|null}
	 *
	 * @throws CredentialAccessDeniedException When the caller is refused or the credential is not found (audited).
	 */
	private function identityFor(SystemCredentialUse $use, string $purpose): array {
		$refusal  = $this->checks->caller->refusal(use: $use);
		$identity = null;
		if ($refusal === null) {
			$identity = $this->checks->records->identityOf(credentialId: $use->credentialId);
			$refusal  = 'credential not found';
		}

		if ($identity === null) {
			$this->checks->records->audit(use: $use, outcome: ['purpose' => $purpose, 'result' => 'refused: ' . $refusal]);
			throw new CredentialAccessDeniedException(message: 'Request not permitted');
		}

		return $identity;
	}//end identityFor()
}//end class
