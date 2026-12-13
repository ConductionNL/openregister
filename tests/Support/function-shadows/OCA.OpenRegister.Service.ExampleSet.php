<?php

/**
 * Pass-through shadows of global functions for OCA\OpenRegister\Service\ExampleSet, switched by FunctionShadow.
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

namespace OCA\OpenRegister\Service\ExampleSet;

use OCA\OpenRegister\Tests\Support\FunctionShadow;

if (function_exists('OCA\\OpenRegister\\Service\\ExampleSet\\glob') === false) {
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

if (function_exists('OCA\\OpenRegister\\Service\\ExampleSet\\interface_exists') === false) {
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
