<?php

/**
 * OutboundClientFactory: every client it hands out goes through the outbound wrapper.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Outbound
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Test of container wiring; the wrapped client carries its own spec.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Outbound;

use OCA\OpenRegister\Kernel\Contracts\Integrations\OutboundBreakerInterface;
use OCA\OpenRegister\Service\Outbound\OutboundClientFactory;
use OCA\OpenRegister\Service\Outbound\OutboundHttpClient;
use OCA\OpenRegister\Service\Outbound\ProxySettingsInterface;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * The factory wraps the platform's client with the proxy settings and breakers it was built with.
 */
#[CoversClass(OutboundClientFactory::class)]
#[UsesClass(OutboundHttpClient::class)]
final class OutboundClientFactoryTest extends TestCase {

	/**
	 * Read a private property of the wrapped client.
	 *
	 * @param OutboundHttpClient $client The client.
	 * @param string             $name   The property name.
	 *
	 * @return mixed The value.
	 */
	private static function field(OutboundHttpClient $client, string $name): mixed {
		return (new ReflectionProperty(class: OutboundHttpClient::class, property: $name))->getValue(object: $client);
	}//end field()

	/**
	 * The new client wraps the platform client, the proxy settings and the breakers.
	 *
	 * @return void
	 */
	public function testItWrapsThePlatformClientWithProxyAndBreakers(): void {
		$inner    = $this->createMock(originalClassName: IClient::class);
		$service  = $this->createMock(originalClassName: IClientService::class);
		$proxy    = $this->createMock(originalClassName: ProxySettingsInterface::class);
		$breakers = $this->createMock(originalClassName: OutboundBreakerInterface::class);
		$service->expects($this->once())->method('newClient')->willReturn($inner);

		$client = (new OutboundClientFactory(clientService: $service, proxy: $proxy, breakers: $breakers))->newClient();

		$this->assertInstanceOf(expected: OutboundHttpClient::class, actual: $client);
		$this->assertSame(expected: $inner, actual: self::field(client: $client, name: 'inner'));
		$this->assertSame(expected: $proxy, actual: self::field(client: $client, name: 'proxy'));
		$this->assertSame(expected: $breakers, actual: self::field(client: $client, name: 'breakers'));
	}//end testItWrapsThePlatformClientWithProxyAndBreakers()

	/**
	 * Without breakers the wrapped client has none, and a caller's handler is not passed on.
	 *
	 * @return void
	 */
	public function testAHandlerIsIgnoredAndBreakersStayOptional(): void {
		$inner   = $this->createMock(originalClassName: IClient::class);
		$service = $this->createMock(originalClassName: IClientService::class);
		$service->expects($this->once())->method('newClient')->with()->willReturn($inner);

		$factory = new OutboundClientFactory(clientService: $service, proxy: $this->createMock(originalClassName: ProxySettingsInterface::class));
		$client  = $factory->newClient(handler: static fn () => null);

		$this->assertSame(expected: $inner, actual: self::field(client: $client, name: 'inner'));
		$this->assertNull(actual: self::field(client: $client, name: 'breakers'));
	}//end testAHandlerIsIgnoredAndBreakersStayOptional()
}//end class
