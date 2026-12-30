<?php

/**
 * Unit tests for GrantRightsServices.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\DefinitionWriteRightsInterface;
use OCA\OpenRegister\Service\Rbac\GrantRightsServices;
use OCA\OpenRegister\Service\Rbac\GrantServices;
use OCA\OpenRegister\Service\Rbac\ObjectGrantResolverInterface;
use OCA\OpenRegister\Service\Rbac\ObjectOwnershipServiceInterface;
use OCA\OpenRegister\Service\Rbac\ObjectSharingServiceInterface;
use OCA\OpenRegister\Service\Rbac\PermissionCatalogueInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * GrantServices hands ObjectGrants the definition rights and the permission catalogue through one bundle.
 *
 */
#[CoversClass(\OCA\OpenRegister\Service\Rbac\GrantRightsServices::class)]
#[CoversClass(\OCA\OpenRegister\Service\Rbac\GrantServices::class)]
class GrantRightsServicesTest extends TestCase {

	/**
	 * Each service is reachable under its own name, the rights through the bundle.
	 *
	 * @return void
	 */
	public function testEveryServiceIsReachableUnderItsName(): void {
		$ownership = $this->createMock(ObjectOwnershipServiceInterface::class);
		$sharing   = $this->createMock(ObjectSharingServiceInterface::class);
		$grants    = $this->createMock(ObjectGrantResolverInterface::class);
		$rights    = $this->createMock(DefinitionWriteRightsInterface::class);
		$catalogue = $this->createMock(PermissionCatalogueInterface::class);

		$services = new GrantServices($ownership, $sharing, $grants, new GrantRightsServices($rights, $catalogue));

		$this->assertSame($ownership, $services->ownership);
		$this->assertSame($sharing, $services->sharing);
		$this->assertSame($grants, $services->grants);
		$this->assertSame($rights, $services->rights->definitionRights);
		$this->assertSame($catalogue, $services->rights->catalogue);
	}//end testEveryServiceIsReachableUnderItsName()
}//end class
