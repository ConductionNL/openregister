<?php

/**
 * Pass-through shadows of global functions for OCA\OpenRegister\Notifications\Service\Notification, switched by FunctionShadow.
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

namespace OCA\OpenRegister\Notifications\Service\Notification;

use OCA\OpenRegister\Tests\Support\FunctionShadow;

if (function_exists('OCA\\OpenRegister\\Notifications\\Service\\Notification\\class_exists') === false) {
	/**
	 * Shadow of \class_exists().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return mixed
	 */
	function class_exists(mixed ...$args): mixed {
		return FunctionShadow::call('class_exists', $args);
	}
}

if (function_exists('OCA\\OpenRegister\\Notifications\\Service\\Notification\\gethostname') === false) {
	/**
	 * Shadow of \gethostname().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return mixed
	 */
	function gethostname(mixed ...$args): mixed {
		return FunctionShadow::call('gethostname', $args);
	}
}

if (function_exists('OCA\\OpenRegister\\Notifications\\Service\\Notification\\random_bytes') === false) {
	/**
	 * Shadow of \random_bytes().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return mixed
	 */
	function random_bytes(mixed ...$args): mixed {
		return FunctionShadow::call('random_bytes', $args);
	}
}
