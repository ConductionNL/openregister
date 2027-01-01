<?php

/**
 * Unit test for WebhookTestDelivery.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use GuzzleHttp\Exception\TransferException;
use OCA\OpenRegister\Controller\Support\TasksPlatform;
use OCA\OpenRegister\Controller\Support\WebhookTestDelivery;
use OCA\OpenRegister\Controller\Support\WebhooksControllerServices;
use OCA\OpenRegister\Controller\Support\WebhooksMappers;
use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Db\WebhookLogMapperInterface;
use OCA\OpenRegister\Db\WebhookMapperInterface;
use OCA\OpenRegister\Service\WebhookDelivery;
use OCA\OpenRegister\Service\WebhookService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Sending a test event to a webhook and answering how it went.
 */
#[CoversClass(WebhookTestDelivery::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\TasksPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\WebhooksControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\WebhooksMappers::class)]
#[UsesClass(\OCA\OpenRegister\Db\Webhook::class)]
final class WebhookTestDeliveryTest extends TestCase {

	/**
	 * The deliveries handed to the webhook service.
	 *
	 * @var array<int, WebhookDelivery>
	 */
	private array $delivered = [];

	/**
	 * The ids the webhook mapper was asked for.
	 *
	 * @var array<int, int>
	 */
	private array $found = [];

	private function testDelivery(bool $delivers): WebhookTestDelivery {
		$webhook = new Webhook();
		$webhook->setId(12);

		$mapper = $this->createMock(WebhookMapperInterface::class);
		$mapper->method('find')->willReturnCallback(function (int $id) use ($webhook): Webhook {
			$this->found[] = $id;
			return $webhook;
		});
		$service = $this->createMock(WebhookService::class);
		$service->method('deliverWebhook')->willReturnCallback(function (WebhookDelivery $delivery) use ($delivers): bool {
			$this->delivered[] = $delivery;
			return $delivers;
		});
		$logMapper = $this->createMock(WebhookLogMapperInterface::class);
		$logMapper->method('findByWebhook')->willReturn([]);

		$mappers = new WebhooksMappers($mapper, $logMapper, $service, $this->createMock(LoggerInterface::class));

		return new WebhookTestDelivery(new WebhooksControllerServices($mappers, new TasksPlatform()));
	}//end testDelivery()

	public function testATestEventIsSentOnceAsTheFirstAttempt(): void {
		$response = $this->testDelivery(true)->deliver(12);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['success' => true, 'message' => 'Test webhook delivered successfully'], $response->getData());
		$this->assertSame([12], $this->found);
		$this->assertCount(1, $this->delivered);
		$delivery = $this->delivered[0];
		$this->assertSame(12, $delivery->webhook->getId());
		$this->assertSame(1, $delivery->attempt);
		$this->assertSame('OCA\\OpenRegister\\Event\\TestEvent', $delivery->event->name);
		$this->assertTrue($delivery->event->payload['test']);
		$this->assertSame('This is a test webhook from OpenRegister', $delivery->event->payload['message']);
		$this->assertNotFalse(\DateTimeImmutable::createFromFormat(\DATE_ATOM, $delivery->event->payload['timestamp']));
	}

	public function testAFailedTestDeliveryAnswers500(): void {
		$response = $this->testDelivery(false)->deliver(12);

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['success' => false, 'message' => 'Test webhook delivery failed'], $response->getData());
	}

	public function testATransportErrorIsAnswered500WithItsMessage(): void {
		$response = $this->testDelivery(true)->failed(12, new TransferException('Could not resolve host'));

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['success' => false, 'message' => 'Test webhook delivery failed: Could not resolve host'], $response->getData());
		$this->assertSame([], $this->delivered);
	}
}//end class
