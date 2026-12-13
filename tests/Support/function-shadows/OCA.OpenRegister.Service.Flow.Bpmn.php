<?php

/**
 * Pass-through shadows of global functions for OCA\OpenRegister\Service\Flow\Bpmn, switched by FunctionShadow.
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

namespace OCA\OpenRegister\Service\Flow\Bpmn;

use OCA\OpenRegister\Tests\Support\FunctionShadow;

if (\function_exists('OCA\\OpenRegister\\Service\\Flow\\Bpmn\\function_exists') === false) {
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
