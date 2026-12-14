<?php

/**
 * Pass-through shadows of global functions for OCA\OpenRegister\Service\Import, switched by FunctionShadow.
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

namespace OCA\OpenRegister\Service\Import;

use OCA\OpenRegister\Tests\Support\FunctionShadow;

if (function_exists('OCA\\OpenRegister\\Service\\Import\\fopen') === false) {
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

if (function_exists('OCA\\OpenRegister\\Service\\Import\\tempnam') === false) {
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

if (function_exists('OCA\\OpenRegister\\Service\\Import\\copy') === false) {
	/**
	 * Shadow of \copy().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return mixed
	 */
	function copy(mixed ...$args): mixed {
		return FunctionShadow::call('copy', $args);
	}
}

if (function_exists('OCA\\OpenRegister\\Service\\Import\\unlink') === false) {
	/**
	 * Shadow of \unlink().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return mixed
	 */
	function unlink(mixed ...$args): mixed {
		return FunctionShadow::call('unlink', $args);
	}
}

if (function_exists('OCA\\OpenRegister\\Service\\Import\\file_put_contents') === false) {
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
