<?php

/**
 * The object sharing services hand on the lookup, writes and ceiling groups they are given.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ObjectGrantCeilingServices;
use OCA\OpenRegister\Controller\Support\ObjectSharingControllerServices;
use OCA\OpenRegister\Controller\Support\ObjectSharingLookup;
use OCA\OpenRegister\Controller\Support\ObjectSharingWrites;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Rbac\ObjectSharingServiceInterface;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for {@see ObjectSharingControllerServices} and its three groups.
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
 */
class ObjectSharingControllerServicesTest extends TestCase {

	public function testEachServiceGivenToAGroupIsTheOneTheBundleHandsOn(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$catalog = $this->createMock(SchemaCatalogInterface::class);
		$sharing = $this->createMock(ObjectSharingServiceInterface::class);
		$session = $this->createMock(IUserSession::class);

		$services = new ObjectSharingControllerServices(
			lookup: new ObjectSharingLookup(objectService: $objects, catalog: $catalog),
			writes: new ObjectSharingWrites(sharing: $sharing),
			logger: $this->createMock(LoggerInterface::class),
			ceilings: new ObjectGrantCeilingServices(userSession: $session),
		);

		$this->assertSame($objects, $services->lookup->objectService);
		$this->assertSame($catalog, $services->lookup->catalog);
		$this->assertSame($sharing, $services->writes->sharing);
		$this->assertNull($services->writes->denies);
		$this->assertSame($session, $services->ceilings->userSession);
		$this->assertNull($services->ceilings->ceiling);
	}

	public function testWithoutCeilingServicesTheGrantCeilingIsNotWired(): void {
		$services = new ObjectSharingControllerServices(
			lookup: new ObjectSharingLookup(objectService: $this->createMock(ObjectOperationsInterface::class), catalog: $this->createMock(SchemaCatalogInterface::class)),
			writes: new ObjectSharingWrites(sharing: $this->createMock(ObjectSharingServiceInterface::class)),
			logger: $this->createMock(LoggerInterface::class),
		);

		$this->assertNull($services->ceilings->ceiling);
		$this->assertNull($services->ceilings->userSession);
	}
}//end class
