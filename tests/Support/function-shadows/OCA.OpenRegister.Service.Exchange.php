<?php

/**
 * Pass-through shadows of global functions for OCA\OpenRegister\Service\Exchange, switched by FunctionShadow.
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

namespace OCA\OpenRegister\Service\Exchange;

use OCA\OpenRegister\Tests\Support\FunctionShadow;

if (function_exists('OCA\\OpenRegister\\Service\\Exchange\\fopen') === false) {
	/**
	 * Shadow of \fopen().
	 *
	 * @param mixed ...$args The arguments.
	 *
	 * @return mixed The result.
	 */
	function fopen(mixed ...$args): mixed {
		return FunctionShadow::call('fopen', $args);
	}
}
