<?php

/**
 * OpenRegister GitHubSettingsStores
 *
 * The app and user configuration the GitHub handler reads its tokens and repositories from.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Configuration
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

use OCP\IAppConfig;
use OCP\IConfig;

/**
 * The app and user configuration the GitHub handler reads its tokens and repositories from.
 *
 * @spec openspec/specs/configuration-import/spec.md
 */
final class GitHubSettingsStores
{
	/**
	 * Bundle the app and the user configuration.
	 *
	 * @param IAppConfig $appConfig App configuration.
	 * @param IConfig    $config    User configuration.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/configuration-import/spec.md
	 */
	public function __construct(
		public readonly IAppConfig $appConfig,
		public readonly IConfig $config,
	) {
	}//end __construct()
}//end class
