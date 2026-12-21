<?php

/**
 * The search provider registrar registers the objects provider; the Notifications component registers its own.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search;

use OCA\OpenRegister\Capabilities\PlatformIntegrations;
use OCA\OpenRegister\Search\SearchProviderRegistrar;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;

class SearchProviderRegistrarTest extends TestCase {

	/**
	 * register() registers the objects provider and the flow tasks provider, and no service.
	 *
	 * @return void
	 */
	public function testRegistersTheObjectsProvider(): void {
		$registered = [];
		$context    = $this->createMock(IRegistrationContext::class);
		$context->method('registerSearchProvider')->willReturnCallback(
			function (string $class) use (&$registered): void {
				$registered[] = $class;
			}
		);
		$context->expects($this->never())->method('registerService');

		(new SearchProviderRegistrar())->register(context: $context);

		$this->assertSame(
			[
				'OCA\OpenRegister\Search\ObjectsProvider',
			],
			$registered
		);
	}//end testRegistersTheObjectsProvider()

	/**
	 * PROVIDER names the objects provider, and the platform integration catalogue reads it from here.
	 *
	 * @return void
	 */
	public function testProviderNamesTheObjectsProviderTheCatalogueAdvertises(): void {
		$this->assertSame('OCA\OpenRegister\Search\ObjectsProvider', SearchProviderRegistrar::PROVIDER);
		$this->assertSame(SearchProviderRegistrar::PROVIDER, PlatformIntegrations::IMPLEMENTATIONS['search-provider']);
	}//end testProviderNamesTheObjectsProviderTheCatalogueAdvertises()
}//end class
