<?php

/**
 * Pass-through shadows of global functions for OCA\OpenRegister\Service, switched by FunctionShadow.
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

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Tests\Support\FunctionShadow;

if (function_exists('OCA\\OpenRegister\\Service\\file_get_contents') === false) {
	/**
	 * Shadow of \file_get_contents().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return mixed
	 */
	function file_get_contents(mixed ...$args): mixed {
		return FunctionShadow::call('file_get_contents', $args);
	}
}

if (function_exists('OCA\\OpenRegister\\Service\\file_exists') === false) {
	/**
	 * Shadow of \file_exists().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return mixed
	 */
	function file_exists(mixed ...$args): mixed {
		return FunctionShadow::call('file_exists', $args);
	}
}

if (function_exists('OCA\\OpenRegister\\Service\\class_exists') === false) {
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

if (function_exists('OCA\\OpenRegister\\Service\\glob') === false) {
	/**
	 * Shadow of \glob().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return mixed
	 */
	function glob(mixed ...$args): mixed {
		return FunctionShadow::call('glob', $args);
	}
}

if (function_exists('OCA\\OpenRegister\\Service\\json_encode') === false) {
	/**
	 * Shadow of \json_encode().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return mixed
	 */
	function json_encode(mixed ...$args): mixed {
		return FunctionShadow::call('json_encode', $args);
	}
}

if (function_exists('OCA\\OpenRegister\\Service\\opcache_get_status') === false) {
	/**
	 * Shadow of \opcache_get_status().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return mixed
	 */
	function opcache_get_status(mixed ...$args): mixed {
		return FunctionShadow::call('opcache_get_status', $args);
	}
}

if (function_exists('OCA\\OpenRegister\\Service\\register_shutdown_function') === false) {
	/**
	 * Shadow of \register_shutdown_function().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return mixed
	 */
	function register_shutdown_function(mixed ...$args): mixed {
		return FunctionShadow::call('register_shutdown_function', $args);
	}
}

if (function_exists('OCA\\OpenRegister\\Service\\function_exists') === false) {
	/**
	 * Shadow of \function_exists().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return mixed
	 */
	function function_exists(mixed ...$args): mixed {
		return FunctionShadow::call('function_exists', $args);
	}
}

if (function_exists('OCA\\OpenRegister\\Service\\file_put_contents') === false) {
	/**
	 * Shadow of \file_put_contents().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return mixed
	 */
	function file_put_contents(mixed ...$args): mixed {
		return FunctionShadow::call('file_put_contents', $args);
	}
}

if (function_exists('OCA\\OpenRegister\\Service\\fopen') === false) {
	/**
	 * Shadow of \fopen().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return mixed
	 */
	function fopen(mixed ...$args): mixed {
		return FunctionShadow::call('fopen', $args);
	}
}
