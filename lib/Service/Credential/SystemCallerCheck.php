<?php

/**
 * SystemCallerCheck — whether a sessionless credential use is running where it may.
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

use OCA\OpenRegister\Kernel\Contracts\SystemOperationContextInterface;
use OCP\IUserSession;

/**
 * Admits a use only inside a running system operation and only without a user session.
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-system-operation-resolves-an-inject-only-credential-as-its-owner
 */
class SystemCallerCheck {
	/**
	 * Constructor.
	 *
	 * @param SystemOperationContextInterface $systemScope Whether a system operation is running.
	 * @param IUserSession                    $userSession A session present means the session path applies instead.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SystemOperationContextInterface $systemScope,
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * Why this use is refused before any lookup, or null when it may proceed.
	 *
	 * @param SystemCredentialUse $use The credential and calling app.
	 *
	 * @return string|null The reason, or null.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-system-operation-resolves-an-inject-only-credential-as-its-owner
	 */
	public function refusal(SystemCredentialUse $use): ?string {
		if ($use->isNamed() === false) {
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
}//end class
