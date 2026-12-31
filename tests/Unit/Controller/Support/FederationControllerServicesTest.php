<?php

/**
 * Unit tests for FederationControllerServices and its pair bundles.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\FederationControllerServices;
use OCA\OpenRegister\Controller\Support\FederationShareLimits;
use OCA\OpenRegister\Controller\Support\FederationSharePrincipals;
use OCA\OpenRegister\Controller\Support\FederationShareStore;
use OCA\OpenRegister\Controller\Support\FederationShares;
use OCA\OpenRegister\Db\FederatedShareMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SharedObjectPropertiesInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\FederationShareServiceInterface;
use OCA\OpenRegister\Service\Federation\RemoteRecipientGate;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Every service is reachable on the bundle under its own name through the pair bundles.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\FederationControllerServices::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\FederationShareLimits::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\FederationSharePrincipals::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\FederationShareStore::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\FederationShares::class)]
class FederationControllerServicesTest extends TestCase {

	/**
	 * Each service given to a pair is reachable on the bundle under its own name.
	 *
	 * @return void
	 */
	public function testEveryServiceIsReachableUnderItsName(): void {
		$shareMapper = $this->double(FederatedShareMapperInterface::class);
		$shareService = $this->double(FederationShareServiceInterface::class);
		$objectService = $this->double(ObjectOperationsInterface::class);
		$throttler = $this->double(IThrottler::class);
		$creatorProperties = $this->double(SharedObjectPropertiesInterface::class);
		$remoteRecipients = $this->double(RemoteRecipientGate::class);

		$services = new FederationControllerServices(
			shares: new FederationShares(
				store: new FederationShareStore(
					shareMapper: $shareMapper,
					shareService: $shareService
				),
				objectService: $objectService
			),
			limits: new FederationShareLimits(
				throttler: $throttler,
				principals: new FederationSharePrincipals(
					creatorProperties: $creatorProperties,
					remoteRecipients: $remoteRecipients
				)
			)
		);

		$this->assertSame($shareMapper, $services->shareMapper);
		$this->assertSame($shareService, $services->shareService);
		$this->assertSame($objectService, $services->objectService);
		$this->assertSame($throttler, $services->throttler);
		$this->assertSame($creatorProperties, $services->creatorProperties);
		$this->assertSame($remoteRecipients, $services->remoteRecipients);
	}//end testEveryServiceIsReachableUnderItsName()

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
