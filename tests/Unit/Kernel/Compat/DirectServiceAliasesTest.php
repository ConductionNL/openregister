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
use OCP\IContainer;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Kernel\Compat\DirectServiceAliases
 */
final class DirectServiceAliasesTest extends TestCase {

	/**
	 * Unbind after every test, as Application::register() does.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		DirectServiceAliases::bind(container: null);
		parent::tearDown();
	}//end tearDown()

	/**
	 * Without a bound container the alias is queued on the context, as before.
	 *
	 * @return void
	 */
	public function testUnboundAliasGoesToTheContext(): void {
		$context = $this->createMock(IRegistrationContext::class);
		$context->expects($this->once())->method('registerServiceAlias')->with('Old\\Name', 'New\\Name');

		DirectServiceAliases::alias(context: $context, alias: 'Old\\Name', target: 'New\\Name');
	}//end testUnboundAliasGoesToTheContext()

	/**
	 * With a bound container the alias is registered on it, and the context's queue stays empty.
	 *
	 * @return void
	 */
	public function testBoundAliasGoesToTheContainer(): void {
		$container = $this->createMock(IContainer::class);
		$container->expects($this->once())->method('registerAlias')->with('Some\\Contract', 'Some\\Service');
		$context = $this->createMock(IRegistrationContext::class);
		$context->expects($this->never())->method('registerServiceAlias');

		DirectServiceAliases::bind(container: $container);
		DirectServiceAliases::alias(context: $context, alias: 'Some\\Contract', target: 'Some\\Service');
	}//end testBoundAliasGoesToTheContainer()

	/**
	 * Unbinding sends later aliases to the context again.
	 *
	 * @return void
	 */
	public function testUnbindRestoresTheContext(): void {
		$container = $this->createMock(IContainer::class);
		$container->expects($this->never())->method('registerAlias');
		$context = $this->createMock(IRegistrationContext::class);
		$context->expects($this->once())->method('registerServiceAlias');

		DirectServiceAliases::bind(container: $container);
		DirectServiceAliases::bind(container: null);
		DirectServiceAliases::alias(context: $context, alias: 'A', target: 'B');
	}//end testUnbindRestoresTheContext()
}//end class
