<?php

/**
 * OAuth2RotationTools: The lock and the exchange a token rotation runs with.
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
 * The lock and the exchange a token rotation runs with.
 *
 * @spec openspec/specs/credential-oauth2-connect/spec.md
 */
final class OAuth2RotationTools {
	/**
	 * Bundle the services.
	 *
	 * @param CredentialLock $lock Excludes a second concurrent rotation of one credential.
	 * @param OAuth2RefreshExchange $exchange Spends the refresh token and classifies the answer.
	 *
	 * @spec openspec/specs/credential-oauth2-connect/spec.md
	 */
	public function __construct(
		public readonly CredentialLock $lock,
		public readonly OAuth2RefreshExchange $exchange,
	) {
	}//end __construct()
}//end class
