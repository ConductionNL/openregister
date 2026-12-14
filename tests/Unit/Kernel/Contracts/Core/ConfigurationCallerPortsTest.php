<?php

/**
 * What the Configuration callers of Core read through the Core ports, beyond what the ports first carried.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicTableMaintenanceInterface;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectTablesInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaLookupInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface;
use OCA\OpenRegister\Service\Organisation\OrganisationPlatformServices;
use OCA\OpenRegister\Service\Organisation\OrganisationUserServices;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\RegisterScopedSchemaResolver;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\ISession;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * The tenancy port lists the organisation names, the lookup port resolves a schema on the whole
 * instance, and the tables port builds a schema's columns: each delegates to what the caller asked before.
 */
final class ConfigurationCallerPortsTest extends TestCase {

	public function testTheOrganisationNamesAreTheMappersOrganisationsByUuidInItsOrder(): void {
		$mapper = $this->createMock(OrganisationMapperInterface::class);
		$mapper->expects($this->once())->method('findAllWithUserCount')->willReturn(
			[$this->organisation(uuid: 'u-b', name: 'Alpha'), $this->organisation(uuid: 'u-a', name: 'Beta')]
		);

		$names = $this->tenancy(mapper: $mapper)->organisationNames();

		$this->assertSame(['u-b' => 'Alpha', 'u-a' => 'Beta'], $names);
	}

	public function testAFailingMapperFailsTheOrganisationNames(): void {
		$mapper = $this->createMock(OrganisationMapperInterface::class);
		$mapper->method('findAllWithUserCount')->willThrowException(new \RuntimeException('db'));

		$this->expectException(\RuntimeException::class);
		$this->tenancy(mapper: $mapper)->organisationNames();
	}

	public function testASchemaResolvesOnTheWholeInstanceWithoutAccessOrTenantFilter(): void {
		$schema  = new Schema();
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->once())->method('find')
			->with('12', [], false, false)
			->willReturn($schema);

		$lookup = new RegisterScopedSchemaResolver($this->createMock(RegisterMapperInterface::class), $schemas);

		$this->assertInstanceOf(SchemaLookupInterface::class, $lookup);
		$this->assertSame($schema, $lookup->resolveSchema(schemaRef: '12'));
	}

	public function testAnAbsentSchemaIsNotWrapped(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willThrowException(new DoesNotExistException('none'));

		$lookup = new RegisterScopedSchemaResolver($this->createMock(RegisterMapperInterface::class), $schemas);

		$this->expectException(DoesNotExistException::class);
		$lookup->resolveSchema(schemaRef: 'gone');
	}

	public function testTheTablesPortBuildsASchemasColumnsAsTheMagicMapperDoes(): void {
		$onPort = new ReflectionMethod(ObjectTablesInterface::class, 'buildTableColumnsFromSchema');
		$onRole = new ReflectionMethod(MagicTableMaintenanceInterface::class, 'buildTableColumnsFromSchema');

		$this->assertSame((string)$onRole->getReturnType(), (string)$onPort->getReturnType());
		$this->assertSame(Schema::class, (string)$onPort->getParameters()[0]->getType());
		$this->assertContains(ObjectTablesInterface::class, class_implements(MagicMapper::class));
	}

	private function organisation(string $uuid, string $name): Organisation {
		$organisation = new Organisation();
		$organisation->setUuid($uuid);
		$organisation->setName($name);

		return $organisation;
	}

	private function tenancy(OrganisationMapperInterface $mapper): TenancyInterface {
		return new OrganisationService(
			organisationMapper: $mapper,
			users: new OrganisationUserServices(
				userSession: $this->createMock(IUserSession::class),
				session: $this->createMock(ISession::class),
				groupManager: $this->createMock(IGroupManager::class),
				userManager: $this->createMock(IUserManager::class)
			),
			platform: new OrganisationPlatformServices(
				config: $this->createMock(IConfig::class),
				appConfig: $this->createMock(IAppConfig::class),
				logger: $this->createMock(LoggerInterface::class)
			)
		);
	}
}
