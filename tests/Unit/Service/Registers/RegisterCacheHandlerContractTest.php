<?php

/**
 * The register cache handler is a contract the Core area owns, and its former name still works.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Registers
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

namespace OCA\OpenRegister\Tests\Unit\Service\Registers;

use OCA\OpenRegister\Kernel\Contracts\Core\RegisterCacheHandlerInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Registers\RegisterCacheHandler;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversNothing]
class RegisterCacheHandlerContractTest extends TestCase {

	/**
	 * The handler implements the contract under its new and its former name.
	 *
	 * @return void
	 */
	public function testTheHandlerKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Service\\Registers\\RegisterCacheHandlerInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(RegisterCacheHandler::class, RegisterCacheHandlerInterface::class));
		$this->assertTrue(is_subclass_of(RegisterCacheHandler::class, $former));
	}//end testTheHandlerKeepsTheFormerContractName()

	/**
	 * The contract lives in the Core contracts, keeps its one method and is bound to the handler.
	 *
	 * @return void
	 */
	public function testTheContractIsACoreContractBoundToTheHandler(): void {
		$contract = new ReflectionClass(RegisterCacheHandlerInterface::class);
		$methods  = array_map(static fn ($method): string => $method->getName(), $contract->getMethods());

		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Core', $contract->getNamespaceName());
		$this->assertSame(['invalidate'], $methods);
		$this->assertMatchesRegularExpression(
			'/RegisterCacheHandlerInterface::class\s*=>\s*RegisterCacheHandler::class/',
			(string) file_get_contents((new ReflectionClass(CoreServiceBindings::class))->getFileName())
		);
	}//end testTheContractIsACoreContractBoundToTheHandler()
}//end class
