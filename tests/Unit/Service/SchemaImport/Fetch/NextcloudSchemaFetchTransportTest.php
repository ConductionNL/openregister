<?php

/**
 * NextcloudSchemaFetchTransport: one GET through Nextcloud's HTTP client, headers lower-cased and the body read to one byte past the cap.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Fetch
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

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Fetch;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchRequest;
use OCA\OpenRegister\Service\SchemaImport\Fetch\NextcloudSchemaFetchTransport;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
 */
class NextcloudSchemaFetchTransportTest extends TestCase {

	/**
	 * The options the client was called with.
	 *
	 * @var array<string, mixed>
	 */
	private array $options = [];

	/**
	 * The URL the client was called with.
	 *
	 * @var string
	 */
	private string $url = '';

	private function transport(mixed $body, array $headers = [], int $status = 200): NextcloudSchemaFetchTransport {
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn($status);
		$response->method('getHeaders')->willReturn($headers);
		$response->method('getBody')->willReturn($body);

		$client = $this->createMock(IClient::class);
		$client->method('get')->willReturnCallback(function (string $uri, array $options) use ($response): IResponse {
			$this->url = $uri;
			$this->options = $options;
			return $response;
		});
		$service = $this->createMock(IClientService::class);
		$service->method('newClient')->willReturn($client);

		return new NextcloudSchemaFetchTransport(clientService: $service);
	}

	private function request(int $maxBytes = 1000): FetchRequest {
		return new FetchRequest(
			record: ['url' => 'https://example.org/schema.json', 'headers' => ['Accept' => 'application/json'], 'maxBytes' => $maxBytes]
		);
	}

	private function stream(string $content) {
		$handle = fopen('php://memory', 'r+');
		fwrite($handle, $content);
		rewind($handle);
		return $handle;
	}

	public function testSendsOneGetThatNeverFollowsRedirectsOrThrowsOnErrors(): void {
		$this->transport(body: '{}')->send($this->request());

		$this->assertSame('https://example.org/schema.json', $this->url);
		$this->assertSame(['Accept' => 'application/json'], $this->options['headers']);
		$this->assertFalse($this->options['allow_redirects']);
		$this->assertFalse($this->options['http_errors']);
		$this->assertTrue($this->options['stream']);
		$this->assertSame(10, $this->options['connect_timeout']);
		$this->assertSame(30, $this->options['timeout']);
	}

	public function testReturnsTheStatusLowerCasedJoinedHeadersAndTheBody(): void {
		$response = $this->transport(
			body: '{"a":1}',
			headers: ['Content-Type' => ['application/json'], 'X-Multi' => ['a', 'b']],
			status: 302
		)->send($this->request());

		$this->assertSame(302, $response->status);
		$this->assertSame(['content-type' => 'application/json', 'x-multi' => 'a, b'], $response->headers);
		$this->assertSame('{"a":1}', $response->body);
	}

	public function testAStringBodyIsCutOneBytePastTheCap(): void {
		$response = $this->transport(body: str_repeat('x', 50))->send($this->request(maxBytes: 10));

		$this->assertSame(str_repeat('x', 11), $response->body);
	}

	public function testAStreamedBodyIsReadWholeWhenItFits(): void {
		$response = $this->transport(body: $this->stream('{"title":"Meeting"}'))->send($this->request());

		$this->assertSame('{"title":"Meeting"}', $response->body);
	}

	public function testAStreamedBodyIsCutOneBytePastTheCap(): void {
		$response = $this->transport(body: $this->stream(str_repeat('y', 200000)))->send($this->request(maxBytes: 70000));

		$this->assertSame(70001, strlen($response->body));
	}

	public function testAClientFailureBecomesATransportFailure(): void {
		$client = $this->createMock(IClient::class);
		$client->method('get')->willThrowException(new \Exception('connection refused'));
		$service = $this->createMock(IClientService::class);
		$service->method('newClient')->willReturn($client);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Transport failure: connection refused');

		(new NextcloudSchemaFetchTransport(clientService: $service))->send($this->request());
	}
}
