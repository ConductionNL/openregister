<?php

/**
 * Pass-through shadows of global functions for OCA\OpenRegister\Search\Service\Reporting, switched by FunctionShadow.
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

namespace OCA\OpenRegister\Search\Service\Reporting;

use OCA\OpenRegister\Tests\Support\FunctionShadow;

if (function_exists('OCA\\OpenRegister\\Search\\Service\\Reporting\\is_readable') === false) {
	/**
	 * Shadow of \is_readable().
	 *
	 * @param mixed ...$args The arguments of the real call.
	 *
	 * @return mixed What the real function or the active override returns.
	 */
	function is_readable(mixed ...$args): mixed {
		return FunctionShadow::call('is_readable', $args);
	}
}
