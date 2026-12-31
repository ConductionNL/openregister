<?php

/**
 * A mapping function as an app registered it before owners existed: a callable in the app's own namespace.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Integriq\Twig;

/**
 * Stands in for an Integriq mapping function in MappingServiceExistingRegistrationTest.
 */
final class IntegriqLegacyMappingFunction {

	/**
	 * Upper-case the value, so a test can see the app's own code ran.
	 *
	 * @param string $value The value.
	 *
	 * @return string The value in capitals.
	 */
	public static function shout(string $value): string {
		return strtoupper($value);
	}//end shout()
}//end class
