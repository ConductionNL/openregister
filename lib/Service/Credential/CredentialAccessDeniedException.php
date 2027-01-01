<?php

/**
 * CredentialAccessDeniedException — a broker guard failed closed.
 *
 * Thrown by the credential broker when any of the four ordered guards (owner,
 * allowed-app, allow-rule, host-lock) or a precondition (missing token, missing
 * secret) rejects a request. It carries the REAL reason as its message for
 * server-side logging only — the controller maps every instance to a single
 * static, generic client error (`Request not permitted`, HTTP 403) so the
 * caller can never learn which guard failed (design.md D4, ADR-005 fail-closed).
 *
 * @category Exception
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
use RuntimeException;

/**
 * Signals a fail-closed broker guard rejection (maps to a static 403).
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
class CredentialAccessDeniedException extends RuntimeException {

	/**
	 * The prefix of the secret-free server-side log line written before this exception is thrown.
	 *
	 * @var string
	 */
	public const LOG_PREFIX = '[CredentialBrokerService] request denied: ';

	/**
	 * Log the real, secret-free reason server-side and return the refusal with the broker's static message.
	 *
	 * @param LoggerInterface $logger       Where the reason is logged.
	 * @param string          $reason       The real, secret-free reason (server-side only).
	 * @param string          $credentialId The credential UUID (for correlation), or empty.
	 *
	 * @return self The refusal to throw; its message never carries the reason.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public static function afterLogging(LoggerInterface $logger, string $reason, string $credentialId): self {
		$logger->warning(self::LOG_PREFIX . $reason, ['credential' => $credentialId]);
		return new self(message: 'Request not permitted');
	}//end afterLogging()
}//end class
