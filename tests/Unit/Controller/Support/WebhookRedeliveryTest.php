<?php

/**
 * Unit test for WebhookRedelivery and WebhookFailedDelivery.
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

use OCA\OpenRegister\Controller\Support\TasksPlatform;
use OCA\OpenRegister\Controller\Support\WebhookFailedDelivery;
use OCA\OpenRegister\Controller\Support\WebhookRedelivery;
use OCA\OpenRegister\Controller\Support\WebhooksControllerServices;
use OCA\OpenRegister\Controller\Support\WebhooksMappers;
use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Db\WebhookLog;
use OCA\OpenRegister\Db\WebhookLogMapperInterface;
use OCA\OpenRegister\Db\WebhookMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\WebhookDelivery;
use OCA\OpenRegister\Service\WebhookService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Fires a failed delivery again from its logged payload, and answers a delivery that failed.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\WebhookRedelivery::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\WebhookFailedDelivery::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\TasksPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\WebhooksControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\WebhooksMappers::class)]
#[UsesClass(\OCA\OpenRegister\Db\Webhook::class)]
#[UsesClass(\OCA\OpenRegister\Db\WebhookLog::class)]
class WebhookRedeliveryTest extends TestCase {
	/**
	 * @var WebhookService&MockObject The webhookService double.
	 */
	private WebhookService&MockObject $webhookService;

	/**
	 * @var WebhookLogMapperInterface&MockObject The webhookLogMapper double.
	 */
	private WebhookLogMapperInterface&MockObject $webhookLogMapper;

	/**
	 * @var array<int, WebhookDelivery> The deliveries the webhook service was asked for.
	 */
	private array $deliveries = [];

	protected function setUp(): void {
		$this->webhookService   = $this->createMock(WebhookService::class);
		$this->webhookLogMapper = $this->createMock(WebhookLogMapperInterface::class);
	}

	private function services(): WebhooksControllerServices {
		return new WebhooksControllerServices(
			new WebhooksMappers(
				$this->createMock(WebhookMapperInterface::class),
				$this->webhookLogMapper,
				$this->webhookService,
				$this->createMock(LoggerInterface::class)
			),
			new TasksPlatform()
		);
	}

	private function delivers(bool $success): void {
		$this->webhookService->method('deliverWebhook')->willReturnCallback(
			function (WebhookDelivery $delivery) use ($success): bool {
				$this->deliveries[] = $delivery;
				return $success;
			}
		);
	}

	private function log(?string $requestBody, ?string $payload, int $attempt = 1): WebhookLog {
		$log = new WebhookLog();
		$log->setEventClass('OCA\OpenRegister\Event\ObjectCreatedEvent');
		$log->setRequestBody($requestBody);
		$log->setPayload($payload);
		$log->setAttempt($attempt);
		return $log;
	}

	private function webhook(int $id): Webhook {
		$webhook = new Webhook();
		$webhook->setId($id);
		return $webhook;
	}

	public function testALogWithoutAPayloadIsNotRetried(): void {
		$this->webhookService->expects($this->never())->method('deliverWebhook');

		$answer = (new WebhookRedelivery($this->services()))->redeliver($this->log(null, null), $this->webhook(4));

		$this->assertSame(400, $answer->getStatus());
		$this->assertSame(['error' => 'No payload available for retry'], $answer->getData());
	}

	public function testARequestBodyThatIsNotJsonIsNotRetried(): void {
		$this->webhookService->expects($this->never())->method('deliverWebhook');

		$answer = (new WebhookRedelivery($this->services()))->redeliver($this->log('not json', '{"data":{"id":1}}'), $this->webhook(4));

		$this->assertSame(400, $answer->getStatus());
	}

	public function testTheLoggedRequestBodyIsDeliveredAsTheNextAttemptWithItsEventData(): void {
		$this->delivers(true);
		$webhook = $this->webhook(4);

		$answer = (new WebhookRedelivery($this->services()))->redeliver(
			$this->log('{"event":"created","data":{"id":7}}', '{"data":{"id":1}}', 2),
			$webhook
		);

		$this->assertSame(200, $answer->getStatus());
		$this->assertSame(['success' => true, 'message' => 'Webhook retry delivered successfully'], $answer->getData());
		$this->assertCount(1, $this->deliveries);
		$this->assertSame($webhook, $this->deliveries[0]->webhook);
		$this->assertSame(3, $this->deliveries[0]->attempt);
		$this->assertSame('OCA\OpenRegister\Event\ObjectCreatedEvent', $this->deliveries[0]->event->name);
		$this->assertSame(['id' => 7], $this->deliveries[0]->event->payload);
	}

	public function testTheStoredPayloadIsUsedWithoutARequestBodyAndSentWholeWithoutData(): void {
		$this->delivers(true);

		(new WebhookRedelivery($this->services()))->redeliver($this->log(null, '{"id":9,"title":"x"}'), $this->webhook(4));

		$this->assertSame(['id' => 9, 'title' => 'x'], $this->deliveries[0]->event->payload);
	}

	public function testAFailedRetryWithoutLogsAnswersTheGivenMessage(): void {
		$this->delivers(false);
		$this->webhookLogMapper->expects($this->once())->method('findByWebhook')->with(
			4,
			$this->callback(static fn (ListQuery $page): bool => $page->limit === 1 && $page->offset === 0)
		)->willReturn([]);

		$answer = (new WebhookRedelivery($this->services()))->redeliver($this->log(null, '{"id":9}'), $this->webhook(4));

		$this->assertSame(500, $answer->getStatus());
		$this->assertSame(['success' => false, 'message' => 'Webhook retry delivery failed'], $answer->getData());
	}

	public function testAFailedRetryAnswersWithTheLatestLogsErrorAndStatus(): void {
		$this->delivers(false);
		$latest = new WebhookLog();
		$latest->setErrorMessage('Connection refused');
		$latest->setStatusCode(503);
		$latest->setResponseBody('down');
		$this->webhookLogMapper->method('findByWebhook')->willReturn([$latest]);

		$answer = (new WebhookRedelivery($this->services()))->redeliver($this->log(null, '{"id":9}'), $this->webhook(4));

		$this->assertSame(500, $answer->getStatus());
		$this->assertSame(
			[
				'success'       => false,
				'message'       => 'Connection refused',
				'error_details' => ['status_code' => 503, 'response_body' => 'down'],
			],
			$answer->getData()
		);
	}

	public function testALatestLogWithoutErrorOrStatusKeepsTheMessage(): void {
		$this->webhookLogMapper->method('findByWebhook')->willReturn([new WebhookLog()]);

		$answer = (new WebhookFailedDelivery($this->services()))->response(4, 'Webhook test failed');

		$this->assertSame(['success' => false, 'message' => 'Webhook test failed'], $answer->getData());
	}
}
