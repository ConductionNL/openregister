<?php

/**
 * OpenRegister SystemUserId
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * The identifier OpenRegister writes as `_owner` when no user session is active.
 *
 * It lives in the Kernel so that every area can name it without depending on
 * OrganisationService, which keeps the same value as SYSTEM_USER_ID_DEFAULT.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class SystemUserId {
	/**
	 * The default system identifier. The double-underscore prefix is rejected by
	 * Nextcloud's user-ID validator, so it cannot collide with a real user.
	 */
	public const DEFAULT_ID = '__system__';

	/**
	 * The app-config key under which an admin sets another system identifier.
	 */
	public const CONFIG_KEY = 'systemUserId';

	/**
	 * No instances: the class only carries the constants.
	 *
	 * @return void
	 */
	private function __construct() {
	}//end __construct()
}//end class
