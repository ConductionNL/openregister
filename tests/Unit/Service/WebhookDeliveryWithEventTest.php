<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Service\WebhookDelivery;
use OCA\OpenRegister\Service\WebhookEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * WebhookDelivery::withEvent swaps the event and keeps every other part of the delivery.
 */
#[CoversClass(\OCA\OpenRegister\Service\WebhookDelivery::class)]
#[UsesClass(\OCA\OpenRegister\Service\WebhookEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\Webhook::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\Webhook::class)]
class WebhookDeliveryWithEventTest extends TestCase {
	public function testWithEventKeepsWebhookAttemptAndTimeoutCap(): void {
		$webhook  = new Webhook();
		$original = new WebhookDelivery(
			webhook: $webhook,
			event: new WebhookEvent(name: 'object.created', payload: ['a' => 1]),
			attempt: 3,
			timeoutCapSeconds: 5
		);
		$narrowed = new WebhookEvent(name: 'object.created', payload: ['b' => 2]);

		$result = $original->withEvent(event: $narrowed);

		self::assertNotSame($original, $result);
		self::assertSame($narrowed, $result->event);
		self::assertSame($webhook, $result->webhook);
		self::assertSame(3, $result->attempt);
		self::assertSame(5, $result->timeoutCapSeconds);
		self::assertSame(['a' => 1], $original->event->payload, 'the original delivery is not changed');
	}//end testWithEventKeepsWebhookAttemptAndTimeoutCap()
}//end class
