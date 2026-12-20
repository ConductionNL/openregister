<?php

/**
 * SystemOperationRefusal — a sessionless credential use refused before the broker was asked.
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
 * Carries a secret-free reason for the audit line; the caller only ever sees the
 * generic access-denied message.
 *
 * @spec openspec/changes/sessionless-inject-resolve/specs/credential-broker/spec.md#requirement-a-sessionless-credential-use-runs-only-inside-a-system-operation
 */
final class SystemOperationRefusal extends CredentialAccessDeniedException {
	/**
	 * Constructor.
	 *
	 * @param string $reason Why the use was refused; never contains a secret.
	 */
	public function __construct(public readonly string $reason) {
		parent::__construct(message: 'Request not permitted');
	}//end __construct()
}//end class
