<?php

/**
 * The state-field rules are a contract Core offers, and their former name still works.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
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

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\StateFieldRulesInterface;
use OCA\OpenRegister\Service\Lifecycle\StateFieldRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;

#[CoversClass(StateFieldRules::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class StateFieldRulesContractTest extends TestCase {

	/**
	 * The rules value implements the contract under its new and its former name.
	 *
	 * @return void
	 */
	public function testTheRulesKeepTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Service\\Lifecycle\\StateFieldRulesInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(StateFieldRules::class, StateFieldRulesInterface::class));
		$this->assertTrue(is_subclass_of(StateFieldRules::class, $former));
		$this->assertSame(
			['getState', 'isEmpty', 'getHidden', 'getReadOnly', 'getRequired', 'messageFor', 'jsonSerialize'],
			array_map(
				static fn ($method): string => $method->getName(),
				(new ReflectionClass(StateFieldRulesInterface::class))->getMethods()
			)
		);
	}//end testTheRulesKeepTheFormerContractName()

	/**
	 * The contract lives in the Core contracts, and the property-access contract returns it.
	 *
	 * @return void
	 */
	public function testTheContractIsACoreContractThatPropertyAccessReturns(): void {
		$this->assertSame(
			'OCA\\OpenRegister\\Kernel\\Contracts\\Core',
			(new ReflectionClass(StateFieldRulesInterface::class))->getNamespaceName()
		);

		$returnType = (new ReflectionClass(PropertyAccessInterface::class))->getMethod('stateFieldRulesFor')->getReturnType();
		$this->assertInstanceOf(ReflectionNamedType::class, $returnType);
		$this->assertSame(StateFieldRulesInterface::class, $returnType->getName());
	}//end testTheContractIsACoreContractThatPropertyAccessReturns()
}//end class
