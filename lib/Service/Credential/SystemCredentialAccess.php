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

use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerStoreInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\SystemOperationContextInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Sessionless credential use inside a system operation: webhook verification and background resolves.
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-system-operation-resolves-an-inject-only-credential-as-its-owner
 */
class SystemCredentialAccess {
	/**
	 * GitHub: `X-Hub-Signature-256: sha256=<hex HMAC-SHA256 of the raw body>`.
	 */
	public const SCHEME_GITHUB = 'github-sha256';

	/**
	 * Jira: `X-Hub-Signature: sha256=<hex HMAC-SHA256 of the raw body>`.
	 */
	public const SCHEME_JIRA = 'jira-sha256';

	/**
	 * Tempo: `Tempo-Signature: <hex HMAC-SHA256 of the raw body followed by Tempo-Timestamp>`.
	 * The stored secret may be one string or a JSON object of several shared secrets.
	 */
	public const SCHEME_TEMPO = 'tempo-sha256';

	/**
	 * The audit purposes.
	 */
	private const PURPOSE_WEBHOOK    = 'webhook-verification';
	private const PURPOSE_BACKGROUND = 'background-job';

	/**
	 * Constructor.
	 *
	 * @param CredentialBrokerService         $broker      The broker whose guards decide.
	 * @param SystemOperationContextInterface $systemScope Whether a system operation is running.
	 * @param ObjectOperationsInterface       $objects     Reads the credential's owner and organisation.
	 * @param IUserSession                    $userSession A session present means this path is refused.
	 * @param LoggerInterface                 $logger      The audit line.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly CredentialBrokerService $broker,
		private readonly SystemOperationContextInterface $systemScope,
		private readonly ObjectOperationsInterface $objects,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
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
	 * @param string                $credentialId The credential id the app stored for this webhook.
	 * @param string                $appId        The calling app's own id.
	 * @param string                $scheme       One of the SCHEME_* constants.
	 * @param string                $payload      The raw request body.
	 * @param array<string, string> $headers      The request headers (any casing).
	 *
	 * @return bool True only when the signature matches.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-system-operation-resolves-an-inject-only-credential-as-its-owner
	 */
	public function verifyWebhookSignature(
		string $credentialId,
		string $appId,
		string $scheme,
		string $payload,
		array $headers,
	): bool {
		$secret = $this->resolveAsOwner(credentialId: $credentialId, appId: $appId, purpose: self::PURPOSE_WEBHOOK . ':' . $scheme);
		if ($secret === null) {
			return false;
		}

		$valid = $this->signatureMatches(scheme: $scheme, secret: (string)($secret['secret'] ?? ''), payload: $payload, headers: $headers);
		$result = 'invalid';
		if ($valid === true) {
			$result = 'valid';
		}

		$this->audit(credentialId: $credentialId, appId: $appId, purpose: self::PURPOSE_WEBHOOK . ':' . $scheme, result: $result);

		return $valid;
	}//end verifyWebhookSignature()

	/**
	 * (b) Resolve an inject-only secret for a background job of an app the credential allows.
	 *
	 * The secret goes back to the trusted in-process caller, which injects it into its
	 * outbound call, exactly as {@see CredentialBrokerService::resolveInjectable()}. A proxy
	 * credential answers null (call the broker's request path instead).
	 *
	 * @param string $credentialId The credential id from the app's own configuration.
	 * @param string $appId        The calling app's own id.
	 *
	 * @return string|null The secret, or null for a proxy credential.
	 *
	 * @throws CredentialAccessDeniedException Outside a system operation, with a session, or when a broker guard refuses.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-system-operation-resolves-an-inject-only-credential-as-its-owner
	 */
	public function resolveForBackgroundJob(string $credentialId, string $appId): ?string {
		$secret = $this->resolveAsOwner(credentialId: $credentialId, appId: $appId, purpose: self::PURPOSE_BACKGROUND);
		if ($secret === null) {
			throw new CredentialAccessDeniedException(message: 'Request not permitted');
		}

		return $secret['secret'];
	}//end resolveForBackgroundJob()

	/**
	 * Resolve through the broker's guards with the credential's owner or organisation as the acting identity.
	 *
	 * @param string $credentialId The credential id.
	 * @param string $appId        The calling app's own id.
	 * @param string $purpose      The audit purpose.
	 *
	 * @return array{secret: string|null}|null The secret (null inside for a proxy credential), or null when refused.
	 */
	private function resolveAsOwner(string $credentialId, string $appId, string $purpose): ?array {
		$refusal = $this->refusal(credentialId: $credentialId, appId: $appId);
		if ($refusal !== null) {
			$this->audit(credentialId: $credentialId, appId: $appId, purpose: $purpose, result: 'refused: ' . $refusal);
			return null;
		}

		$identity = $this->ownerOf(credentialId: $credentialId);
		if ($identity === null) {
			$this->audit(credentialId: $credentialId, appId: $appId, purpose: $purpose, result: 'refused: credential not found');
			return null;
		}

		try {
			$secret = $this->broker->resolveInjectableFor(
				request: new InjectableSecretRequest(
					credentialId: $credentialId,
					appId: $appId,
					actingUserId: $identity['owner'],
					actingOrganisationId: $identity['organisation']
				)
			);
		} catch (Throwable $e) {
			$this->audit(credentialId: $credentialId, appId: $appId, purpose: $purpose, result: 'refused: ' . get_class($e));
			return null;
		}

		if ($secret === null && str_starts_with($purpose, self::PURPOSE_WEBHOOK) === true) {
			$this->audit(credentialId: $credentialId, appId: $appId, purpose: $purpose, result: 'refused: not an inject-only credential');
			return null;
		}

		if (str_starts_with($purpose, self::PURPOSE_BACKGROUND) === true) {
			$result = 'resolved';
			if ($secret === null) {
				$result = 'proxy credential';
			}

			$this->audit(credentialId: $credentialId, appId: $appId, purpose: $purpose, result: $result);
		}

		return ['secret' => $secret];
	}//end resolveAsOwner()

	/**
	 * Why this sessionless path is refused before any lookup, or null when it may proceed.
	 *
	 * @param string $credentialId The credential id.
	 * @param string $appId        The calling app's own id.
	 *
	 * @return string|null The reason, or null.
	 */
	private function refusal(string $credentialId, string $appId): ?string {
		if (trim($credentialId) === '' || trim($appId) === '') {
			return 'no credential or app named';
		}

		if ($this->systemScope->isActive() === false) {
			return 'not inside a system operation';
		}

		if ($this->userSession->getUser() !== null) {
			return 'a session is present; use the session path';
		}

		return null;
	}//end refusal()

	/**
	 * The credential's owner and organisation, read without tenant filtering (there is no session).
	 *
	 * @param string $credentialId The credential id.
	 *
	 * @return array{owner: string|null, organisation: string|null}|null The identities, or null when not found.
	 */
	private function ownerOf(string $credentialId): ?array {
		try {
			$credential = $this->objects->find(
				id: $credentialId,
				options: new ObjectFindOptions(
					register: CredentialBrokerStoreInterface::REGISTER,
					schema: CredentialBrokerStoreInterface::SCHEMA
				),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable) {
			return null;
		}

		if ($credential === null) {
			return null;
		}

		$data  = $credential->jsonSerialize();
		$owner = (string)($credential->getOwner() ?? ($data['owner'] ?? ''));
		$org   = (string)($data['organisation'] ?? '');

		$identity = ['owner' => null, 'organisation' => null];
		if ($owner !== '') {
			$identity['owner'] = $owner;
		}

		if ($org !== '') {
			$identity['organisation'] = $org;
		}

		return $identity;
	}//end ownerOf()

	/**
	 * Whether the delivery's signature header matches the HMAC of the payload under the secret.
	 *
	 * @param string                $scheme  One of the SCHEME_* constants.
	 * @param string                $secret  The stored secret.
	 * @param string                $payload The raw request body.
	 * @param array<string, string> $headers The request headers (any casing).
	 *
	 * @return bool
	 */
	private function signatureMatches(string $scheme, #[\SensitiveParameter] string $secret, string $payload, array $headers): bool {
		$headers = array_change_key_case($headers, CASE_LOWER);
		$signed  = match ($scheme) {
			self::SCHEME_GITHUB => ['header' => 'x-hub-signature-256', 'prefix' => 'sha256=', 'suffix' => ''],
			self::SCHEME_JIRA   => ['header' => 'x-hub-signature', 'prefix' => 'sha256=', 'suffix' => ''],
			self::SCHEME_TEMPO  => ['header' => 'tempo-signature', 'prefix' => '', 'suffix' => trim((string)($headers['tempo-timestamp'] ?? ''))],
			default => null,
		};
		if ($signed === null || ($scheme === self::SCHEME_TEMPO && $signed['suffix'] === '')) {
			return false;
		}

		$given = strtolower(trim((string)($headers[$signed['header']] ?? '')));
		if ($given === '' || str_starts_with($given, $signed['prefix']) === false) {
			return false;
		}

		$given = substr($given, strlen($signed['prefix']));
		foreach ($this->secretsOf(scheme: $scheme, secret: $secret) as $candidate) {
			if (hash_equals(hash_hmac('sha256', $payload . $signed['suffix'], $candidate), $given) === true) {
				return true;
			}
		}

		return false;
	}//end signatureMatches()

	/**
	 * The secrets to try: one, or for Tempo every value of a JSON object of shared secrets.
	 *
	 * @param string $scheme The scheme.
	 * @param string $secret The stored secret.
	 *
	 * @return list<string>
	 */
	private function secretsOf(string $scheme, #[\SensitiveParameter] string $secret): array {
		$decoded = null;
		if ($scheme === self::SCHEME_TEMPO) {
			$decoded = json_decode($secret, true);
		}

		if (is_array($decoded) === false) {
			$decoded = [$secret];
		}

		return array_values(array_filter($decoded, static fn (mixed $value): bool => is_string($value) === true && $value !== ''));
	}//end secretsOf()

	/**
	 * Write the audit line: credential, purpose, calling app and result; never the secret.
	 *
	 * @param string $credentialId The credential id.
	 * @param string $appId        The calling app.
	 * @param string $purpose      Why the credential was used.
	 * @param string $result       What came of it.
	 *
	 * @return void
	 */
	private function audit(string $credentialId, string $appId, string $purpose, string $result): void {
		$this->logger->info(
			'[CredentialBroker] system-operation credential use',
			[
				'credential' => $credentialId,
				'purpose'    => $purpose,
				'app'        => $appId,
				'result'     => $result,
			]
		);
	}//end audit()
}//end class
