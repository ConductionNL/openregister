<?php

/**
 * The Core tenancy, schema lookup and schema evolution ports.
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

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaApplicationMoveInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaChangeClassifierInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaChangelogInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaMigrationRunsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaVersioningInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaLookupInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Organisation\OrganisationPlatformServices;
use OCA\OpenRegister\Service\Organisation\OrganisationUserServices;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use OCA\OpenRegister\Service\RegisterScopedSchemaResolver;
use OCA\OpenRegister\Service\RegisterScopedSchemaResolverInterface;
use OCA\OpenRegister\Service\Schema\SchemaApplicationMove;
use OCA\OpenRegister\Service\Schema\SchemaMigrationService;
use OCA\OpenRegister\Service\Schema\SchemaMigrationServiceInterface;
use OCA\OpenRegister\Service\Schema\SchemaVersioningService;
use OCA\OpenRegister\Service\TenantLifecycleServiceInterface;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\ISession;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Each port is implemented by one Core class and resolves to the same shared
 * instance as that class's existing interface; the constants are today's literals.
 */
final class TenancyAndSchemaPortsBindingTest extends TestCase {

	/**
	 * Port => the class that implements it, and an existing alias of that class (or null).
	 *
	 * @return array<string, array{0: class-string, 1: class-string, 2: class-string|null}>
	 */
	public static function ports(): array {
		return [
			'tenancy'          => [TenancyInterface::class, OrganisationService::class, OrganisationServiceInterface::class],
			'schema lookup'    => [SchemaLookupInterface::class, RegisterScopedSchemaResolver::class, RegisterScopedSchemaResolverInterface::class],
			'schema classifier'       => [SchemaChangeClassifierInterface::class, SchemaVersioningService::class, null],
			'schema changelog'        => [SchemaChangelogInterface::class, SchemaVersioningService::class, null],
			'schema versioning'       => [SchemaVersioningInterface::class, SchemaVersioningService::class, null],
			'schema migration runs'   => [SchemaMigrationRunsInterface::class, SchemaMigrationService::class, SchemaMigrationServiceInterface::class],
			'schema application move' => [SchemaApplicationMoveInterface::class, SchemaApplicationMove::class, null],
		];
	}

	#[DataProvider('ports')]
	public function testThePortIsImplementedAndBoundToItsCoreClass(string $port, string $class, ?string $existing): void {
		$this->assertTrue(is_subclass_of($class, $port), $class . ' implements ' . $port);
		$this->assertSame($class, CoreServiceBindings::BINDINGS[$port] ?? null);
		if ($existing !== null) {
			$this->assertSame(CoreServiceBindings::BINDINGS[$existing], CoreServiceBindings::BINDINGS[$port]);
		}
	}

	public function testTheOldResolverInterfaceIsTheLookupPort(): void {
		$this->assertTrue(is_subclass_of(RegisterScopedSchemaResolverInterface::class, SchemaLookupInterface::class));
	}

	public function testTheTenantStatusesAreTodaysLiterals(): void {
		$this->assertSame(TenantLifecycleServiceInterface::STATUS_PROVISIONING, TenancyInterface::STATUS_PROVISIONING);
		$this->assertSame(TenantLifecycleServiceInterface::STATUS_ACTIVE, TenancyInterface::STATUS_ACTIVE);
		$this->assertSame(TenantLifecycleServiceInterface::STATUS_SUSPENDED, TenancyInterface::STATUS_SUSPENDED);
		$this->assertSame(TenantLifecycleServiceInterface::STATUS_DEPROVISIONING, TenancyInterface::STATUS_DEPROVISIONING);
		$this->assertSame(TenantLifecycleServiceInterface::STATUS_ARCHIVED, TenancyInterface::STATUS_ARCHIVED);
		$this->assertSame(TenantLifecycleServiceInterface::STATUS_RETAINED, TenancyInterface::STATUS_RETAINED);
	}

	public function testTheOtapEnvironmentsAreTodaysLiterals(): void {
		$this->assertSame(TenantLifecycleServiceInterface::ENV_DEVELOPMENT, TenancyInterface::ENV_DEVELOPMENT);
		$this->assertSame(TenantLifecycleServiceInterface::ENV_TEST, TenancyInterface::ENV_TEST);
		$this->assertSame(TenantLifecycleServiceInterface::ENV_ACCEPTANCE, TenancyInterface::ENV_ACCEPTANCE);
		$this->assertSame(TenantLifecycleServiceInterface::ENV_PRODUCTION, TenancyInterface::ENV_PRODUCTION);
	}

	public function testTheOrganisationLookupsAskTheMapper(): void {
		$byUuid = new Organisation();
		$bySlug = new Organisation();
		$mapper = $this->createMock(OrganisationMapperInterface::class);
		$mapper->expects($this->once())->method('findByUuid')->with('u-1')->willReturn($byUuid);
		$mapper->expects($this->once())->method('findBySlug')->with('acme')->willReturn($bySlug);
		$mapper->expects($this->once())->method('findParentChain')->with('u-1')->willReturn(['p-1', 'p-0']);

		$tenancy = $this->tenancy(mapper: $mapper);

		$this->assertSame($byUuid, $tenancy->organisation(uuid: 'u-1'));
		$this->assertSame($bySlug, $tenancy->organisationBySlug(slug: 'acme'));
		$this->assertSame(['p-1', 'p-0'], $tenancy->parentChain(organisationUuid: 'u-1'));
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
