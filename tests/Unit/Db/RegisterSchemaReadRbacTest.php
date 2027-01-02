<?php

/**
 * Reading a register or a schema checks the reader's read role.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterMapperServices;
use OCA\OpenRegister\Db\RequestIdentityMap;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\SchemaMapper\SchemaMapperServices;
use OCA\OpenRegister\Db\Tenancy\TenancyServices;
use OCA\OpenRegister\Service\Schemas\PropertyValidatorHandler;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionProperty;

/**
 * The two scenarios of "No dormant Solr-era RBAC bypass on the read path".
 *
 * Each mapper is served from its request cache, so a refusal proves the check
 * runs before the cache and a served read proves `_rbac: false` skips it. No
 * query runs: the database connection is a bare mock.
 *
 * @e2e exclude The read check lives in the mappers and has no route of its own; these unit tests drive it directly.
 *
 * @spec openspec/specs/authorization-rbac/spec.md#requirement-no-dormant-solr-era-rbac-bypass-on-the-read-path
 */
class RegisterSchemaReadRbacTest extends TestCase {

	/**
	 * The tenancy services for a signed-in member of the given groups.
	 *
	 * The organisation grants read on registers and schemas to `readers` only.
	 *
	 * @param string[] $groups The member's groups.
	 *
	 * @return TenancyServices
	 */
	private function memberIn(array $groups): TenancyServices {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('isAdmin')->willReturn(false);
		$groupManager->method('getUserGroupIds')->willReturn($groups);

		$organisation = new Organisation();
		$organisation->setUuid('org-uuid-1');
		$organisation->setUsers(['alice']);
		$organisation->setAuthorization(
			[
				'register' => ['read' => ['readers']],
				'schema'   => ['read' => ['readers']],
			]
		);
		$organisations = $this->createMock(OrganisationMapper::class);
		$organisations->method('isEntityRbacEnforcementEnabled')->willReturn(true);
		$organisations->method('getActiveOrganisationWithFallback')->willReturn('org-uuid-1');
		$organisations->method('findByUuid')->willReturn($organisation);

		return new TenancyServices($organisations, $session, $groupManager);
	}//end memberIn()

	/**
	 * A register mapper whose request cache already holds register 7.
	 *
	 * @param string[] $groups The reader's groups.
	 *
	 * @return RegisterMapper
	 */
	private function registerMapper(array $groups): RegisterMapper {
		$mapper = new RegisterMapper(
			$this->createMock(IDBConnection::class),
			$this->memberIn($groups),
			$this->createMock(IAppConfig::class),
			new RegisterMapperServices(
				$this->createMock(SchemaMapper::class),
				$this->createMock(ContainerInterface::class),
				$this->createMock(IEventDispatcher::class),
				$this->createMock(LoggerInterface::class)
			)
		);
		$register = new Register();
		$register->setId(7);
		$this->cacheOf($mapper, RegisterMapper::class)->remember(entity: $register, multitenancy: true, identifiers: [7]);

		return $mapper;
	}//end registerMapper()

	/**
	 * A schema mapper whose request cache already holds schema 7.
	 *
	 * @param string[] $groups The reader's groups.
	 *
	 * @return SchemaMapper
	 */
	private function schemaMapper(array $groups): SchemaMapper {
		$mapper = new SchemaMapper(
			$this->createMock(IDBConnection::class),
			$this->memberIn($groups),
			$this->createMock(IAppConfig::class),
			new SchemaMapperServices(
				$this->createMock(IEventDispatcher::class),
				$this->createMock(PropertyValidatorHandler::class),
				$this->createMock(LoggerInterface::class)
			)
		);
		$schema = new Schema();
		$schema->setId(7);
		$this->cacheOf($mapper, SchemaMapper::class)->remember(entity: $schema, multitenancy: true, identifiers: [7]);

		return $mapper;
	}//end schemaMapper()

	/**
	 * The mapper's request-scoped find() cache.
	 *
	 * @param object $mapper The mapper.
	 * @param string $class  The class that declares the cache.
	 *
	 * @return RequestIdentityMap
	 */
	private function cacheOf(object $mapper, string $class): RequestIdentityMap {
		$property = new ReflectionProperty($class, 'findCache');
		$cache    = $property->getValue($mapper);
		$this->assertInstanceOf(RequestIdentityMap::class, $cache);

		return $cache;
	}//end cacheOf()

	/**
	 * Scenario "Read RBAC is active", registers: a reader without the role is refused with 403.
	 *
	 * @return void
	 */
	public function testARegisterReadWithoutTheRoleIsRefusedEvenWhenCached(): void {
		$this->expectExceptionCode(403);
		$this->expectExceptionMessage('Access denied: You do not have permission to read register entities.');
		$this->registerMapper(['users'])->find(7);
	}//end testARegisterReadWithoutTheRoleIsRefusedEvenWhenCached()

	/**
	 * Scenario "Read RBAC is active", schemas: a reader without the role is refused with 403.
	 *
	 * @return void
	 */
	public function testASchemaReadWithoutTheRoleIsRefusedEvenWhenCached(): void {
		$this->expectExceptionCode(403);
		$this->expectExceptionMessage('Access denied: You do not have permission to read schema entities.');
		$this->schemaMapper(['users'])->find(7);
	}//end testASchemaReadWithoutTheRoleIsRefusedEvenWhenCached()

	/**
	 * A reader holding the role is served.
	 *
	 * @return void
	 */
	public function testAReaderWithTheRoleIsServed(): void {
		$this->assertSame(7, $this->registerMapper(['users', 'readers'])->find(7)->getId());
		$this->assertSame(7, $this->schemaMapper(['users', 'readers'])->find(7)->getId());
	}//end testAReaderWithTheRoleIsServed()

	/**
	 * Scenario "An explicit system read still works": `_rbac: false` is not refused.
	 *
	 * @return void
	 */
	public function testAnExplicitSystemReadIsNotRefused(): void {
		$this->assertSame(7, $this->registerMapper(['users'])->find(id: 7, _rbac: false)->getId());
		$this->assertSame(7, $this->schemaMapper(['users'])->find(id: 7, _rbac: false)->getId());
	}//end testAnExplicitSystemReadIsNotRefused()
}//end class
