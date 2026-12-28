<?php

/**
 * The delivery key and run context of a queued webhook call.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers and mock builders use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\FlowWebhookQueueing;
use OCA\OpenRegister\Service\Flow\FlowWebhookRequest;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Drives the private static helpers; FlowWebhookControllerTest covers the queueing through the route.
 */
class FlowWebhookQueueingHelpersTest extends TestCase {

	/**
	 * A delivery key is scoped to its address: the same id at another address is another key.
	 *
	 * @return void
	 */
	public function testADeliveryKeyIsScopedToTheAddress(): void {
		$key = new ReflectionMethod(FlowWebhookQueueing::class, 'deliveryKey');

		$this->assertSame(md5('tok-a|evt-1'), $key->invoke(null, 'tok-a', 'evt-1'));
		$this->assertNotSame($key->invoke(null, 'tok-a', 'evt-1'), $key->invoke(null, 'tok-b', 'evt-1'));
	}//end testADeliveryKeyIsScopedToTheAddress()

	/**
	 * The run context carries the body, the bound request, the node and the delivery id.
	 *
	 * @return void
	 */
	public function testTheRunContextCarriesTheBodyRequestNodeAndDelivery(): void {
		$context = (new ReflectionMethod(FlowWebhookQueueing::class, 'runContext'))->invoke(
			null,
			['flow' => 'flow-1', 'node' => 'node-1'],
			['payload' => ['title' => 'Hello'], 'request' => ['path' => '/x'], 'delivery' => 'evt-1']
		);

		$this->assertSame(
			[
				'payload' => ['title' => 'Hello'],
				FlowWebhookRequest::KEY => ['path' => '/x'],
				'webhook' => ['nodeId' => 'node-1', 'deliveryId' => 'evt-1'],
			],
			$context
		);
	}//end testTheRunContextCarriesTheBodyRequestNodeAndDelivery()
}//end class
