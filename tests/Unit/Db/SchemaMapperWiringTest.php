<?php

/**
 * SchemaMapperWiring builds the SchemaMapper and the tenancy collaborators the mappers share.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\SchemaMapperWiring;
use OCP\AppFramework\IAppContainer;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

class SchemaMapperWiringTest extends TestCase {

	/**
	 * A container that hands out one test double per id and records the order it was asked in.
	 *
	 * @param array<int,string> $asked  The ids asked, in order.
	 * @param array<string,object> $doubles The double handed out per id.
	 *
	 * @return IAppContainer The container.
	 */
	private function container(array &$asked, array &$doubles): IAppContainer {
		$container = $this->createMock(IAppContainer::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use (&$asked, &$doubles) {
				$asked[]        = $id;
				$doubles[$id] ??= $this->createMock($id);
				return $doubles[$id];
			}
		);

		return $container;
	}//end container()

	public function testTenancyCarriesTheContainersOrganisationMapperSessionAndGroupManager(): void {
		$asked   = [];
		$doubles = [];

		$tenancy = (new SchemaMapperWiring())->tenancy(container: $this->container($asked, $doubles));

		$this->assertSame($doubles[OrganisationMapperInterface::class], $tenancy->organisationMapper);
		$this->assertSame($doubles['OCP\IUserSession'], $tenancy->userSession);
		$this->assertSame($doubles['OCP\IGroupManager'], $tenancy->groupManager);
		$this->assertSame([OrganisationMapperInterface::class, 'OCP\IUserSession', 'OCP\IGroupManager'], $asked);
		$this->assertInstanceOf(IUserSession::class, $tenancy->userSession);
		$this->assertInstanceOf(IGroupManager::class, $tenancy->groupManager);
	}//end testTenancyCarriesTheContainersOrganisationMapperSessionAndGroupManager()

	public function testBuildResolvesTheDatabaseFirstAndReturnsASchemaMapper(): void {
		$asked   = [];
		$doubles = [];

		$mapper = (new SchemaMapperWiring())->build(container: $this->container($asked, $doubles));

		$this->assertInstanceOf(SchemaMapper::class, $mapper);
		$this->assertSame('OCP\IDBConnection', $asked[0]);
		$this->assertSame(['OCP\EventDispatcher\IEventDispatcher'], array_slice($asked, 1, 1));
		$this->assertContains(OrganisationMapperInterface::class, $asked);
		$this->assertContains('OCP\ICacheFactory', $asked);
	}//end testBuildResolvesTheDatabaseFirstAndReturnsASchemaMapper()
}//end class
