<?php

/**
 * The integration catalogue is a contract the Integrations area offers, and its former name still works.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

use OCA\OpenRegister\Kernel\Contracts\Core\IntegrationIdIndexInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\IntegrationCatalogueInterface;
use OCA\OpenRegister\Service\Integration\IntegrationRegistry;
use OCA\OpenRegister\Service\Integration\IntegrationWiring;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversNothing]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class IntegrationCatalogueContractTest extends TestCase {

	/**
	 * The registry implements the contract under its new and its former name.
	 *
	 * @return void
	 */
	public function testTheRegistryKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Service\\Integration\\IntegrationCatalogueInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(IntegrationRegistry::class, IntegrationCatalogueInterface::class));
		$this->assertTrue(is_subclass_of(IntegrationRegistry::class, $former));
	}//end testTheRegistryKeepsTheFormerContractName()

	/**
	 * The contract lives in the Integrations contracts, keeps its three methods and is bound to the registry.
	 *
	 * @return void
	 */
	public function testTheContractIsAnIntegrationsContractBoundToTheRegistry(): void {
		$contract = new ReflectionClass(IntegrationCatalogueInterface::class);
		$own      = [];
		foreach ($contract->getMethods() as $method) {
			if ($method->getDeclaringClass()->getName() === IntegrationCatalogueInterface::class) {
				$own[] = $method->getName();
			}
		}

		sort($own);

		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Integrations', $contract->getNamespaceName());
		$this->assertSame(['get', 'getEnabled', 'list'], $own);
		$this->assertTrue($contract->isSubclassOf(IntegrationIdIndexInterface::class));

		$bindings = json_decode((string) file_get_contents(IntegrationWiring::MAP_FILE), true);
		$this->assertSame(IntegrationRegistry::class, $bindings[IntegrationCatalogueInterface::class] ?? null);
	}//end testTheContractIsAnIntegrationsContractBoundToTheRegistry()
}//end class
