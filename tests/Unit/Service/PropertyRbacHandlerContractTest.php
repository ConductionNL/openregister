<?php

/**
 * The property RBAC handler is a contract the Core area offers, and its former name still works.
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

use OCA\OpenRegister\Kernel\Contracts\Core\PropertyRbacHandlerInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Object\Permission\PropertyReadAccessInterface;
use OCA\OpenRegister\Service\Object\Permission\PropertyRulesInterface;
use OCA\OpenRegister\Service\Object\Permission\PropertyWriteAccessInterface;
use OCA\OpenRegister\Service\Object\Permission\WriteOnlyPropertiesInterface;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(PropertyRbacHandler::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class PropertyRbacHandlerContractTest extends TestCase {

	/**
	 * The handler implements the contract under its new and its former name.
	 *
	 * @return void
	 */
	public function testTheHandlerKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Service\\PropertyRbacHandlerInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(PropertyRbacHandler::class, PropertyRbacHandlerInterface::class));
		$this->assertTrue(is_subclass_of(PropertyRbacHandler::class, $former));
	}//end testTheHandlerKeepsTheFormerContractName()

	/**
	 * The contract lives in the Core contracts, keeps its four roles and is bound to the handler.
	 *
	 * @return void
	 */
	public function testTheContractIsACoreContractBoundToTheHandler(): void {
		$contract = new ReflectionClass(PropertyRbacHandlerInterface::class);
		$roles    = $contract->getInterfaceNames();
		sort($roles);

		$expected = [
			PropertyReadAccessInterface::class,
			PropertyRulesInterface::class,
			PropertyWriteAccessInterface::class,
			WriteOnlyPropertiesInterface::class,
		];
		sort($expected);

		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Core', $contract->getNamespaceName());
		$this->assertSame($expected, $roles);
		$this->assertSame(PropertyRbacHandler::class, CoreServiceBindings::BINDINGS[PropertyRbacHandlerInterface::class] ?? null);
	}//end testTheContractIsACoreContractBoundToTheHandler()
}//end class
