<?php

/**
 * ExternalSchemaFetcher: the address guard on every hop, the timeout and the size ceiling.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use InvalidArgumentException;
use OCA\OpenRegister\Service\Object\ExternalSchemaFetcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The client is Guzzle over a MockHandler, so redirects run through the real redirect middleware;
 * the address guard is the real one, on IP literals so no DNS is needed.
 *
 * @spec openspec/specs/object-validation/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\ExternalSchemaFetcher::class)]
#[UsesClass(\OCA\OpenRegister\Service\Security\SafeFetchUrl::class)]
#[UsesClass(\OCA\OpenRegister\Service\Security\OutboundAddressGuard::class)]
class ExternalSchemaFetcherTest extends TestCase {

	private const PUBLIC_URL = 'http://93.184.215.14/schemas/person.json';

	/**
	 * The requests the client sent.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $history = [];

	/**
	 * A fetcher whose client answers from the given queue.
	 *
	 * @param array<int, Response> $queue The answers.
	 *
	 * @return ExternalSchemaFetcher
	 */
	private function fetcher(array $queue): ExternalSchemaFetcher {
		$this->history = [];
		$stack         = HandlerStack::create(new MockHandler($queue));
		$stack->push(Middleware::history($this->history));

		return new ExternalSchemaFetcher(client: new Client(['handler' => $stack]));
	}

	public function testPublicUrlReturnsTheBody(): void {
		$fetcher = $this->fetcher([new Response(200, [], '{"type":"object"}')]);

		$this->assertSame('{"type":"object"}', $fetcher->fetch(self::PUBLIC_URL));
		$this->assertCount(1, $this->history);
	}

	public function testRequestCarriesATimeout(): void {
		$fetcher = $this->fetcher([new Response(200, [], '{}')]);

		$fetcher->fetch(self::PUBLIC_URL);

		$this->assertSame(ExternalSchemaFetcher::TIMEOUT, $this->history[0]['options']['timeout']);
		$this->assertSame(ExternalSchemaFetcher::CONNECT_TIMEOUT, $this->history[0]['options']['connect_timeout']);
	}

	public function testPrivateAddressIsRefusedBeforeAnyRequest(): void {
		$fetcher = $this->fetcher([new Response(200, [], '{}')]);

		try {
			$fetcher->fetch('http://127.0.0.1/schemas/person.json');
			$this->fail('A loopback address must be refused.');
		} catch (InvalidArgumentException $refusal) {
			$this->assertStringContainsString('non-public', $refusal->getMessage());
		}

		$this->assertCount(0, $this->history);
	}

	public function testRfc1918AddressIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);

		$this->fetcher([new Response(200, [], '{}')])->fetch('http://10.1.2.3/schema.json');
	}

	public function testNonHttpSchemeIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);

		$this->fetcher([new Response(200, [], '{}')])->fetch('file:///etc/passwd');
	}

	public function testRedirectToPrivateAddressIsRefused(): void {
		$fetcher = $this->fetcher(
			[
				new Response(302, ['Location' => 'http://169.254.169.254/latest/meta-data/']),
				new Response(200, [], 'secret'),
			]
		);

		try {
			$fetcher->fetch(self::PUBLIC_URL);
			$this->fail('A redirect to a link-local address must be refused.');
		} catch (InvalidArgumentException $refusal) {
			$this->assertStringContainsString('non-public', $refusal->getMessage());
		}

		// Only the first hop was sent; the redirect target never was.
		$this->assertCount(1, $this->history);
	}

	public function testRedirectToPublicAddressIsFollowed(): void {
		$fetcher = $this->fetcher(
			[
				new Response(301, ['Location' => 'http://93.184.215.15/schemas/person.json']),
				new Response(200, [], '{"type":"string"}'),
			]
		);

		$this->assertSame('{"type":"string"}', $fetcher->fetch(self::PUBLIC_URL));
		$this->assertCount(2, $this->history);
	}

	public function testDeclaredLengthPastTheCeilingIsRefused(): void {
		$fetcher = $this->fetcher([new Response(200, ['Content-Length' => (string) (ExternalSchemaFetcher::MAX_BYTES + 1)], '{}')]);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('larger than');

		$fetcher->fetch(self::PUBLIC_URL);
	}

	public function testBodyPastTheCeilingIsRefusedWhileReading(): void {
		$fetcher = $this->fetcher([new Response(200, [], str_repeat('a', (ExternalSchemaFetcher::MAX_BYTES + 1)))]);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('larger than');

		$fetcher->fetch(self::PUBLIC_URL);
	}
}
