<?php

/**
 * Unit tests for OcmTransport.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Federation;

use OCA\OpenRegister\Service\Federation\OcmTransport;
use OCP\Federation\ICloudFederationFactory;
use OCP\Federation\ICloudFederationProviderManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The pair holds the provider manager and the factory it was given.
 */
#[CoversClass(\OCA\OpenRegister\Service\Federation\OcmTransport::class)]
class OcmTransportTest extends TestCase {

	/**
	 * Each service is reachable on the pair under its own name.
	 *
	 * @return void
	 */
	public function testBothServicesAreReachableUnderTheirNames(): void {
		$providerManager = $this->createMock(originalClassName: ICloudFederationProviderManager::class);
		$factory         = $this->createMock(originalClassName: ICloudFederationFactory::class);

		$transport = new OcmTransport(providerManager: $providerManager, factory: $factory);

		$this->assertSame(expected: $providerManager, actual: $transport->providerManager);
		$this->assertSame(expected: $factory, actual: $transport->factory);
	}//end testBothServicesAreReachableUnderTheirNames()
}//end class
