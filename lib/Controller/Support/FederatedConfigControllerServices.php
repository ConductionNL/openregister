<?php

/**
 * OpenRegister FederatedConfigController services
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

use OCA\OpenRegister\Service\Config\FederatedConfigAccessInterface;
use OCA\OpenRegister\Service\Config\FederatedConfigServiceInterface;
use OCA\OpenRegister\Service\Settings\SettingsAuditTrail;
use OCP\IConfig;

/**
 * The collaborators of FederatedConfigController, wired by DI autowiring.
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */
final class FederatedConfigControllerServices {

	/**
	 * The federation engine.
	 *
	 * @var FederatedConfigServiceInterface
	 */
	public readonly FederatedConfigServiceInterface $service;

	/**
	 * Per-org publish/install gating.
	 *
	 * @var FederatedConfigAccessInterface
	 */
	public readonly FederatedConfigAccessInterface $access;

	/**
	 * Session, group manager and logger.
	 *
	 * @var ControllerSession
	 */
	public readonly ControllerSession $session;

	/**
	 * Reads the user's chosen store credential.
	 *
	 * @var IConfig
	 */
	public readonly IConfig $config;

	/**
	 * Puts a trust-configuration change on the audit trail.
	 *
	 * @var SettingsAuditTrail|null
	 */
	public readonly ?SettingsAuditTrail $auditTrail;

	/**
	 * Bundle the services.
	 *
	 * @param FederatedConfigStores   $stores   The configuration service and its access rules.
	 * @param FederatedConfigPlatform $platform The session, the instance configuration and the audit trail.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function __construct(FederatedConfigStores $stores, FederatedConfigPlatform $platform) {
		$this->service    = $stores->service;
		$this->access     = $stores->access;
		$this->session    = $platform->settings->session;
		$this->config     = $platform->settings->config;
		$this->auditTrail = $platform->auditTrail;
	}//end __construct()
}//end class
