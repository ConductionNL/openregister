<?php

/**
 * Pass-through shadows of global functions for OCA\OpenRegister\Files\Service\File, switched by FunctionShadow.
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

namespace OCA\OpenRegister\Files\Service\File;

use OCA\OpenRegister\Tests\Support\FunctionShadow;

if (function_exists('OCA\\OpenRegister\\Files\\Service\\File\\fopen') === false) {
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

if (function_exists('OCA\\OpenRegister\\Files\\Service\\File\\tempnam') === false) {
	/**
	 * Shadow of \tempnam().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return mixed
	 */
	function tempnam(mixed ...$args): mixed {
		return FunctionShadow::call('tempnam', $args);
	}
}

if (function_exists('OCA\\OpenRegister\\Files\\Service\\File\\json_encode') === false) {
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
