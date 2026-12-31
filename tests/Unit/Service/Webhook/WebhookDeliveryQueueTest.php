<?php

/**
 * Unit tests for WebhookDeliveryQueue.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Webhook
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-webhook-delivery-must-support-async-processing-via-background-jobs
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Webhook;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\BackgroundJob\WebhookDeliveryJob;
use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Service\Webhook\WebhookDeliveryQueue;
use OCA\OpenRegister\Service\WebhookEvent;
use OCP\BackgroundJob\IJobList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Each webhook the broadcast does not skip gets one first-attempt job; a refused job is logged and the rest go on.
 */
#[CoversClass(WebhookDeliveryQueue::class)]
#[UsesClass(WebhookEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\Webhook::class)]
final class WebhookDeliveryQueueTest extends TestCase {

	/**
	 * The job list.
	 *
	 * @var IJobList&MockObject
	 */
	private IJobList&MockObject $jobList;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Fresh doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->jobList = $this->createMock(IJobList::class);
		$this->logger  = $this->createMock(LoggerInterface::class);
	}

	/**
	 * A webhook with an id.
	 *
	 * @param int $id The id.
	 *
	 * @return Webhook
	 */
	private static function webhook(int $id): Webhook {
		$webhook = new Webhook();
		$webhook->setId($id);

		return $webhook;
	}

	/**
	 * Skipped webhooks get no job; the others get attempt 1 with the event.
	 *
	 * @return void
	 */
	public function testEveryWebhookNotSkippedGetsItsFirstAttemptJob(): void {
		$event  = new WebhookEvent(name: 'ObjectCreatedEvent', payload: ['id' => 'o1']);
		$queued = [];
		$this->jobList->method('add')->willReturnCallback(
			static function (string $job, array $arguments) use (&$queued): void {
				$queued[] = [$job, $arguments];
			}
		);

		$count = (new WebhookDeliveryQueue(jobList: $this->jobList, logger: $this->logger))->queueDeliveries(
			webhooks: [self::webhook(1), self::webhook(2), self::webhook(3)],
			event: $event,
			skips: static fn (Webhook $webhook): bool => $webhook->getId() === 2
		);

		$this->assertSame(2, $count);
		$this->assertSame(
			[
				[WebhookDeliveryJob::class, ['webhook_id' => 1, 'event_name' => 'ObjectCreatedEvent', 'payload' => ['id' => 'o1'], 'attempt' => 1]],
				[WebhookDeliveryJob::class, ['webhook_id' => 3, 'event_name' => 'ObjectCreatedEvent', 'payload' => ['id' => 'o1'], 'attempt' => 1]],
			],
			$queued
		);
	}

	/**
	 * A refused job is logged with the payload length, is not counted, and the next webhook is still queued.
	 *
	 * @return void
	 */
	public function testARefusedJobIsLoggedAndTheRestGoOn(): void {
		$this->jobList->expects($this->exactly(2))->method('add')->willReturnCallback(
			static function (string $job, array $arguments): void {
				if ($arguments['webhook_id'] === 1) {
					throw new RuntimeException('argument too long');
				}
			}
		);
		$this->logger->expects($this->once())->method('error')->with(
			'[WebhookService] A webhook delivery could not be enqueued and was not sent',
			$this->callback(
				static fn (array $context): bool => $context['webhook_id'] === 1
					&& $context['payload_length'] === strlen('{"id":"o1"}')
					&& $context['error'] === 'argument too long'
			)
		);

		$count = (new WebhookDeliveryQueue(jobList: $this->jobList, logger: $this->logger))->queueDeliveries(
			webhooks: [self::webhook(1), self::webhook(2)],
			event: new WebhookEvent(name: 'ObjectCreatedEvent', payload: ['id' => 'o1']),
			skips: static fn (): bool => false
		);

		$this->assertSame(1, $count);
	}

	/**
	 * A refused per-target job says so in its log line, and queueing it answers false.
	 *
	 * @return void
	 */
	public function testARefusedPerTargetJobAnswersFalse(): void {
		$this->jobList->method('add')->willThrowException(new RuntimeException('refused'));
		$this->logger->expects($this->once())->method('error')->with(
			'[WebhookService] A per-target webhook delivery could not be enqueued and was not sent',
			$this->callback(static fn (array $context): bool => isset($context['payload_length']) === false)
		);

		$queue                   = new WebhookDeliveryQueue(jobList: $this->jobList, logger: $this->logger);
		$arguments               = $queue->deliveryJobArguments(webhook: self::webhook(4), event: new WebhookEvent(name: 'E', payload: []));
		$arguments['target_url'] = 'https://peer.example.com/in';

		$this->assertFalse($queue->queueDeliveryJob(arguments: $arguments));
	}
}
