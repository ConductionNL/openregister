<?php

/**
 * Unit tests for ObjectSharingControllerServices and its pair bundles.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ObjectSharingControllerServices;
use OCA\OpenRegister\Controller\Support\ObjectSharingGranter;
use OCA\OpenRegister\Controller\Support\ObjectSharingReads;
use OCA\OpenRegister\Controller\Support\ObjectSharingStores;
use OCA\OpenRegister\Controller\Support\ObjectSharingTargets;
use OCA\OpenRegister\Controller\Support\ObjectSharingWrites;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Authorization\GrantCeiling;
use OCA\OpenRegister\Service\Rbac\ObjectDenyWriter;
use OCA\OpenRegister\Service\Rbac\ObjectSharingServiceInterface;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The object sharing controller reaches every service under its own name through the pair bundles.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\ObjectSharingControllerServices::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ObjectSharingGranter::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ObjectSharingReads::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ObjectSharingStores::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ObjectSharingTargets::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ObjectSharingWrites::class)]
class ObjectSharingControllerServicesTest extends TestCase {

	/**
	 * Each service given to a pair is reachable on the bundle under its own name.
	 *
	 * @return void
	 */
	public function testEveryServiceIsReachableUnderItsName(): void {
		$objects  = $this->createMock(ObjectOperationsInterface::class);
		$catalog  = $this->createMock(SchemaCatalogInterface::class);
		$logger   = $this->createMock(LoggerInterface::class);
		$sharing  = $this->createMock(ObjectSharingServiceInterface::class);
		$denies   = (new \ReflectionClass(ObjectDenyWriter::class))->newInstanceWithoutConstructor();
		$ceiling  = $this->createMock(GrantCeiling::class);
		$session  = $this->createMock(IUserSession::class);

		$services = new ObjectSharingControllerServices(
			reads: new ObjectSharingReads(targets: new ObjectSharingTargets(objectService: $objects, catalog: $catalog), logger: $logger),
			writes: new ObjectSharingWrites(
				stores: new ObjectSharingStores(sharing: $sharing, denies: $denies),
				granter: new ObjectSharingGranter(ceiling: $ceiling, userSession: $session)
			)
		);

		$this->assertSame($objects, $services->objectService);
		$this->assertSame($catalog, $services->catalog);
		$this->assertSame($logger, $services->logger);
		$this->assertSame($sharing, $services->sharing);
		$this->assertSame($denies, $services->denies);
		$this->assertSame($ceiling, $services->ceiling);
		$this->assertSame($session, $services->userSession);
	}//end testEveryServiceIsReachableUnderItsName()

	/**
	 * The optional services default to null when their pairs are built empty.
	 *
	 * @return void
	 */
	public function testTheOptionalServicesDefaultToNull(): void {
		$services = new ObjectSharingControllerServices(
			reads: new ObjectSharingReads(
				targets: new ObjectSharingTargets(
					objectService: $this->createMock(ObjectOperationsInterface::class),
					catalog: $this->createMock(SchemaCatalogInterface::class)
				),
				logger: $this->createMock(LoggerInterface::class)
			),
			writes: new ObjectSharingWrites(
				stores: new ObjectSharingStores(sharing: $this->createMock(ObjectSharingServiceInterface::class)),
				granter: new ObjectSharingGranter()
			)
		);

		$this->assertNull($services->denies);
		$this->assertNull($services->ceiling);
		$this->assertNull($services->userSession);
	}//end testTheOptionalServicesDefaultToNull()
}//end class
