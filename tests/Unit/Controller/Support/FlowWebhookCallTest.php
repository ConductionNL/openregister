<?php

/**
 * Unit tests for FlowWebhookCall.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\FlowWebhookCall;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * One webhook call keeps its token, path, body and headers as given.
 *
 *
 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\FlowWebhookCall::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\WebhookTriggerOptions::class)]
final class FlowWebhookCallTest extends TestCase {

	/**
	 * Each part reads back unchanged, a body that is not an array included.
	 *
	 * @return void
	 */
	public function testThePartsReadBackAsGiven(): void {
		$call = new FlowWebhookCall(token: 'tok-1', path: 'orders/7', input: ['id' => 7], headers: ['x-delivery' => 'd-1']);

		$this->assertSame('tok-1', $call->token);
		$this->assertSame('orders/7', $call->path);
		$this->assertSame(['id' => 7], $call->input);
		$this->assertSame(['x-delivery' => 'd-1'], $call->headers);
		$this->assertSame('plain', (new FlowWebhookCall(token: 't', path: '', input: 'plain', headers: []))->input);
	}//end testThePartsReadBackAsGiven()
	/**
	 * The delivery id is read from the header the config names, or from the body path it names.
	 *
	 * @return void
	 */
	public function testTheDeliveryIdIsReadWhereTheConfigSays(): void {
		$call = new FlowWebhookCall(token: 't', path: '', input: ['event' => ['id' => 'body-9']], headers: ['x-github-delivery' => ' gh-1 ']);

		$this->assertSame('gh-1', $call->deliveryId(config: ['deliveryId' => ['header' => 'X-GitHub-Delivery']]));
		$this->assertSame('body-9', $call->deliveryId(config: ['deliveryId' => ['bodyPath' => 'event.id']]));
		$this->assertSame('', $call->deliveryId(config: ['deliveryId' => ['header' => 'X-Other']]));
	}//end testTheDeliveryIdIsReadWhereTheConfigSays()
}//end class
