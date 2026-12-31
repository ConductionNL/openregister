<?php

/**
 * The system-operation scope is a contract: bound in the container, shared by every instance.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Kernel\Contracts\SystemOperationContextInterface;
use OCA\OpenRegister\Service\ContractBindings;
use OCA\OpenRegister\Service\Object\DraftCallerRule;
use OCA\OpenRegister\Service\Rbac\ExplicitReveal;
use OCA\OpenRegister\Service\SystemOperationContext;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[CoversClass(\OCA\OpenRegister\Service\Rbac\ExplicitReveal::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftCallerRule::class)]
final class SystemOperationContextContractTest extends TestCase {

	/**
	 * The contract is bound to the one implementation, so DI hands every consumer the shared service.
	 *
	 * @return void
	 */
	public function testTheContractIsBoundToTheImplementation(): void {
		$this->assertSame(
			SystemOperationContext::class,
			ContractBindings::bindings()[SystemOperationContextInterface::class] ?? null
		);
		$this->assertInstanceOf(SystemOperationContextInterface::class, new SystemOperationContext());
	}//end testTheContractIsBoundToTheImplementation()

	/**
	 * No method of the scope is static any more: callers must hold an instance.
	 *
	 * @return void
	 */
	public function testNoMethodIsStatic(): void {
		foreach (['run', 'suspend', 'assertSystem', 'isActive'] as $method) {
			$this->assertFalse((new ReflectionMethod(SystemOperationContext::class, $method))->isStatic(), $method . ' is an instance method');
		}
	}//end testNoMethodIsStatic()

	/**
	 * Two instances agree: a scope opened through one is seen through the other, and closes for both.
	 *
	 * @return void
	 */
	public function testInstancesShareTheRequestScope(): void {
		$opener   = new SystemOperationContext();
		$observer = new SystemOperationContext();

		$seen = $opener->run(static fn (): bool => $observer->isActive());

		$this->assertTrue($seen);
		$this->assertFalse($observer->isActive());
		$this->assertFalse($opener->isActive());
	}//end testInstancesShareTheRequestScope()

	/**
	 * A consumer reads the injected scope, not a process-wide static: a test double decides.
	 *
	 * @return void
	 */
	public function testAConsumerAsksTheInjectedScope(): void {
		$scope = $this->createMock(SystemOperationContextInterface::class);
		$scope->method('isActive')->willReturn(true);

		$this->assertTrue((new ExplicitReveal(systemScope: $scope))->isTrusted());

		$closed = $this->createMock(SystemOperationContextInterface::class);
		$closed->method('isActive')->willReturn(false);

		$this->assertFalse((new ExplicitReveal(systemScope: $closed))->isTrusted());
	}//end testAConsumerAsksTheInjectedScope()

	/**
	 * A consumer built without the argument falls back to the shared scope.
	 *
	 * @return void
	 */
	public function testADefaultConsumerFollowsTheSharedScope(): void {
		$reveal = new ExplicitReveal();

		$this->assertFalse($reveal->isTrusted());
		$this->assertTrue((new SystemOperationContext())->run(static fn (): bool => $reveal->isTrusted()));
		$this->assertInstanceOf(DraftCallerRule::class, new DraftCallerRule());
	}//end testADefaultConsumerFollowsTheSharedScope()
}//end class
