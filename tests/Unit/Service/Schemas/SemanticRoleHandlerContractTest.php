<?php

/**
 * The semantic role handler is a contract the Core area offers, and its former name still works.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schemas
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

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

use OCA\OpenRegister\Kernel\Contracts\Core\SemanticRoleHandlerInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Schemas\SemanticRoleHandler;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversNothing]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class SemanticRoleHandlerContractTest extends TestCase {

	/**
	 * The handler implements the contract under its new and its former name.
	 *
	 * @return void
	 */
	public function testTheHandlerKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Service\\Schemas\\SemanticRoleHandlerInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(SemanticRoleHandler::class, SemanticRoleHandlerInterface::class));
		$this->assertTrue(is_subclass_of(SemanticRoleHandler::class, $former));
	}//end testTheHandlerKeepsTheFormerContractName()

	/**
	 * The contract lives in the Core contracts, offers only the three calls its callers make, and is bound to the handler.
	 *
	 * @return void
	 */
	public function testTheContractIsACoreContractBoundToTheHandler(): void {
		$contract = new ReflectionClass(SemanticRoleHandlerInterface::class);
		$methods  = array_map(static fn ($method): string => $method->getName(), $contract->getMethods());
		sort($methods);

		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Core', $contract->getNamespaceName());
		$this->assertSame(['helpTexts', 'roles', 'violations'], $methods);
		$this->assertSame(SemanticRoleHandler::class, CoreServiceBindings::bindings()[SemanticRoleHandlerInterface::class] ?? null);
	}//end testTheContractIsACoreContractBoundToTheHandler()

	/**
	 * The handler answers through the contract: a declared role names its property.
	 *
	 * @return void
	 */
	public function testTheHandlerAnswersThroughTheContract(): void {
		$handler = new SemanticRoleHandler();
		$this->assertInstanceOf(SemanticRoleHandlerInterface::class, $handler);
		$properties = [
			'name'    => ['type' => 'string', 'x-openregister-role' => 'title'],
			'owner'   => ['type' => 'string', 'x-openregister-role' => 'assignee'],
			'comment' => ['type' => 'string'],
		];

		$this->assertSame(['title' => 'name', 'assignee' => 'owner'], $handler->roles($properties));
		$this->assertSame([], $handler->violations($properties));
	}//end testTheHandlerAnswersThroughTheContract()
}//end class
