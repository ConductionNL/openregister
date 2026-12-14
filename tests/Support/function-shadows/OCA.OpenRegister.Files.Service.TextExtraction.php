<?php

/**
 * Pass-through shadows of global functions for OCA\OpenRegister\Files\Service\TextExtraction, switched by FunctionShadow.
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

namespace OCA\OpenRegister\Files\Service\TextExtraction;

use OCA\OpenRegister\Tests\Support\FunctionShadow;

if (function_exists('OCA\\OpenRegister\\Files\\Service\\TextExtraction\\class_exists') === false) {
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

if (function_exists('OCA\\OpenRegister\\Files\\Service\\TextExtraction\\tempnam') === false) {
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

if (function_exists('OCA\\OpenRegister\\Files\\Service\\TextExtraction\\fopen') === false) {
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

if (function_exists('OCA\\OpenRegister\\Files\\Service\\TextExtraction\\mb_detect_encoding') === false) {
	/**
	 * Shadow of \mb_detect_encoding().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return mixed
	 */
	function mb_detect_encoding(mixed ...$args): mixed {
		return FunctionShadow::call('mb_detect_encoding', $args);
	}
}

if (function_exists('OCA\\OpenRegister\\Files\\Service\\TextExtraction\\mb_convert_encoding') === false) {
	/**
	 * Shadow of \mb_convert_encoding().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return mixed
	 */
	function mb_convert_encoding(mixed ...$args): mixed {
		return FunctionShadow::call('mb_convert_encoding', $args);
	}
}

if (function_exists('OCA\\OpenRegister\\Files\\Service\\TextExtraction\\function_exists') === false) {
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

if (function_exists('OCA\\OpenRegister\\Files\\Service\\TextExtraction\\fclose') === false) {
	/**
	 * Shadow of \fclose().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return mixed
	 */
	function fclose(mixed ...$args): mixed {
		return FunctionShadow::call('fclose', $args);
	}
}

if (function_exists('OCA\\OpenRegister\\Files\\Service\\TextExtraction\\iconv') === false) {
	/**
	 * Shadow of \iconv().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return mixed
	 */
	function iconv(mixed ...$args): mixed {
		return FunctionShadow::call('iconv', $args);
	}
}
