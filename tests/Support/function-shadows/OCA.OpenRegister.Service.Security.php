<?php

/**
 * Pass-through shadows of global functions for OCA\OpenRegister\Service\Security, switched by FunctionShadow.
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

namespace OCA\OpenRegister\Service\Security;

use OCA\OpenRegister\Tests\Support\FunctionShadow;

if (function_exists('OCA\\OpenRegister\\Service\\Security\\gethostbynamel') === false) {
	/**
	 * Shadow of \gethostbynamel().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return mixed
	 */
	function gethostbynamel(mixed ...$args): mixed {
		return FunctionShadow::call('gethostbynamel', $args);
	}
}

if (function_exists('OCA\\OpenRegister\\Service\\Security\\dns_get_record') === false) {
	/**
	 * Shadow of \dns_get_record().
	 *
	 * @param mixed ...$args The call's arguments.
	 *
	 * @return mixed
	 */
	function dns_get_record(mixed ...$args): mixed {
		return FunctionShadow::call('dns_get_record', $args);
	}
}
