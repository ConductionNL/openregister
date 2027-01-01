<?php

/**
 * Marks an OAuth2 credential as needing to be re-linked and announces it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-an-invalid-grant-moves-the-credential-to-relink-needed-and-fails-closed
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

use OCA\OpenRegister\Event\CredentialRelinkRequiredEvent;

/**
 * The relink bookkeeping of an OAuth2 refresh: the credential object's status
 * moves to `relink_needed` with the reason, and the owner is told once.
 *
 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-an-invalid-grant-moves-the-credential-to-relink-needed-and-fails-closed
 */
final class CredentialRelinkMarker {

	/**
	 * Constructor.
	 *
	 * @param CredentialMetadataMirror $mirror   Writes the status onto the credential object.
	 * @param CredentialRelinkNotifier $notifier Announces the relink to the owner.
	 */
	public function __construct(
		private readonly CredentialMetadataMirror $mirror,
		private readonly CredentialRelinkNotifier $notifier,
	) {
	}//end __construct()

	/**
	 * Mark a credential relink_needed and announce it.
	 *
	 * @param OAuth2RefreshTarget $target The credential whose grant is gone.
	 * @param string              $reason Why: `invalid_grant` or `no_refresh_token`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-an-invalid-grant-moves-the-credential-to-relink-needed-and-fails-closed
	 */
	public function mark(OAuth2RefreshTarget $target, string $reason): void {
		$credential = $target->credential;
		$this->mirror->write(
			credentialId: $target->credentialId,
			metadata: ['status' => 'relink_needed', 'lastError' => $reason]
		);

		$this->notifier->announce(
			event: new CredentialRelinkRequiredEvent(
				credentialId: $target->credentialId,
				provider: (string)($credential['provider'] ?? ''),
				owner: (string)($credential['owner'] ?? ''),
				reason: $reason
			)
		);
	}//end mark()
}//end class
