<?php

/**
 * OpenRegister federated config platform
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Settings\SettingsAuditTrail;

/**
 * The session, the instance configuration and the settings audit trail of the federated configuration API.
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */
final class FederatedConfigPlatform {
	/**
	 * Bundle the services.
	 *
	 * @param FederatedConfigSettings $settings   The session and the instance configuration.
	 * @param SettingsAuditTrail|null $auditTrail Puts a trust-configuration change on the audit trail.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function __construct(
		public readonly FederatedConfigSettings $settings,
		public readonly ?SettingsAuditTrail $auditTrail = null,
	) {
	}//end __construct()
}//end class
