<?php

/**
 * CredentialSystemScope — whether the broker is called inside OpenRegister's system-operation scope.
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

use OCA\OpenRegister\Service\SystemOperationContext;

/**
 * The one place the credential broker asks whether a system operation is active, so
 * {@see SystemOperationCredentials} can be tested without entering a real scope.
 *
 * @spec openspec/changes/sessionless-inject-resolve/specs/credential-broker/spec.md#requirement-a-sessionless-credential-use-runs-only-inside-a-system-operation
 */
class CredentialSystemScope {
	/**
	 * Whether the current code runs inside {@see SystemOperationContext::run()}.
	 *
	 * @return bool True inside a system operation.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SystemOperationContext is a static scope holder on this branch.
	 *
	 * @spec openspec/changes/sessionless-inject-resolve/specs/credential-broker/spec.md#requirement-a-sessionless-credential-use-runs-only-inside-a-system-operation
	 */
	public function isActive(): bool {
		return SystemOperationContext::isActive();
	}//end isActive()
}//end class
