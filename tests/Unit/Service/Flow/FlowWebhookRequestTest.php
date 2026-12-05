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
use PHPUnit\Framework\TestCase;

/**
 * The call a webhook run is about lives under one key, `context.request`, and a
 * flow reads an id from it the same way whether the run was triggered or started
 * by hand with the same context.
 *
 * @spec openspec/changes/flow-parity-mapping-and-webhooks/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-binds-the-incoming-request
 */
class FlowWebhookRequestTest extends TestCase {

	/**
	 * The id in the path, as a flow author writes it.
	 */
	private const ID_FROM_PATH = ['var' => 'context.request.segments.1'];

	public function testAnIdInThePathIsReadableFromTheBoundRequest(): void {
		$bound = FlowWebhookRequest::bind(method: 'post', path: '/orders/A%2D1042/', query: [], headers: [], body: ['status' => 'paid']);

		$this->assertSame(['orders', 'A-1042'], $bound['segments']);
		$this->assertSame('POST', $bound['method']);
		$this->assertSame(
			'A-1042',
			FlowExpression::evaluate(self::ID_FROM_PATH, FlowExpression::documentFor(item: [], options: new FlowExpressionDataOptions(context: ['request' => $bound])))
		);
	}//end testAnIdInThePathIsReadableFromTheBoundRequest()

	public function testAManualRunWithTheSameContextReadsTheSameId(): void {
		$triggered = ['request' => FlowWebhookRequest::bind(method: 'POST', path: 'orders/A-1042', query: [], headers: [], body: null)];
		// What a person passes to POST /api/flows/{id}/run as `context`, after a JSON round trip.
		$manual = json_decode((string)json_encode($triggered), true);

		$read = static fn (array $context): mixed => FlowExpression::evaluate(
			self::ID_FROM_PATH,
			FlowExpression::documentFor(item: [], options: new FlowExpressionDataOptions(context: $context))
		);

		$this->assertSame($read($triggered), $read($manual));
		$this->assertSame('A-1042', $read($manual));
	}//end testAManualRunWithTheSameContextReadsTheSameId()

	public function testTheBodyIsBoundDecoded(): void {
		$bound = FlowWebhookRequest::bind(method: 'POST', path: '', query: [], headers: [], body: ['order' => ['id' => 7]]);

		$this->assertSame([], $bound['segments']);
		$this->assertSame(7, $bound['body']['order']['id']);
	}//end testTheBodyIsBoundDecoded()

	public function testCredentialHeadersAreNeverBound(): void {
		$bound = FlowWebhookRequest::bind(
			method: 'POST',
			path: '',
			query: [],
			headers: ['Authorization' => 'Bearer x', 'cookie' => 'a=b', 'X-OpenRegister-Secret' => 's', 'x-openregister-signature' => 'sha256=00', 'X-Trace' => 't-1'],
			body: null
		);

		$this->assertSame(['x-trace' => 't-1'], $bound['headers']);
	}//end testCredentialHeadersAreNeverBound()
}//end class
