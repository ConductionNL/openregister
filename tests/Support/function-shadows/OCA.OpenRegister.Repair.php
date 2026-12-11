<?php

/**
 * Pass-through shadows of global functions for OCA\OpenRegister\Repair, switched by FunctionShadow.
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

namespace OCA\OpenRegister\Repair;

use OCA\OpenRegister\Tests\Support\FunctionShadow;

if (function_exists('OCA\\OpenRegister\\Repair\\openssl_pkey_new') === false) {
	/**
	 * Shadow of \openssl_pkey_new().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return mixed
	 */
	function openssl_pkey_new(mixed ...$args): mixed {
		return FunctionShadow::call('openssl_pkey_new', $args);
	}
}

if (function_exists('OCA\\OpenRegister\\Repair\\openssl_pkey_get_details') === false) {
	/**
	 * Shadow of \openssl_pkey_get_details().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return mixed
	 */
	function openssl_pkey_get_details(mixed ...$args): mixed {
		return FunctionShadow::call('openssl_pkey_get_details', $args);
	}
}

if (function_exists('OCA\\OpenRegister\\Repair\\file_exists') === false) {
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

if (function_exists('OCA\\OpenRegister\\Repair\\file_get_contents') === false) {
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
