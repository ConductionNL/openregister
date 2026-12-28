<?php

/**
 * The pairs of a binding map, whether it keeps them in a BINDINGS constant or reads them with bindings().
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit;

/**
 * Binding maps move one family at a time from a BINDINGS constant to a JSON file read by bindings();
 * the architecture tests read either through this helper.
 */
final class BindingMapOf {

	/**
	 * The interface => class pairs of one binding map class.
	 *
	 * @param string $class The binding map's class name.
	 *
	 * @return array<class-string, class-string>
	 */
	public static function of(string $class): array {
		if (method_exists($class, 'bindings') === true) {
			return $class::bindings();
		}

		return \OCA\OpenRegister\Tests\Unit\BindingMapOf::of($class);
	}//end of()
}//end class
