<?php

/**
 * Refuses a credential request the way the broker does.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/credential-broker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

use Psr\Log\LoggerInterface;

/**
 * Logs the real, secret-free reason of a refusal server-side and hands back the static refusal.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final class CredentialDenial {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Where the reason is logged.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Log the reason and return the refusal to throw; its message never carries the reason.
	 *
	 * @param string $reason       The real, secret-free reason (server-side only).
	 * @param string $credentialId The credential UUID (for correlation), or empty.
	 *
	 * @return CredentialAccessDeniedException The refusal with the broker's static message.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function refuse(string $reason, string $credentialId): CredentialAccessDeniedException {
		$this->logger->warning(CredentialAccessDeniedException::LOG_PREFIX . $reason, ['credential' => $credentialId]);
		return new CredentialAccessDeniedException(message: 'Request not permitted');
	}//end refuse()
}//end class
