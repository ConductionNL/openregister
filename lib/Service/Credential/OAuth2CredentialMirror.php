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
use RuntimeException;
use Throwable;

/**
 * Writes non-secret connection metadata onto the stored credential object.
 */
final class OAuth2CredentialMirror {
	/**
	 * Constructor.
	 *
	 * @param OAuth2MetadataWriter     $writer   Finds the credential object and merges metadata onto it.
	 * @param CredentialRelinkNotifier $notifier Tells the credential's owner that a relink is needed.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly OAuth2MetadataWriter $writer,
		private readonly CredentialRelinkNotifier $notifier,
	) {
	}//end __construct()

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
		return $this->writer->uuidOf(credentialId: $credentialId);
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
		$this->writer->write(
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
	 * @param OAuth2RefreshTarget $target The credential being refreshed.
	 * @param string              $reason The provider's OAuth2 error code.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-an-invalid-grant-moves-the-credential-to-relink-needed-and-fails-closed
	 */
	public function markRelinkNeeded(OAuth2RefreshTarget $target, string $reason): void {
		$this->writer->write(
			credentialId: $target->credentialId,
			metadata: ['status' => 'relink_needed', 'lastError' => $reason]
		);

		$this->notifier->announce(
			event: new CredentialRelinkRequiredEvent(
				credentialId: $target->credentialId,
				provider: (string)($target->credential['provider'] ?? ''),
				owner: (string)($target->credential['owner'] ?? ''),
				reason: $reason
			)
		);
	}//end markRelinkNeeded()
}//end class
