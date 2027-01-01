<?php

/**
 * The Kernel ports three Processes callers of Core hold instead of Core's own interfaces (package Y32).
 *
 * The flow run API's access bundle keeps the tenancy port, and the entity
 * relation write-check classes and the referenced calculation refresher keep
 * the register and schema catalogue port. Each port is bound in Core's own map to
 * the class the caller got before, so the caller keeps the same instance. A
 * caller that types against a Core interface again brings the cross-area
 * reference back, and a port without its binding is a runtime 500 the other
 * unit tests do not see; this test pins both.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\Controller\Support\EmailParentObjectResolver;
use OCA\OpenRegister\Controller\Support\FlowRunAccess;
use OCA\OpenRegister\Controller\Support\ObjectUpdateVerdict;
use OCA\OpenRegister\Controller\Support\RelationObjectResolver;
use OCA\OpenRegister\Db\DbRegistrar;
use OCA\OpenRegister\Db\LazySchemaCatalog;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface;
use OCA\OpenRegister\Service\Calculation\ReferencedCalculationRefresher;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\OrganisationService;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionNamedType;
use ReflectionProperty;

#[CoversNothing]
final class ProcessesCoreKernelPortsY32Test extends TestCase {

	/**
	 * Caller class, the property that holds the port, and the port.
	 *
	 * @return array<string, array{class-string, string, class-string}>
	 */
	public static function callers(): array {
		return [
			'flow run access, tenancy' => [FlowRunAccess::class, 'organisationService', TenancyInterface::class],
			'entity relation object resolver, catalogue' => [RelationObjectResolver::class, 'catalog', RegisterSchemaCatalogInterface::class],
			'entity relation update verdict, catalogue' => [ObjectUpdateVerdict::class, 'catalog', RegisterSchemaCatalogInterface::class],
			'entity relation email parent resolver, catalogue' => [EmailParentObjectResolver::class, 'catalog', RegisterSchemaCatalogInterface::class],
			'referenced calculation refresher, catalogue' => [ReferencedCalculationRefresher::class, 'catalog', RegisterSchemaCatalogInterface::class],
		];
	}//end callers()

	/**
	 * The caller holds the Kernel port, not a Core interface.
	 *
	 * @param class-string $caller   The calling class.
	 * @param string       $property The property that holds the dependency.
	 * @param class-string $port     The Kernel port it must be typed against.
	 *
	 * @return void
	 */
	#[DataProvider('callers')]
	public function testTheCallerHoldsTheKernelPort(string $caller, string $property, string $port): void {
		$type = (new ReflectionProperty($caller, $property))->getType();

		$this->assertInstanceOf(ReflectionNamedType::class, $type);
		$this->assertSame($port, $type->getName());
	}//end testTheCallerHoldsTheKernelPort()

	/**
	 * Core's tenancy port is bound to the organisation service, which implements it.
	 *
	 * @return void
	 */
	public function testTheTenancyPortIsBoundToTheOrganisationService(): void {
		$this->assertSame(OrganisationService::class, CoreServiceBindings::BINDINGS[TenancyInterface::class] ?? null);
		$this->assertTrue(is_subclass_of(OrganisationService::class, TenancyInterface::class));
	}//end testTheTenancyPortIsBoundToTheOrganisationService()

	/**
	 * The catalogue port is bound to the lazy catalogue, which implements it.
	 *
	 * @return void
	 */
	public function testTheCataloguePortIsBoundToTheLazyCatalogue(): void {
		$this->assertSame(LazySchemaCatalog::class, DbRegistrar::bindings()[RegisterSchemaCatalogInterface::class] ?? null);
		$this->assertTrue(is_subclass_of(LazySchemaCatalog::class, RegisterSchemaCatalogInterface::class));
	}//end testTheCataloguePortIsBoundToTheLazyCatalogue()
}//end class
