<?php

/**
 * The semantic type resolver is a contract the Core area offers, and its former name still works.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Kernel\Contracts\Core\SemanticTypeResolverInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\SemanticTypeResolver;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversNothing]
class SemanticTypeResolverContractTest extends TestCase {

	/**
	 * The resolver implements the Core contract under its new and its former name.
	 *
	 * @return void
	 */
	public function testTheResolverKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Service\\SemanticTypeResolverInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(SemanticTypeResolver::class, SemanticTypeResolverInterface::class));
		$this->assertTrue(is_subclass_of(SemanticTypeResolver::class, $former));
	}//end testTheResolverKeepsTheFormerContractName()

	/**
	 * There is one contract: it lives in the Core contracts, is bound to the resolver and keeps its three methods.
	 *
	 * @return void
	 */
	public function testTheContractIsTheOneCoreContractBoundToTheResolver(): void {
		$contract = new ReflectionClass(SemanticTypeResolverInterface::class);
		$methods  = array_map(static fn ($method): string => $method->getName(), $contract->getMethods());
		sort($methods);

		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Core', $contract->getNamespaceName());
		$this->assertSame(['clearCache', 'findRegisterForSchema', 'resolveSchemaByImplements'], $methods);
		$this->assertSame(SemanticTypeResolver::class, CoreServiceBindings::BINDINGS[SemanticTypeResolverInterface::class] ?? null);
		$this->assertArrayNotHasKey('OCA\\OpenRegister\\Service\\SemanticTypeResolverInterface', CoreServiceBindings::BINDINGS);

		$implemented = (new ReflectionClass(SemanticTypeResolver::class))->getInterfaceNames();
		$this->assertSame([SemanticTypeResolverInterface::class], $implemented);
	}//end testTheContractIsTheOneCoreContractBoundToTheResolver()
}//end class
