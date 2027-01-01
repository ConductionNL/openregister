<?php

/**
 * Tests for WebhookRequestSender: the guarded, pinned request of one webhook delivery.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Service\Webhook
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Webhook;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Psr7\Request as GuzzleRequest;
use GuzzleHttp\Psr7\Response as GuzzleResponse;
use GuzzleHttp\Psr7\Uri;
use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Service\Http\OutboundUrlGuard;
use OCA\OpenRegister\Service\Security\OutboundAddressGuard;
use OCA\OpenRegister\Service\Webhook\WebhookRequestSender;
use OCA\OpenRegister\Service\WebhookDelivery;
use OCA\OpenRegister\Service\WebhookEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\Webhook\WebhookRequestSender::class)]
#[UsesClass(\OCA\OpenRegister\Db\Webhook::class)]
#[UsesClass(\OCA\OpenRegister\Service\Http\OutboundUrlGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\WebhookDelivery::class)]
#[UsesClass(\OCA\OpenRegister\Service\WebhookEvent::class)]
final class WebhookRequestSenderTest extends TestCase {

	/**
	 * The method, URI and options the client was called with.
	 *
	 * @var array<string, mixed>
	 */
	private array $seen = [];

	private function sender(string $body = 'ok', int $status = 200): WebhookRequestSender {
		$client = $this->createMock(GuzzleClient::class);
		$client->method('request')->willReturnCallback(
			function (string $method, $uri, array $options) use ($body, $status): GuzzleResponse {
				$this->seen = ['method' => $method, 'uri' => (string)$uri, 'options' => $options];
				return new GuzzleResponse($status, [], $body);
			}
		);

		// Any name resolves to one public address, so pinning has something to pin.
		$addresses = new class extends OutboundAddressGuard {
			protected function resolve(string $host): array {
				return ['93.184.215.14'];
			}
		};

		return new WebhookRequestSender(
			client: $client,
			guard: new OutboundUrlGuard(addresses: $addresses, label: 'Webhook target URL'),
			capBody: static fn (string $text): string => substr($text, 0, 4)
		);
	}//end sender()

	private function delivery(string $url = 'https://hooks.example.org/in', string $method = 'POST'): WebhookDelivery {
		$webhook = new Webhook();
		$webhook->setUrl($url);
		$webhook->setMethod($method);
		$webhook->setTimeout(30);
		return new WebhookDelivery(webhook: $webhook, event: new WebhookEvent(name: 'Test\\Event', payload: []));
	}//end delivery()

	public function testSendPostsTheJsonPayloadAndCapsTheBody(): void {
		$result = $this->sender(body: 'abcdefgh', status: 201)->send(
			delivery: $this->delivery(),
			payload: ['id' => 5],
			allowPrivate: false
		);

		$this->assertSame(['status_code' => 201, 'body' => 'abcd'], $result, 'the body passes through the cap');
		$this->assertSame('POST', $this->seen['method']);
		$this->assertSame('https://hooks.example.org/in', $this->seen['uri']);
		$this->assertSame(['id' => 5], $this->seen['options']['json']);
		$this->assertArrayNotHasKey('query', $this->seen['options']);
	}//end testSendPostsTheJsonPayloadAndCapsTheBody()

	public function testGetSendsThePayloadAsQuery(): void {
		$this->sender()->send(delivery: $this->delivery(method: 'get'), payload: ['a' => 'b'], allowPrivate: false);

		$this->assertSame(['a' => 'b'], $this->seen['options']['query']);
		$this->assertArrayNotHasKey('json', $this->seen['options']);
		$this->assertSame('query', WebhookRequestSender::payloadOption(method: 'GET'));
		$this->assertSame('json', WebhookRequestSender::payloadOption(method: 'PUT'));
	}//end testGetSendsThePayloadAsQuery()

	public function testAGuardedHookIsPinnedAndFollowsNoRedirect(): void {
		$options = $this->sender()->options(delivery: $this->delivery(), payload: [], allowPrivate: false);

		$this->assertFalse($options['allow_redirects'], 'a redirect would leave the pinned address');
		if (defined('CURLOPT_RESOLVE') === true) {
			$this->assertSame(['hooks.example.org:443:93.184.215.14'], $options['curl'][CURLOPT_RESOLVE]);
		}
	}//end testAGuardedHookIsPinnedAndFollowsNoRedirect()

	public function testAPrivateTargetIsRefusedBeforeAnyRequest(): void {
		$sender = $this->sender();

		try {
			$sender->send(delivery: $this->delivery(url: 'http://10.0.0.5/hook'), payload: [], allowPrivate: false);
			$this->fail('a private target must be refused');
		} catch (RuntimeException $e) {
			$this->assertStringContainsString('Webhook target URL', $e->getMessage());
		}

		$this->assertSame([], $this->seen, 'no request was sent');
	}//end testAPrivateTargetIsRefusedBeforeAnyRequest()

	public function testAPrivateOptInFollowsRedirectsAndChecksEachHop(): void {
		$options = $this->sender()->options(delivery: $this->delivery(url: 'http://10.0.0.5/hook'), payload: [], allowPrivate: true);

		$this->assertIsArray($options['allow_redirects']);
		$this->assertArrayNotHasKey('curl', $options, 'an opted-in hook is not pinned');

		$onRedirect = $options['allow_redirects']['on_redirect'];
		$onRedirect(new GuzzleRequest('GET', 'http://10.0.0.5/hook'), new GuzzleResponse(302), new Uri('http://10.0.0.6/next'));
		$this->expectException(RuntimeException::class);
		$onRedirect(new GuzzleRequest('GET', 'http://10.0.0.5/hook'), new GuzzleResponse(302), new Uri('ftp://10.0.0.6/next'));
	}//end testAPrivateOptInFollowsRedirectsAndChecksEachHop()
}//end class
