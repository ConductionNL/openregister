<?php

/**
 * Unit tests for CredentialVault and its pair bundles.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\CredentialVault;
use OCA\OpenRegister\Controller\Support\CredentialVaultCatalogue;
use OCA\OpenRegister\Controller\Support\CredentialVaultProviders;
use OCA\OpenRegister\Controller\Support\CredentialVaultStore;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\DeclaredProviderResolver;
use OCA\OpenRegister\Service\Credential\ProviderCatalogueInterface;
use PHPUnit\Framework\TestCase;

/**
 * Every service is reachable on the bundle under its own name through the pair bundles.
 *
 * @covers \OCA\OpenRegister\Controller\Support\CredentialVault
 * @covers \OCA\OpenRegister\Controller\Support\CredentialVaultCatalogue
 * @covers \OCA\OpenRegister\Controller\Support\CredentialVaultProviders
 * @covers \OCA\OpenRegister\Controller\Support\CredentialVaultStore
 */
class CredentialVaultTest extends TestCase {

	/**
	 * Each service given to a pair is reachable on the bundle under its own name.
	 *
	 * @return void
	 */
	public function testEveryServiceIsReachableUnderItsName(): void {
		$objectService = $this->double(ObjectOperationsInterface::class);
		$credentialStore = $this->double(CredentialStore::class);
		$catalogue = $this->double(ProviderCatalogueInterface::class);
		$broker = $this->double(CredentialBrokerService::class);
		$declared = $this->double(DeclaredProviderResolver::class);

		$services = new CredentialVault(
			store: new CredentialVaultStore(
				objectService: $objectService,
				credentialStore: $credentialStore
			),
			providers: new CredentialVaultProviders(
				catalogue: new CredentialVaultCatalogue(
					catalogue: $catalogue,
					broker: $broker
				),
				declared: $declared
			)
		);

		$this->assertSame($objectService, $services->objectService);
		$this->assertSame($credentialStore, $services->credentialStore);
		$this->assertSame($catalogue, $services->catalogue);
		$this->assertSame($broker, $services->broker);
		$this->assertSame($declared, $services->declared);
	}//end testEveryServiceIsReachableUnderItsName()

	/**
	 * The optional services default to null when their pairs leave them out.
	 *
	 * @return void
	 */
	public function testTheOptionalServicesDefaultToNull(): void {
		$objectService = $this->double(ObjectOperationsInterface::class);
		$credentialStore = $this->double(CredentialStore::class);
		$catalogue = $this->double(ProviderCatalogueInterface::class);
		$broker = $this->double(CredentialBrokerService::class);

		$services = new CredentialVault(
			store: new CredentialVaultStore(
				objectService: $objectService,
				credentialStore: $credentialStore
			),
			providers: new CredentialVaultProviders(
				catalogue: new CredentialVaultCatalogue(
					catalogue: $catalogue,
					broker: $broker
				)
			)
		);

		$this->assertNull($services->declared);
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
