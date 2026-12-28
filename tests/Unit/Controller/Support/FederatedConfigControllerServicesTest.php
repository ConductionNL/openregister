<?php

/**
 * Unit tests for FederatedConfigControllerServices and its pair bundles.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Controller\Support\FederatedConfigControllerServices;
use OCA\OpenRegister\Controller\Support\FederatedConfigPlatform;
use OCA\OpenRegister\Controller\Support\FederatedConfigSettings;
use OCA\OpenRegister\Controller\Support\FederatedConfigStores;
use OCA\OpenRegister\Service\Config\FederatedConfigAccessInterface;
use OCA\OpenRegister\Service\Config\FederatedConfigServiceInterface;
use OCA\OpenRegister\Service\Settings\SettingsAuditTrail;
use OCP\IConfig;
use PHPUnit\Framework\TestCase;

/**
 * Every service is reachable on the bundle under its own name through the pair bundles.
 *
 * @covers \OCA\OpenRegister\Controller\Support\FederatedConfigControllerServices
 * @covers \OCA\OpenRegister\Controller\Support\FederatedConfigPlatform
 * @covers \OCA\OpenRegister\Controller\Support\FederatedConfigSettings
 * @covers \OCA\OpenRegister\Controller\Support\FederatedConfigStores
 */
class FederatedConfigControllerServicesTest extends TestCase {

	/**
	 * Each service given to a pair is reachable on the bundle under its own name.
	 *
	 * @return void
	 */
	public function testEveryServiceIsReachableUnderItsName(): void {
		$service = $this->double(FederatedConfigServiceInterface::class);
		$access = $this->double(FederatedConfigAccessInterface::class);
		$session = $this->double(ControllerSession::class);
		$config = $this->double(IConfig::class);
		$auditTrail = $this->double(SettingsAuditTrail::class);

		$services = new FederatedConfigControllerServices(
			stores: new FederatedConfigStores(
				service: $service,
				access: $access
			),
			platform: new FederatedConfigPlatform(
				settings: new FederatedConfigSettings(
					session: $session,
					config: $config
				),
				auditTrail: $auditTrail
			)
		);

		$this->assertSame($service, $services->service);
		$this->assertSame($access, $services->access);
		$this->assertSame($session, $services->session);
		$this->assertSame($config, $services->config);
		$this->assertSame($auditTrail, $services->auditTrail);
	}//end testEveryServiceIsReachableUnderItsName()

	/**
	 * The optional services default to null when their pairs leave them out.
	 *
	 * @return void
	 */
	public function testTheOptionalServicesDefaultToNull(): void {
		$service = $this->double(FederatedConfigServiceInterface::class);
		$access = $this->double(FederatedConfigAccessInterface::class);
		$session = $this->double(ControllerSession::class);
		$config = $this->double(IConfig::class);

		$services = new FederatedConfigControllerServices(
			stores: new FederatedConfigStores(
				service: $service,
				access: $access
			),
			platform: new FederatedConfigPlatform(
				settings: new FederatedConfigSettings(
					session: $session,
					config: $config
				)
			)
		);

		$this->assertNull($services->auditTrail);
	}//end testTheOptionalServicesDefaultToNull()

	/**
	 * A test double of a class or interface; a final class is instantiated without its constructor.
	 *
	 * @param class-string $class The class or interface.
	 *
	 * @return object
	 */
	private function double(string $class): object {
		$reflection = new \ReflectionClass($class);
		if ($reflection->isFinal() === true && $reflection->isInterface() === false) {
			return $reflection->newInstanceWithoutConstructor();
		}

		return $this->createMock($class);
	}//end double()
}//end class
