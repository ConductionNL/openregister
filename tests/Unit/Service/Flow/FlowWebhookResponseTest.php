<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Service\Flow\FlowWebhookResponse;
use PHPUnit\Framework\TestCase;

/**
 * A response-declaring webhook flow must run synchronously, and its declaration
 * is checked when the flow is saved.
 *
 * @spec openspec/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-returns-a-result
 */
class FlowWebhookResponseTest extends TestCase {

	/**
	 * A flow with one webhook trigger.
	 *
	 * @param string               $mode   Its execution mode.
	 * @param array<string, mixed> $config The trigger's config.
	 *
	 * @return Flow
	 */
	private static function flow(string $mode, array $config): Flow {
		$flow = new Flow();
		$flow->setExecutionMode($mode);
		$flow->setNodes([['id' => 'hook', 'type' => 'openregister.trigger-webhook', 'config' => $config]]);

		return $flow;
	}//end flow()

	public function testAnAsynchronousFlowDeclaringAResponseIsRefusedNamingTheConflict(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('"hook" declares a response, but the flow runs asynchronously');

		FlowWebhookResponse::refuseOnAsync(flow: self::flow(mode: Flow::MODE_ASYNC, config: ['response' => ['status' => 200]]));
	}//end testAnAsynchronousFlowDeclaringAResponseIsRefusedNamingTheConflict()

	public function testASynchronousFlowMayDeclareOne(): void {
		FlowWebhookResponse::refuseOnAsync(flow: self::flow(mode: Flow::MODE_SYNC, config: ['response' => ['status' => 200]]));
		FlowWebhookResponse::refuseOnAsync(flow: self::flow(mode: Flow::MODE_ASYNC, config: []));

		$this->addToAssertionCount(1);
	}//end testASynchronousFlowMayDeclareOne()

	public function testAReservedHeaderIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('"Set-Cookie"');

		FlowWebhookResponse::check(response: ['headers' => ['Set-Cookie' => 'a=b']]);
	}//end testAReservedHeaderIsRefused()

	public function testAHeaderNameWithATrailingNewlineIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('must be an object of header names to text values');

		FlowWebhookResponse::check(response: ['headers' => ["X-Case\n" => 'zaak-1']]);
	}//end testAHeaderNameWithATrailingNewlineIsRefused()

	public function testAStatusOutsideTheRangeIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);

		FlowWebhookResponse::check(response: ['status' => 102]);
	}//end testAStatusOutsideTheRangeIsRefused()
}//end class
