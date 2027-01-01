<?php

/**
 * How a requested package format is named in its error.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers and mock builders use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Settings;

use OCA\OpenRegister\Controller\Settings\EdepotSettingsController;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Drives the private static helper; EdepotSettingsPackageFormatTest covers the route.
 */
class EdepotSettingsRequestedFormatTest extends TestCase {

	/**
	 * A scalar is named by its value, anything else by its type.
	 *
	 * @return void
	 */
	public function testAScalarIsNamedByItsValueAnythingElseByItsType(): void {
		$requestedFormat = new ReflectionMethod(EdepotSettingsController::class, 'requestedFormat');

		$this->assertSame('tar', $requestedFormat->invoke(null, 'tar'));
		$this->assertSame('7', $requestedFormat->invoke(null, 7));
		$this->assertSame('array', $requestedFormat->invoke(null, ['zip']));
		$this->assertSame('NULL', $requestedFormat->invoke(null, null));
	}//end testAScalarIsNamedByItsValueAnythingElseByItsType()
}//end class
