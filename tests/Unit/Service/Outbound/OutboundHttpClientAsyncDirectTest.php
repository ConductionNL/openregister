<?php

/**
 * The outbound client's asynchronous methods and its synchronous HEAD, each
 * called by name: an async call carries the proxy, never sends the dependency
 * name to the transport and never goes through a breaker; HEAD does go
 * through the breaker keyed on the named dependency.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Outbound
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/api-surface-governance/spec.md#requirement-the-instance-answers-the-well-known-paths-and-honours-an-administered-proxy-req-avs-004
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Outbound;

use OCA\OpenRegister\Kernel\Contracts\Integrations\OutboundBreakerInterface;
use OCA\OpenRegister\Service\Outbound\OutboundHttpClient;
use OCA\OpenRegister\Service\Outbound\ProxySettingsInterface;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IPromise;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Direct tests for the async methods and head() of {@see OutboundHttpClient}.
 */
#[CoversClass(\OCA\OpenRegister\Service\Outbound\OutboundHttpClient::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class OutboundHttpClientAsyncDirectTest extends TestCase {

	private const URI = 'https://brp.example.test/personen';

	private const PROXY = ['proxy' => 'http://proxy.test:3128'];

	/**
	 * A proxy setting that answers with the administered proxy.
	 *
	 * @return ProxySettingsInterface The setting.
	 */
	private function proxy(): ProxySettingsInterface {
		$proxy = $this->createMock(ProxySettingsInterface::class);
		$proxy->method('requestOptions')->willReturn(self::PROXY);
		return $proxy;
	}//end proxy()

	/**
	 * A breaker set that must never be asked.
	 *
	 * @return OutboundBreakerInterface The breakers.
	 */
	private function untouchedBreakers(): OutboundBreakerInterface {
		$breakers = $this->createMock(OutboundBreakerInterface::class);
		$breakers->expects($this->never())->method('send');
		return $breakers;
	}//end untouchedBreakers()

	/**
	 * Run one async method by name and return the options the transport got.
	 *
	 * @param string $method The async method.
	 *
	 * @return array<string, mixed> The options sent.
	 */
	private function sentBy(string $method): array {
		$promise = $this->createMock(IPromise::class);
		$sent    = null;
		$inner   = $this->createMock(IClient::class);
		$inner->expects($this->once())->method($method)->willReturnCallback(
			function (string $uri, array $options) use (&$sent, $promise): IPromise {
				$this->assertSame(self::URI, $uri);
				$sent = $options;
				return $promise;
			}
		);
		$client = new OutboundHttpClient(inner: $inner, proxy: $this->proxy(), breakers: $this->untouchedBreakers());

		$options = [OutboundHttpClient::DEPENDENCY_OPTION => 'BRP', 'timeout' => 5];
		$result  = match ($method) {
			'getAsync'     => $client->getAsync(uri: self::URI, options: $options),
			'headAsync'    => $client->headAsync(uri: self::URI, options: $options),
			'postAsync'    => $client->postAsync(uri: self::URI, options: $options),
			'putAsync'     => $client->putAsync(uri: self::URI, options: $options),
			'deleteAsync'  => $client->deleteAsync(uri: self::URI, options: $options),
			'optionsAsync' => $client->optionsAsync(uri: self::URI, options: $options),
		};
		$this->assertSame($promise, $result, $method.' returns the decorated client\'s promise');

		return $sent;
	}//end sentBy()

	/**
	 * getAsync: proxy merged in, dependency name stripped, no breaker.
	 *
	 * @return void
	 */
	public function testGetAsyncCarriesTheProxyAndDropsTheDependencyName(): void {
		$this->assertSame(['proxy' => 'http://proxy.test:3128', 'timeout' => 5], $this->sentBy(method: 'getAsync'));
	}//end testGetAsyncCarriesTheProxyAndDropsTheDependencyName()

	/**
	 * headAsync: proxy merged in, dependency name stripped, no breaker.
	 *
	 * @return void
	 */
	public function testHeadAsyncCarriesTheProxyAndDropsTheDependencyName(): void {
		$this->assertSame(['proxy' => 'http://proxy.test:3128', 'timeout' => 5], $this->sentBy(method: 'headAsync'));
	}//end testHeadAsyncCarriesTheProxyAndDropsTheDependencyName()

	/**
	 * postAsync: proxy merged in, dependency name stripped, no breaker.
	 *
	 * @return void
	 */
	public function testPostAsyncCarriesTheProxyAndDropsTheDependencyName(): void {
		$this->assertSame(['proxy' => 'http://proxy.test:3128', 'timeout' => 5], $this->sentBy(method: 'postAsync'));
	}//end testPostAsyncCarriesTheProxyAndDropsTheDependencyName()

	/**
	 * putAsync: proxy merged in, dependency name stripped, no breaker.
	 *
	 * @return void
	 */
	public function testPutAsyncCarriesTheProxyAndDropsTheDependencyName(): void {
		$this->assertSame(['proxy' => 'http://proxy.test:3128', 'timeout' => 5], $this->sentBy(method: 'putAsync'));
	}//end testPutAsyncCarriesTheProxyAndDropsTheDependencyName()

	/**
	 * deleteAsync: proxy merged in, dependency name stripped, no breaker.
	 *
	 * @return void
	 */
	public function testDeleteAsyncCarriesTheProxyAndDropsTheDependencyName(): void {
		$this->assertSame(['proxy' => 'http://proxy.test:3128', 'timeout' => 5], $this->sentBy(method: 'deleteAsync'));
	}//end testDeleteAsyncCarriesTheProxyAndDropsTheDependencyName()

	/**
	 * optionsAsync: proxy merged in, dependency name stripped, no breaker.
	 *
	 * @return void
	 */
	public function testOptionsAsyncCarriesTheProxyAndDropsTheDependencyName(): void {
		$this->assertSame(['proxy' => 'http://proxy.test:3128', 'timeout' => 5], $this->sentBy(method: 'optionsAsync'));
	}//end testOptionsAsyncCarriesTheProxyAndDropsTheDependencyName()

	/**
	 * A caller's own proxy option wins over the administered one on an async call.
	 *
	 * @return void
	 */
	public function testACallersOwnProxyWinsOnAnAsyncCall(): void {
		$sent  = null;
		$inner = $this->createMock(IClient::class);
		$inner->method('postAsync')->willReturnCallback(
			function (string $uri, array $options) use (&$sent): IPromise {
				$sent = $options;
				return $this->createMock(IPromise::class);
			}
		);
		$client = new OutboundHttpClient(inner: $inner, proxy: $this->proxy());

		$client->postAsync(uri: self::URI, options: ['proxy' => '']);

		$this->assertSame(['proxy' => ''], $sent);
	}//end testACallersOwnProxyWinsOnAnAsyncCall()

	/**
	 * head() goes through the breaker under the named dependency, and the
	 * transport gets the proxy without the dependency name.
	 *
	 * @return void
	 */
	public function testHeadGoesThroughTheBreakerUnderTheNamedDependency(): void {
		$response = $this->createMock(IResponse::class);
		$sent     = null;
		$inner    = $this->createMock(IClient::class);
		$inner->expects($this->once())->method('head')->willReturnCallback(
			function (string $uri, array $options) use (&$sent, $response): IResponse {
				$sent = $options;
				return $response;
			}
		);
		$keys     = [];
		$breakers = $this->createMock(OutboundBreakerInterface::class);
		$breakers->expects($this->once())->method('send')->willReturnCallback(
			static function (string $dependency, callable $send) use (&$keys): IResponse {
				$keys[] = $dependency;
				return $send();
			}
		);
		$client = new OutboundHttpClient(inner: $inner, proxy: $this->proxy(), breakers: $breakers);

		$result = $client->head(uri: self::URI, options: [OutboundHttpClient::DEPENDENCY_OPTION => 'BRP']);

		$this->assertSame($response, $result);
		$this->assertSame(['BRP'], $keys);
		$this->assertSame(self::PROXY, $sent);
	}//end testHeadGoesThroughTheBreakerUnderTheNamedDependency()

	/**
	 * head() without a named dependency keys the breaker on the host.
	 *
	 * @return void
	 */
	public function testHeadWithoutANameKeysTheBreakerOnTheHost(): void {
		$inner = $this->createMock(IClient::class);
		$inner->method('head')->willReturn($this->createMock(IResponse::class));
		$keys     = [];
		$breakers = $this->createMock(OutboundBreakerInterface::class);
		$breakers->method('send')->willReturnCallback(
			static function (string $dependency, callable $send) use (&$keys): IResponse {
				$keys[] = $dependency;
				return $send();
			}
		);
		$client = new OutboundHttpClient(inner: $inner, proxy: $this->proxy(), breakers: $breakers);

		$client->head(uri: self::URI);

		$this->assertSame(['brp.example.test'], $keys);
	}//end testHeadWithoutANameKeysTheBreakerOnTheHost()
}//end class
