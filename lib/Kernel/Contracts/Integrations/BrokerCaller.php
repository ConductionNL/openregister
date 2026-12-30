<?php

/**
 * BrokerCaller — who a background broker call is made for.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Integrations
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

namespace OCA\OpenRegister\Kernel\Contracts\Integrations;

/**
 * The credential, the calling app and the task's user of a background broker call, read by
 * {@see CredentialBrokerService::requestForBackgroundUser()}.
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-background-acting-user-resolution
 */
final class BrokerCaller {
	/**
	 * Constructor.
	 *
	 * @param string      $credentialId The `credential` object UUID.
	 * @param string      $appId        The calling app's own id.
	 * @param string|null $actingUserId The acting user: null for a system call (audited as `system`), otherwise the asserted user, kept as given.
	 */
	public function __construct(
		public readonly string $credentialId,
		public readonly string $appId,
		public readonly ?string $actingUserId = null,
	) {
	}//end __construct()
}//end class
