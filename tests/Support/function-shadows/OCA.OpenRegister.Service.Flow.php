<?php

/**
 * Pass-through shadows of global functions for OCA\OpenRegister\Service\Flow, switched by FunctionShadow.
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

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Tests\Support\FunctionShadow;

if (function_exists('OCA\\OpenRegister\\Service\\Flow\\gethostname') === false) {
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

if (function_exists('OCA\\OpenRegister\\Service\\Flow\\getmypid') === false) {
	/**
	 * Shadow of \getmypid().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return mixed
	 */
	function getmypid(mixed ...$args): mixed {
		return FunctionShadow::call('getmypid', $args);
	}
}
