<?php

/**
 * Unit tests for PlatformProviders.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Integrations
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Integrations;

use OCA\OpenRegister\Calendar\RegisterCalendarProvider;
use OCA\OpenRegister\Capabilities\PlatformIntegrations;
use OCA\OpenRegister\Federation\OpenRegisterCloudFederationProvider;
use OCA\OpenRegister\Kernel\Contracts\Integrations\PlatformProviders;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Kernel\Contracts\Integrations\PlatformProviders
 * @uses   \OCA\OpenRegister\Capabilities\PlatformIntegrations
 */
final class PlatformProvidersTest extends TestCase {

	/**
	 * Each constant is its provider's class name, so the catalogue names the same classes as before.
	 *
	 * @return void
	 */
	public function testEachConstantIsItsProviderClass(): void {
		self::assertSame(expected: RegisterCalendarProvider::class, actual: PlatformProviders::CALDAV_BACKEND);
		self::assertSame(expected: OpenRegisterCloudFederationProvider::class, actual: PlatformProviders::CLOUD_FEDERATION);
	}//end testEachConstantIsItsProviderClass()

	/**
	 * The platform integration catalogue names those classes through the Integrations contract.
	 *
	 * @return void
	 */
	public function testTheCatalogueNamesTheProviders(): void {
		self::assertSame(expected: RegisterCalendarProvider::class, actual: PlatformIntegrations::IMPLEMENTATIONS['caldav-backend']);
		self::assertSame(
			expected: OpenRegisterCloudFederationProvider::class,
			actual: PlatformIntegrations::IMPLEMENTATIONS['cloud-federation-provider']
		);
	}//end testTheCatalogueNamesTheProviders()
}//end class
