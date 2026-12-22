<?php

/**
 * OAuth2CredentialMirror — keeps the credential object's non-secret metadata in step with its token set.
 *
 * Split out of {@see OAuth2RefreshService}: the refresh service decides when a token set
 * is rotated; this class owns the second store, the credential object, that mirrors the
 * set's non-secret facts (status, scopes, account, expiry) and records a relink request.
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

use DateTimeImmutable;
use OCA\OpenRegister\Event\CredentialRelinkRequiredEvent;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Writes non-secret connection metadata onto the stored credential object.
 */
final class OAuth2CredentialMirror {
	/**
	 * Constructor.
	 *
	 * @param OAuth2CredentialObjects $objects  The credential object store (RBAC and multitenancy off).
	 * @param CredentialRelinkNotifier $notifier Tells the credential's owner that a relink is needed.
	 * @param LoggerInterface         $logger   Secret-free diagnostics.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly OAuth2CredentialObjects $objects,
		private readonly CredentialRelinkNotifier $notifier,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Wire a mirror from the refresh collaborators.
	 *
	 * @param OAuth2RefreshStores $stores The token-set store and the credential object store.
	 * @param OAuth2RefreshSteps  $steps  The refresh exchange and the relink notifier.
	 * @param LoggerInterface     $logger Secret-free diagnostics.
	 *
	 * @return self The mirror.
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-non-secret-connection-metadata-lives-on-the-credential-object
	 */
	public static function from(OAuth2RefreshStores $stores, OAuth2RefreshSteps $steps, LoggerInterface $logger): self {
		return new self(
			objects: new OAuth2CredentialObjects(objectService: $stores->objectService),
			notifier: $steps->relinkNotifier,
			logger: $logger
		);
	}//end from()

	/**
	 * The uuid a stored credential is written under.
	 *
	 * @param string $credentialId The credential identifier.
	 *
	 * @return string The uuid.
	 *
	 * @throws RuntimeException When no credential with a uuid is stored under the identifier.
	 * @throws Throwable When the lookup itself fails.
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-non-secret-connection-metadata-lives-on-the-credential-object
	 */
	public function uuidOf(string $credentialId): string {
		$stored = $this->objects->find(credentialId: $credentialId);

		if ($stored === null || (string) $stored->getUuid() === '') {
			throw new RuntimeException('The credential is not stored.');
		}

		return (string) $stored->getUuid();
	}//end uuidOf()

	/**
	 * Mirror a stored token set's non-secret facts onto the credential object.
	 *
	 * @param string         $credentialId The credential uuid.
	 * @param OAuth2TokenSet $set          The set just stored.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-non-secret-connection-metadata-lives-on-the-credential-object
	 */
	public function mirrorSet(string $credentialId, OAuth2TokenSet $set): void {
		$this->write(
			credentialId: $credentialId,
			metadata: [
				'status' => 'active',
				'scopes' => $set->getScopes(),
				'account' => $set->getAccount(),
				'expiresAt' => $set->getExpiresAt()?->format(DATE_ATOM),
				'lastRefreshedAt' => (new DateTimeImmutable())->format(DATE_ATOM),
				'lastError' => '',
			]
		);
	}//end mirrorSet()

	/**
	 * Move a credential to `relink_needed`, announce it, and tell its owner.
	 *
	 * Best-effort on the announcement side: the caller is already raising a typed
	 * exception, and a notification backend that is down must not turn a recoverable
	 * relink into an unhandled error. The status write is what makes this happen once.
	 *
	 * @param array<string, mixed> $credential   The credential object's serialised data.
	 * @param string               $credentialId The credential UUID.
	 * @param string               $reason       The provider's OAuth2 error code.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-an-invalid-grant-moves-the-credential-to-relink-needed-and-fails-closed
	 */
	public function markRelinkNeeded(array $credential, string $credentialId, string $reason): void {
		$this->write(
			credentialId: $credentialId,
			metadata: ['status' => 'relink_needed', 'lastError' => $reason]
		);

		$this->notifier->announce(
			event: new CredentialRelinkRequiredEvent(
				credentialId: $credentialId,
				provider: (string)($credential['provider'] ?? ''),
				owner: (string)($credential['owner'] ?? ''),
				reason: $reason
			)
		);
	}//end markRelinkNeeded()

	/**
	 * Write non-secret metadata back onto the credential object.
	 *
	 * Runs with RBAC and multitenancy off: the caller may be a background sweep with no
	 * session, and the guard chain that admitted the credential already authorised it.
	 *
	 * @param string               $credentialId The credential UUID.
	 * @param array<string, mixed> $metadata     The properties to merge onto the object.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-non-secret-connection-metadata-lives-on-the-credential-object
	 */
	private function write(string $credentialId, array $metadata): void {
		try {
			$existing = $this->objects->find(credentialId: $credentialId);
			if ($existing === null || (string) $existing->getUuid() === '') {
				throw new RuntimeException('The credential is not stored.');
			}

			$data = $existing->jsonSerialize();
			unset($data['@self']);
			$this->objects->save(credentialId: (string) $existing->getUuid(), object: array_merge($data, $metadata));
		} catch (Throwable $writeFailure) {
			// The token set is already safe in the custody leaf; a stale mirror on the
			// object is corrected by the next read, so a failed write must not fail the call.
			$this->logger->warning('[OAuth2CredentialMirror] could not update credential metadata for ' . $credentialId . ': ' . $writeFailure->getMessage());
		}
	}//end write()
}//end class
