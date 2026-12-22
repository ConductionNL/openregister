<?php

/**
 * OAuth2RefreshHold: The lock and the diagnostics of one refresh service.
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

use Psr\Log\LoggerInterface;

/**
 * The lock and the diagnostics of one refresh service.
 *
 * @spec openspec/specs/credential-oauth2-connect/spec.md
 */
final class OAuth2RefreshHold {
	/**
	 * Bundle the services.
	 *
	 * @param CredentialLock $lock Excludes a second concurrent rotation of one credential.
	 * @param LoggerInterface $logger Secret-free diagnostics.
	 *
	 * @spec openspec/specs/credential-oauth2-connect/spec.md
	 */
	public function __construct(
		public readonly CredentialLock $lock,
		public readonly LoggerInterface $logger,
	) {
	}//end __construct()
}//end class
