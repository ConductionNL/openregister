<?php

/**
 * The URN service is a contract the Core area offers, and its former name still works.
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

use OCA\OpenRegister\Kernel\Contracts\Core\UrnServiceInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\UrnService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * @coversNothing
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
class UrnServiceContractTest extends TestCase {

	/**
	 * The URN service implements the contract under its new and its former name.
	 *
	 * @return void
	 */
	public function testTheServiceKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Service\\UrnServiceInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(UrnService::class, UrnServiceInterface::class));
		$this->assertTrue(is_subclass_of(UrnService::class, $former));
	}//end testTheServiceKeepsTheFormerContractName()

	/**
	 * The contract lives in the Core contracts, is bound to the URN service and keeps its five methods.
	 *
	 * @return void
	 */
	public function testTheContractIsACoreContractBoundToTheService(): void {
		$contract = new ReflectionClass(UrnServiceInterface::class);
		$methods  = array_map(static fn ($method): string => $method->getName(), $contract->getMethods());
		sort($methods);

		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Core', $contract->getNamespaceName());
		$this->assertSame(['getInstanceSlug', 'parse', 'resolveBulk', 'resolveUrl', 'urnFromUrl'], $methods);
		$this->assertSame(UrnService::class, CoreServiceBindings::BINDINGS[UrnServiceInterface::class] ?? null);
	}//end testTheContractIsACoreContractBoundToTheService()
}//end class
