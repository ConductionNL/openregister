<?php

/**
 * PlatformIntegrationProviders: the literal class names equal the Integrations classes.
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
use OCA\OpenRegister\Kernel\Contracts\Integrations\PlatformIntegrationProviders;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Kernel\Contracts\Integrations\PlatformIntegrationProviders
 * @uses   \OCA\OpenRegister\Capabilities\PlatformIntegrations
 */
final class PlatformIntegrationProvidersTest extends TestCase {

	/**
	 * The CalDAV literal is the register calendar provider's class name.
	 *
	 * @return void
	 */
	public function testCaldavBackendIsTheRegisterCalendarProviderClass(): void {
		self::assertSame(RegisterCalendarProvider::class, PlatformIntegrationProviders::CALDAV_BACKEND);
	}//end testCaldavBackendIsTheRegisterCalendarProviderClass()

	/**
	 * The federation literal is the cloud federation provider's class name.
	 *
	 * @return void
	 */
	public function testCloudFederationProviderIsTheFederationProviderClass(): void {
		self::assertSame(OpenRegisterCloudFederationProvider::class, PlatformIntegrationProviders::CLOUD_FEDERATION_PROVIDER);
	}//end testCloudFederationProviderIsTheFederationProviderClass()

	/**
	 * The platform integration catalogue names the same two classes as before, through the contract.
	 *
	 * @return void
	 */
	public function testTheCatalogueNamesTheSameClasses(): void {
		self::assertSame(RegisterCalendarProvider::class, PlatformIntegrations::IMPLEMENTATIONS['caldav-backend']);
		self::assertSame(OpenRegisterCloudFederationProvider::class, PlatformIntegrations::IMPLEMENTATIONS['cloud-federation-provider']);
		self::assertTrue(PlatformIntegrations::switches()['caldav-backend']);
		self::assertTrue(PlatformIntegrations::switches()['cloud-federation-provider']);
	}//end testTheCatalogueNamesTheSameClasses()
}//end class
