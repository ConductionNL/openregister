<?php

/**
 * LeafMcpProviderListener announces the leaf's provider, and only on its event.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\AppHost
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost;

use OCA\OpenRegister\AppHost\LeafMcpProviderListener;
use OCA\OpenRegister\Mcp\IMcpToolProvider;
use OCA\OpenRegister\Mcp\RegisterMcpToolProvidersEvent;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;

/**
 * Tests LeafMcpProviderListener.
 */
class LeafMcpProviderListenerTest extends TestCase {

	/**
	 * The provider is registered on the MCP registration event.
	 *
	 * @return void
	 */
	public function testRegistersTheProviderOnTheEvent(): void {
		$provider = $this->createMock(IMcpToolProvider::class);
		$event = new RegisterMcpToolProvidersEvent();

		(new LeafMcpProviderListener(provider: $provider))->handle($event);

		$this->assertSame([$provider], $event->getProviders());
	}//end testRegistersTheProviderOnTheEvent()

	/**
	 * Another event is ignored.
	 *
	 * @return void
	 */
	public function testIgnoresOtherEvents(): void {
		$provider = $this->createMock(IMcpToolProvider::class);
		$provider->expects($this->never())->method('getAppId');

		(new LeafMcpProviderListener(provider: $provider))->handle(new Event());

		$this->addToAssertionCount(1);
	}//end testIgnoresOtherEvents()
}//end class
