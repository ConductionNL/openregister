<?php

/**
 * HarvestHttpClient edges: the default sleeper, a capped Retry-After, an oversized body and a plain request error.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sync;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use OCA\OpenRegister\Service\Sync\HarvestHttpClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Sync\HarvestHttpClient::class)]
#[UsesClass(\OCA\OpenRegister\Service\Http\OutboundUrlGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Security\OutboundAddressGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Security\SafeFetchUrl::class)]
final class HarvestHttpClientEdgesTest extends TestCase {

	/**
	 * Invoke a private method.
	 *
	 * @param HarvestHttpClient $client The client
	 * @param string            $method The method
	 * @param array             $args   The arguments
	 *
	 * @return mixed
	 */
	private function call(HarvestHttpClient $client, string $method, array $args): mixed {
		return (new \ReflectionMethod(HarvestHttpClient::class, $method))->invokeArgs($client, $args);
	}//end call()

	/**
	 * Without a sleeper the client waits with sleep(); a zero wait returns at once.
	 *
	 * @return void
	 */
	public function testTheDefaultSleeperWaits(): void {
		$sleeper = (new \ReflectionProperty(HarvestHttpClient::class, 'sleeper'))->getValue(new HarvestHttpClient(new Client()));

		$started = microtime(true);
		$sleeper(0);

		$this->assertLessThan(1.0, (microtime(true) - $started));
	}//end testTheDefaultSleeperWaits()

	/**
	 * A numeric Retry-After is honoured up to the cap; a date falls back to the backoff.
	 *
	 * @return void
	 */
	public function testRetryAfterIsCapped(): void {
		$client = new HarvestHttpClient(new Client());

		$this->assertSame(7, $this->call($client, 'retryAfter', [new Response(429, ['Retry-After' => '7']), 1]));
		$this->assertSame(60, $this->call($client, 'retryAfter', [new Response(429, ['Retry-After' => '3600']), 1]));
		$this->assertSame(4, $this->call($client, 'retryAfter', [new Response(429, ['Retry-After' => 'Wed, 21 Oct 2026 07:28:00 GMT']), 2]));
	}//end testRetryAfterIsCapped()

	/**
	 * A body larger than the cap is refused even without a Content-Length.
	 *
	 * @return void
	 */
	public function testAnOversizedBodyIsRefused(): void {
		$body = $this->createMock(StreamInterface::class);
		$body->method('getSize')->willReturn(HarvestHttpClient::MAX_BODY_BYTES + 1);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Harvest response body exceeds ' . HarvestHttpClient::MAX_BODY_BYTES . ' bytes');
		$this->call(new HarvestHttpClient(new Client()), 'capped', [new Response(200, [], $body)]);
	}//end testAnOversizedBodyIsRefused()

	/**
	 * A request error that wraps no refusal is rethrown as it is.
	 *
	 * @return void
	 */
	public function testAPlainRequestErrorIsRethrown(): void {
		$error   = new RequestException('bad gateway', new Request('GET', 'https://example.org/feed'));
		$handler = new MockHandler([$error]);
		$client  = new HarvestHttpClient(new Client(['handler' => HandlerStack::create($handler)]));

		try {
			$this->call($client, 'attempt', [['method' => 'GET', 'url' => 'https://example.org/feed', 'headers' => []], 1]);
			$this->fail('The request error was swallowed.');
		} catch (RequestException $e) {
			$this->assertSame($error, $e);
		}
	}//end testAPlainRequestErrorIsRethrown()
}//end class
