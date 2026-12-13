<?php

/**
 * Pass-through shadows of global functions for OCA\OpenRegister\Service\File, switched by FunctionShadow.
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

namespace OCA\OpenRegister\Service\File;

use OCA\OpenRegister\Tests\Support\FunctionShadow;

if (function_exists('OCA\\OpenRegister\\Service\\File\\class_exists') === false) {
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

if (function_exists('OCA\\OpenRegister\\Service\\File\\filesize') === false) {
	/**
	 * Shadow of \filesize().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return mixed
	 */
	function filesize(mixed ...$args): mixed {
		return FunctionShadow::call('filesize', $args);
	}
}

if (function_exists('OCA\\OpenRegister\\Service\\File\\file_put_contents') === false) {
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

if (function_exists('OCA\\OpenRegister\\Service\\File\\stream_get_contents') === false) {
	/**
	 * Shadow of \stream_get_contents().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return mixed
	 */
	function stream_get_contents(mixed ...$args): mixed {
		return FunctionShadow::call('stream_get_contents', $args);
	}
}

if (function_exists('OCA\\OpenRegister\\Service\\File\\fopen') === false) {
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

if (function_exists('OCA\\OpenRegister\\Service\\File\\fread') === false) {
	/**
	 * Shadow of \fread().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return mixed
	 */
	function fread(mixed ...$args): mixed {
		return FunctionShadow::call('fread', $args);
	}
}

if (function_exists('OCA\\OpenRegister\\Service\\File\\stream_get_meta_data') === false) {
	/**
	 * Shadow of \stream_get_meta_data().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return mixed
	 */
	function stream_get_meta_data(mixed ...$args): mixed {
		return FunctionShadow::call('stream_get_meta_data', $args);
	}
}

if (function_exists('OCA\\OpenRegister\\Service\\File\\ini_get') === false) {
	/**
	 * Shadow of \ini_get().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return mixed
	 */
	function ini_get(mixed ...$args): mixed {
		return FunctionShadow::call('ini_get', $args);
	}
}

if (function_exists('OCA\\OpenRegister\\Service\\File\\interface_exists') === false) {
	/**
	 * Shadow of \interface_exists().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return mixed
	 */
	function interface_exists(mixed ...$args): mixed {
		return FunctionShadow::call('interface_exists', $args);
	}
}
