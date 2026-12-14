<?php

/**
 * ConfigServices: the app and system configuration readers of a mapper, and its shared organisation reads.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Support;

use OCA\OpenRegister\Db\OrganisationReadCache;
use OCP\IAppConfig;
use OCP\IConfig;

/**
 * The two configuration services: app values and system values.
 *
 * @spec openspec/specs/tenant-lifecycle/spec.md#requirement-organisation-and-multitenancy-configuration-api
 */
final readonly class ConfigServices {
	/**
	 * Bundle the services.
	 *
	 * @param IAppConfig $appConfig App configuration (app values such as the default organisation).
	 * @param IConfig    $config    System configuration (system values such as the table prefix).
	 * @param OrganisationReadCache|null $reads Organisation rows shared across requests, null to read every time.
	 */
	public function __construct(
		public IAppConfig $appConfig,
		public IConfig $config,
		public ?OrganisationReadCache $reads = null,
	) {
	}//end __construct()
}//end class
