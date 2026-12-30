<?php

/**
 * DirectServiceAliasesTest: aliases go to the bound app container, else to the registration context.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Compat
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Compat;

use OCA\OpenRegister\Kernel\Compat\DirectServiceAliases;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Closure;
use OCP\IContainer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

#[CoversClass(\OCA\OpenRegister\Kernel\Compat\DirectServiceAliases::class)]
final class DirectServiceAliasesTest extends TestCase {

	/**
	 * Unbind after every test, as Application::register() does.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		(new DirectServiceAliases())->bind(container: null);
		parent::tearDown();
	}//end tearDown()

	/**
	 * Without a bound container the alias is queued on the context, as before.
	 *
	 * @return void
	 */
	public function testUnboundAliasGoesToTheContext(): void {
		$context = $this->createMock(originalClassName: IRegistrationContext::class);
		$context->expects($this->once())->method('registerServiceAlias')->with('Old\\Name', 'New\\Name');

		(new DirectServiceAliases())->aliasAll(context: $context, bindings: ['Old\\Name' => 'New\\Name']);
	}//end testUnboundAliasGoesToTheContext()

	/**
	 * With a bound container the alias is a shared service on it that answers its target, and the context's queue stays empty.
	 *
	 * @return void
	 */
	public function testBoundAliasGoesToTheContainer(): void {
		$registered = null;
		$container  = $this->createMock(originalClassName: IContainer::class);
		$container->expects($this->never())->method('registerAlias');
		$container->expects($this->once())->method('registerService')->with(
			'Some\\Contract',
			$this->callback(callback: static function (Closure $closure) use (&$registered): bool {
				$registered = $closure;
				return true;
			}),
			true
		);
		$context = $this->createMock(originalClassName: IRegistrationContext::class);
		$context->expects($this->never())->method('registerServiceAlias');

		(new DirectServiceAliases())->bind(container: $container);
		(new DirectServiceAliases())->aliasAll(context: $context, bindings: ['Some\\Contract' => 'Some\\Service']);

		// The shared alias answers whatever the container holds under the target.
		$service = new \stdClass();
		$lookup  = $this->createMock(originalClassName: ContainerInterface::class);
		$lookup->expects($this->once())->method('get')->with('Some\\Service')->willReturn($service);
		$this->assertInstanceOf(expected: Closure::class, actual: $registered);
		$this->assertSame(expected: $service, actual: $registered($lookup));
	}//end testBoundAliasGoesToTheContainer()

	/**
	 * Unbinding sends later aliases to the context again.
	 *
	 * @return void
	 */
	public function testUnbindRestoresTheContext(): void {
		$container = $this->createMock(originalClassName: IContainer::class);
		$container->expects($this->never())->method('registerService');
		$context = $this->createMock(originalClassName: IRegistrationContext::class);
		$context->expects($this->once())->method('registerServiceAlias');

		(new DirectServiceAliases())->bind(container: $container);
		(new DirectServiceAliases())->bind(container: null);
		(new DirectServiceAliases())->aliasAll(context: $context, bindings: ['A' => 'B']);
	}//end testUnbindRestoresTheContext()

	/**
	 * Every entry of the map is registered, in map order.
	 *
	 * @return void
	 */
	public function testEveryEntryIsRegisteredInMapOrder(): void {
		$seen    = [];
		$context = $this->createMock(originalClassName: IRegistrationContext::class);
		$context->expects($this->exactly(count: 2))->method('registerServiceAlias')->willReturnCallback(
			static function (string $alias, string $target) use (&$seen): void {
				$seen[] = $alias . '=' . $target;
			}
		);

		(new DirectServiceAliases())->aliasAll(context: $context, bindings: ['B' => 'Two', 'A' => 'One']);

		$this->assertSame(expected: ['B=Two', 'A=One'], actual: $seen);
	}//end testEveryEntryIsRegisteredInMapOrder()
}//end class
