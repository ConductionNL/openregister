<?php

/**
 * Unit tests for FederationProviders.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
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

use OCA\OpenRegister\Capabilities\PlatformIntegrations;
use OCA\OpenRegister\Federation\OpenRegisterCloudFederationProvider;
use OCA\OpenRegister\Kernel\Contracts\Integrations\FederationProviders;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 */
#[CoversClass(\OCA\OpenRegister\Kernel\Contracts\Integrations\FederationProviders::class)]
#[UsesClass(\OCA\OpenRegister\Capabilities\PlatformIntegrations::class)]
final class FederationProvidersTest extends TestCase {

	/**
	 * The constant is the cloud federation provider's class name.
	 *
	 * @return void
	 */
	public function testCloudIsTheCloudFederationProviderClass(): void {
		self::assertSame(expected: OpenRegisterCloudFederationProvider::class, actual: FederationProviders::CLOUD);
	}//end testCloudIsTheCloudFederationProviderClass()

	/**
	 * The platform integration catalogue names that provider, through the Integrations contract, and reports it on.
	 *
	 * @return void
	 */
	public function testTheCatalogueNamesTheCloudFederationProvider(): void {
		self::assertSame(expected: OpenRegisterCloudFederationProvider::class, actual: PlatformIntegrations::IMPLEMENTATIONS['cloud-federation-provider']);
		self::assertTrue(condition: PlatformIntegrations::switches()['cloud-federation-provider']);
	}//end testTheCatalogueNamesTheCloudFederationProvider()

	/**
	 * The holder cannot be instantiated.
	 *
	 * @return void
	 */
	public function testTheHolderIsNotInstantiable(): void {
		self::assertFalse(condition: (new ReflectionClass(FederationProviders::class))->isInstantiable());
	}//end testTheHolderIsNotInstantiable()
}//end class
