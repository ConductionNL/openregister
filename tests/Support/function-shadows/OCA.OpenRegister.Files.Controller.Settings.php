<?php

/**
 * Pass-through shadows of global functions for OCA\OpenRegister\Files\Controller\Settings, switched by FunctionShadow.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Controller\Settings;

use OCA\OpenRegister\Tests\Support\FunctionShadow;

if (function_exists('OCA\\OpenRegister\\Files\\Controller\\Settings\\curl_init') === false) {
	/**
	 * Shadow of \curl_init().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return mixed
	 */
	function curl_init(mixed ...$args): mixed {
		return FunctionShadow::call('curl_init', $args);
	}
}
