<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowExpression;
use OCA\OpenRegister\Service\Flow\FlowExpressionDataOptions;
use OCA\OpenRegister\Service\Flow\FlowWebhookRequest;
use OCA\OpenRegister\Service\Flow\IncomingRequestParts;
use PHPUnit\Framework\TestCase;

/**
 * The call a webhook run is about lives under one key, `context.request`, and a
 * flow reads an id from it the same way whether the run was triggered or started
 * by hand with the same context.
 *
 * @spec openspec/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-binds-the-incoming-request
 */
class FlowWebhookRequestTest extends TestCase {

	/**
	 * The id in the path, as a flow author writes it.
	 */
	private const ID_FROM_PATH = ['var' => 'context.request.segments.1'];

	/**
	 * @spec openspec/specs/flow-webhook-delivery/spec.md#scenario-a-flow-looks-up-by-an-id-from-the-call
	 *
	 * @return void
	 */
	public function testAnIdInThePathIsReadableFromTheBoundRequest(): void {
		$bound = FlowWebhookRequest::bind(parts: self::parts(method: 'post'), path: '/orders/A%2D1042/', body: ['status' => 'paid']);

		$this->assertSame(['orders', 'A-1042'], $bound['segments']);
		$this->assertSame('POST', $bound['method']);
		$this->assertSame(
			'A-1042',
			(new FlowExpression())->evaluate(self::ID_FROM_PATH, (new FlowExpression())->documentFor(item: [], options: new FlowExpressionDataOptions(context: ['request' => $bound])))
		);
	}//end testAnIdInThePathIsReadableFromTheBoundRequest()

	/**
	 * @spec openspec/specs/flow-webhook-delivery/spec.md#scenario-a-flow-looks-up-by-an-id-from-the-call
	 *
	 * @return void
	 */
	public function testAManualRunWithTheSameContextReadsTheSameId(): void {
		$triggered = ['request' => FlowWebhookRequest::bind(parts: self::parts(), path: 'orders/A-1042', body: null)];
		// What a person passes to POST /api/flows/{id}/run as `context`, after a JSON round trip.
		$manual = json_decode((string)json_encode($triggered), true);

		$read = static fn (array $context): mixed => (new FlowExpression())->evaluate(
			self::ID_FROM_PATH,
			(new FlowExpression())->documentFor(item: [], options: new FlowExpressionDataOptions(context: $context))
		);

		$this->assertSame($read($triggered), $read($manual));
		$this->assertSame('A-1042', $read($manual));
	}//end testAManualRunWithTheSameContextReadsTheSameId()

	public function testTheBodyIsBoundDecoded(): void {
		$bound = FlowWebhookRequest::bind(parts: self::parts(), path: '', body: ['order' => ['id' => 7]]);

		$this->assertSame([], $bound['segments']);
		$this->assertSame(7, $bound['body']['order']['id']);
	}//end testTheBodyIsBoundDecoded()

	public function testCredentialHeadersAreNeverBound(): void {
		$bound = FlowWebhookRequest::bind(
			parts: self::parts(
				headers: ['Authorization' => 'Bearer x', 'cookie' => 'a=b', 'X-OpenRegister-Secret' => 's', 'x-openregister-signature' => 'sha256=00', 'X-Trace' => 't-1']
			),
			path: '',
			body: null
		);

		$this->assertSame(['x-trace' => 't-1'], $bound['headers']);
	}//end testCredentialHeadersAreNeverBound()

	public function testTheQueryIsBoundAsGivenAndTheHeadersSortedByName(): void {
		$bound = FlowWebhookRequest::bind(
			parts: self::parts(method: 'put', query: ['page' => '2', 'tag' => ['a', 'b']], headers: ['X-Zeta' => 'z', 'Accept' => 'application/json']),
			path: 'a%20b/c',
			body: null
		);

		$this->assertSame('PUT', $bound['method']);
		$this->assertSame('a%20b/c', $bound['path']);
		$this->assertSame(['a b', 'c'], $bound['segments']);
		$this->assertSame(['page' => '2', 'tag' => ['a', 'b']], $bound['query']);
		$this->assertSame(['accept' => 'application/json', 'x-zeta' => 'z'], $bound['headers']);
		$this->assertSame(['method', 'path', 'segments', 'query', 'headers', 'body'], array_keys($bound));
	}//end testTheQueryIsBoundAsGivenAndTheHeadersSortedByName()

	/**
	 * The parts of a call, without reading the superglobals.
	 *
	 * @param string                $method  The HTTP method as the server reports it.
	 * @param array<string, mixed>  $query   The query parameters.
	 * @param array<string, string> $headers The headers.
	 *
	 * @return IncomingRequestParts
	 */
	private static function parts(string $method='POST', array $query=[], array $headers=[]): IncomingRequestParts {
		return new class ($method, $query, $headers) extends IncomingRequestParts {

			/**
			 * Constructor.
			 *
			 * @param string                $method  The method.
			 * @param array<string, mixed>  $query   The query parameters.
			 * @param array<string, string> $headers The headers.
			 */
			public function __construct(
				private readonly string $method,
				private readonly array $query,
				private readonly array $headers,
			) {
			}//end __construct()

			public function headers(): array {
				return $this->headers;
			}//end headers()

			public function query(): array {
				return $this->query;
			}//end query()

			public function httpMethod(): string {
				return $this->method;
			}//end httpMethod()
		};
	}//end parts()
}//end class
