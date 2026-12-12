<?php

/**
 * Pass-through shadows of global functions for OCA\OpenRegister\Notifications\Service\WebPush, switched by FunctionShadow.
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

namespace OCA\OpenRegister\Notifications\Service\WebPush;

use OCA\OpenRegister\Tests\Support\FunctionShadow;

if (function_exists('OCA\\OpenRegister\\Notifications\\Service\\WebPush\\extension_loaded') === false) {
	/**
	 * Shadow of \extension_loaded().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return mixed
	 */
	function extension_loaded(mixed ...$args): mixed {
		return FunctionShadow::call('extension_loaded', $args);
	}
}
