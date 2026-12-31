<?php

/**
 * The demo data installer is a contract the Core area offers, and its former name still works.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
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

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Kernel\Contracts\Core\DemoDataServiceInterface;
use OCA\OpenRegister\Service\ContractBindings;
use OCA\OpenRegister\Service\DemoDataService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * @coversNothing
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
class DemoDataContractTest extends TestCase {

	/**
	 * The demo data service implements the contract under its new and its former name.
	 *
	 * @return void
	 */
	public function testTheServiceKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Service\\DemoDataServiceInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(DemoDataService::class, DemoDataServiceInterface::class));
		$this->assertTrue(is_subclass_of(DemoDataService::class, $former));
	}//end testTheServiceKeepsTheFormerContractName()

	/**
	 * The contract lives in the Core contracts, offers only listChoices() and install(),
	 * and is bound to the demo data service.
	 *
	 * @return void
	 */
	public function testTheContractIsACoreContractBoundToTheService(): void {
		$contract = new ReflectionClass(DemoDataServiceInterface::class);
		$names    = array_map(static fn (ReflectionMethod $method): string => $method->getName(), $contract->getMethods());
		sort($names);

		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Core', $contract->getNamespaceName());
		$this->assertSame(['install', 'listChoices'], $names);
		$this->assertSame(DemoDataService::class, ContractBindings::bindings()[DemoDataServiceInterface::class] ?? null);
	}//end testTheContractIsACoreContractBoundToTheService()
}//end class
