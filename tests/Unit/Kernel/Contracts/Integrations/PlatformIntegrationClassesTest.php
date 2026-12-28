<?php

/**
 * PlatformIntegrationClasses: the provider class names equal the Integrations classes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Integrations
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Integrations;

use OCA\OpenRegister\Calendar\RegisterCalendarProvider;
use OCA\OpenRegister\Capabilities\PlatformIntegrations;
use OCA\OpenRegister\Federation\OpenRegisterCloudFederationProvider;
use OCA\OpenRegister\Kernel\Contracts\Integrations\PlatformIntegrationClasses;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Kernel\Contracts\Integrations\PlatformIntegrationClasses
 * @uses   \OCA\OpenRegister\Capabilities\PlatformIntegrations
 */
final class PlatformIntegrationClassesTest extends TestCase {

	/**
	 * Each constant is the implementing class's name, so the catalogue names the same classes as before.
	 *
	 * @return void
	 */
	public function testTheConstantsAreTheProviderClasses(): void {
		self::assertSame(expected: RegisterCalendarProvider::class, actual: PlatformIntegrationClasses::CALDAV_BACKEND);
		self::assertSame(expected: OpenRegisterCloudFederationProvider::class, actual: PlatformIntegrationClasses::CLOUD_FEDERATION_PROVIDER);
	}//end testTheConstantsAreTheProviderClasses()

	/**
	 * The platform integration catalogue names both providers through the Integrations contract, and reports them on.
	 *
	 * @return void
	 */
	public function testTheCatalogueNamesBothProviders(): void {
		self::assertSame(expected: RegisterCalendarProvider::class, actual: PlatformIntegrations::IMPLEMENTATIONS['caldav-backend']);
		self::assertSame(expected: OpenRegisterCloudFederationProvider::class, actual: PlatformIntegrations::IMPLEMENTATIONS['cloud-federation-provider']);
		self::assertTrue(condition: PlatformIntegrations::switches()['caldav-backend']);
		self::assertContains(needle: 'cloud-federation-provider', haystack: PlatformIntegrations::enabled());
	}//end testTheCatalogueNamesBothProviders()
}//end class
