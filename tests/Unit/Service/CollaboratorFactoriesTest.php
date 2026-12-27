<?php

/**
 * The static collaborator factories the RBAC, audit-trail, tenancy and
 * property-access services are wired with: what each builds, what each reads
 * from the container, and the one that must not fail the audit row.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ElevationAttributionInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\TransitionInFlightInterface;
use OCA\OpenRegister\Service\Audit\AuditTrailCollaborators;
use OCA\OpenRegister\Service\Audit\AuditTrailSharedServices;
use OCA\OpenRegister\Service\Audit\OrganisationContextAttribution;
use OCA\OpenRegister\Service\Audit\PurposeAttribution;
use OCA\OpenRegister\Service\Audit\TokenAttribution;
use OCA\OpenRegister\Service\AuditRetentionResolver;
use OCA\OpenRegister\Service\FieldEncryptionHandler;
use OCA\OpenRegister\Service\PropertyAccessCollaborators;
use OCA\OpenRegister\Service\Rbac\DenyResolver;
use OCA\OpenRegister\Service\Rbac\McpScope;
use OCA\OpenRegister\Service\Rbac\ObjectGrantResolver;
use OCA\OpenRegister\Service\Rbac\RbacCollaborators;
use OCA\OpenRegister\Service\Rbac\SchemaManageGate;
use OCA\OpenRegister\Service\SharedMasterDataService;
use OCA\OpenRegister\Service\TenancyCollaborators;
use OCA\OpenRegister\Service\TenantLogRedactor;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;
use stdClass;

/**
 * RbacCollaborators, AuditTrailCollaborators, AuditTrailSharedServices, TenancyCollaborators and PropertyAccessCollaborators::fieldEncryptionFrom.
 *
 * @covers \OCA\OpenRegister\Service\Rbac\RbacCollaborators
 * @covers \OCA\OpenRegister\Service\Audit\AuditTrailCollaborators
 * @covers \OCA\OpenRegister\Service\Audit\AuditTrailSharedServices
 * @covers \OCA\OpenRegister\Service\TenancyCollaborators
 * @covers \OCA\OpenRegister\Service\PropertyAccessCollaborators
 * @uses   \OCA\OpenRegister\Service\Rbac\McpScope
 * @uses \OCA\OpenRegister\Service\Audit\PurposeAttribution
 * @uses \OCA\OpenRegister\Service\Audit\TokenAttribution
 * @uses \OCA\OpenRegister\Service\Rbac\DenyResolver
 * @uses \OCA\OpenRegister\Service\Rbac\SchemaManageGate
 * @uses \OCA\OpenRegister\Service\SharedMasterDataService
 * @uses \OCA\OpenRegister\Service\TenantLogRedactor
 * @uses \OCA\OpenRegister\Db\AuditTrail
 */
class CollaboratorFactoriesTest extends TestCase {

	/**
	 * A container that hands out one marker object per id and records what was asked.
	 *
	 * @param list<string> $asked The ids asked, in order.
	 *
	 * @return ContainerInterface
	 */
	private function container(array &$asked): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(static function (string $id) use (&$asked): stdClass {
			$asked[]      = $id;
			$marker       = new stdClass();
			$marker->for  = $id;
			return $marker;
		});

		return $container;
	}//end container()

	public function testTheContainerReadersAskForTheirOwnService(): void {
		$asked     = [];
		$container = $this->container($asked);

		$this->assertSame(ObjectGrantResolver::class, RbacCollaborators::objectGrantsFrom($container)->for);
		$this->assertSame(AuditRetentionResolver::class, AuditTrailSharedServices::retentionResolverFrom($container)->for);
		$this->assertSame(TransitionInFlightInterface::class, AuditTrailSharedServices::lifecycleActionContextFrom($container)->for);
		$this->assertSame(SharedMasterDataService::class, TenancyCollaborators::sharedMasterDataFrom($container)->for);
		$this->assertSame(FieldEncryptionHandler::class, PropertyAccessCollaborators::fieldEncryptionFrom($container)->for);
		$this->assertCount(5, $asked);
	}//end testTheContainerReadersAskForTheirOwnService()

	public function testTheBuildersReturnTheirConcreteService(): void {
		$container = $this->createMock(ContainerInterface::class);

		$this->assertInstanceOf(DenyResolver::class, RbacCollaborators::denyResolver());
		$this->assertInstanceOf(
			SchemaManageGate::class,
			RbacCollaborators::schemaManageGate(
				$this->createMock(IUserSession::class),
				$this->createMock(IGroupManager::class),
				$this->createMock(SchemaMapperInterface::class)
			)
		);
		$this->assertInstanceOf(PurposeAttribution::class, AuditTrailCollaborators::purposeAttribution($container));
		$this->assertInstanceOf(TokenAttribution::class, AuditTrailCollaborators::tokenAttribution($container));
		$this->assertInstanceOf(OrganisationContextAttribution::class, AuditTrailCollaborators::organisationContextAttribution());
		$this->assertInstanceOf(SharedMasterDataService::class, TenancyCollaborators::sharedMasterData($this->createMock(IDBConnection::class)));
		$this->assertInstanceOf(TenantLogRedactor::class, TenancyCollaborators::tenantLogRedactor(null));
		$this->assertInstanceOf(TenantLogRedactor::class, TenancyCollaborators::tenantLogRedactor($this->createMock(IAppConfig::class)));
	}//end testTheBuildersReturnTheirConcreteService()

	public function testWithoutMcpScopeIsMcpScopeStrip(): void {
		$authorization = ['read' => ['staff', ['group' => 'mcp', 'scope' => 'mcp:read']], 'update' => ['admin']];

		$this->assertSame(McpScope::strip(authorization: $authorization), RbacCollaborators::withoutMcpScope($authorization));
		$this->assertNull(RbacCollaborators::withoutMcpScope(null));
		$this->assertSame([], RbacCollaborators::withoutMcpScope([]));
	}//end testWithoutMcpScopeIsMcpScopeStrip()

	public function testTheElevationAttributionOfARowComesFromTheAttributionService(): void {
		$row         = new AuditTrail();
		$attribution = $this->createMock(ElevationAttributionInterface::class);
		$attribution->expects($this->once())->method('attributionFor')->with($this->identicalTo($row))->willReturn(['elevatedBy' => 'anna']);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ElevationAttributionInterface::class)->willReturn($attribution);

		$this->assertSame(['elevatedBy' => 'anna'], AuditTrailCollaborators::elevationAttribution($container, $row));
	}//end testTheElevationAttributionOfARowComesFromTheAttributionService()

	public function testAMissingOrFailingAttributionServiceGivesNoElevation(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('not registered'));
		$this->assertNull(AuditTrailCollaborators::elevationAttribution($container, new AuditTrail()));

		$attribution = $this->createMock(ElevationAttributionInterface::class);
		$attribution->method('attributionFor')->willThrowException(new RuntimeException('db down'));
		$failing = $this->createMock(ContainerInterface::class);
		$failing->method('get')->willReturn($attribution);
		$this->assertNull(AuditTrailCollaborators::elevationAttribution($failing, new AuditTrail()));
	}//end testAMissingOrFailingAttributionServiceGivesNoElevation()
}//end class
