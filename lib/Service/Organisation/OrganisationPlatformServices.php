<?php

/**
 * The configuration, settings and logging services of the organisation service.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Organisation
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

namespace OCA\OpenRegister\Service\Organisation;

use OCA\OpenRegister\Kernel\Contracts\Core\SettingsServiceInterface;
use OCP\IAppConfig;
use OCP\IConfig;
use Psr\Log\LoggerInterface;

/**
 * User and app configuration, the optional settings service and the logger, for
 * {@see \OCA\OpenRegister\Service\OrganisationService}.
 *
 * @spec openspec/specs/saas-multi-tenant/spec.md
 */
final class OrganisationPlatformServices {
	/**
	 * Constructor.
	 *
	 * @param IConfig                       $config          User and system configuration.
	 * @param IAppConfig                    $appConfig       App configuration.
	 * @param LoggerInterface               $logger          The logger.
	 * @param SettingsServiceInterface|null $settingsService The settings service, when wired.
	 */
	public function __construct(
		public readonly IConfig $config,
		public readonly IAppConfig $appConfig,
		public readonly LoggerInterface $logger,
		public readonly ?SettingsServiceInterface $settingsService = null,
	) {
	}//end __construct()
}//end class
