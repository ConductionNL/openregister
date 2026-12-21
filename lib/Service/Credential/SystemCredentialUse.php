<?php

/**
 * SystemCredentialUse — which credential a sessionless system operation uses, and for which app.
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

/**
 * The credential id (from the app's own configuration, never request input) and the calling app.
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-system-operation-resolves-an-inject-only-credential-as-its-owner
 */
final class SystemCredentialUse {
	/**
	 * Constructor.
	 *
	 * @param string $credentialId The credential id the app stored for this use.
	 * @param string $appId        The calling app's own id.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly string $credentialId,
		public readonly string $appId,
	) {
	}//end __construct()

	/**
	 * Whether both the credential and the calling app are named.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-system-operation-resolves-an-inject-only-credential-as-its-owner
	 */
	public function isNamed(): bool {
		return trim($this->credentialId) !== '' && trim($this->appId) !== '';
	}//end isNamed()
}//end class
