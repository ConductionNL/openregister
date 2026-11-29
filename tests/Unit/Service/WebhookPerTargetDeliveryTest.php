<?php

/**
 * Per-target webhook delivery tests.
 *
 * A webhook with `configuration.perTargetDelivery` is a delivery template: an
 * app queues one delivery to a URL it names (WebhookService::dispatchTo()),
 * the delivery job sends to that URL, a retry goes to the same URL, and an
 * event fan-out never sends to it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/webhook-delivers-to-a-named-target/specs/webhook-payload-mapping/spec.md#requirement-a-per-target-webhook-delivers-only-to-the-url-it-is-given-req-ptd-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\OpenRegister\BackgroundJob\WebhookDeliveryJob;
use OCA\OpenRegister\BackgroundJob\WebhookRetryJob;
use OCA\OpenRegister\Db\MappingMapper;
use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Db\WebhookLog;
use OCA\OpenRegister\Db\WebhookLogMapper;
use OCA\OpenRegister\Db\WebhookMapper;
use OCA\OpenRegister\Service\MappingService;
use OCA\OpenRegister\Service\WebhookDelivery;
use OCA\OpenRegister\BackgroundJob\Support\WebhookDeliveryStores;
use OCA\OpenRegister\Service\WebhookDispatchServices;
use OCA\OpenRegister\Service\WebhookEvent;
use OCA\OpenRegister\Service\WebhookService;
use OCA\OpenRegister\Service\WebhookStores;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Unit tests for deliveries to a URL the caller names.
 */
class WebhookPerTargetDeliveryTest extends TestCase {
	private const EVENT = 'opencatalogi.federation.broadcast';
	// A public address literal: the outbound guard resolves host names, and a test must not need DNS.
	private const PEER = 'https://93.184.216.34/apps/opencatalogi/api/directory';

	private WebhookMapper&MockObject $webhookMapper;
	private WebhookLogMapper&MockObject $webhookLogMapper;
	private IJobList&MockObject $jobList;
	private LoggerInterface&MockObject $logger;
	private WebhookService $service;

	protected function setUp(): void {
		parent::setUp();

		$this->webhookMapper = $this->createMock(WebhookMapper::class);
		$this->webhookLogMapper = $this->createMock(WebhookLogMapper::class);
		$this->jobList = $this->createMock(IJobList::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->service = new WebhookService(
			stores: new WebhookStores(
				webhookMapper: $this->webhookMapper,
				webhookLogMapper: $this->webhookLogMapper,
				mappingMapper: $this->createMock(MappingMapper::class),
				mappingService: $this->createMock(MappingService::class)
			),
			dispatch: new WebhookDispatchServices(jobList: $this->jobList),
			logger: $this->logger
		);
	}

	/**
	 * A stored webhook row, per target or not.
	 *
	 * @param bool $perTarget Whether the row is a per-target template.
	 *
	 * @return Webhook
	 */
	private function webhook(bool $perTarget): Webhook {
		$webhook = new Webhook();
		$webhook->setId(7);
		$webhook->setUrl('https://template.invalid/');
		$webhook->setEnabled(true);
		$webhook->setMaxRetries(5);
		$webhook->setEventsArray([self::EVENT]);
		$webhook->setConfigurationArray([Webhook::PER_TARGET_DELIVERY => $perTarget]);
		$webhook->resetUpdatedFields();
		return $webhook;
	}

	/**
	 * Run a job's protected run() method.
	 *
	 * @param object $job      The job.
	 * @param mixed  $argument The job argument.
	 *
	 * @return void
	 */
	private function runJob(object $job, mixed $argument): void {
		$method = (new \ReflectionClass($job))->getMethod('run');
		$method->setAccessible(true);
		$method->invoke($job, $argument);
	}

	public function testDispatchToQueuesOneDeliveryToTheNamedUrl(): void {
		$this->jobList->expects($this->once())
			->method('add')
			->with(
				$this->equalTo(WebhookDeliveryJob::class),
				$this->equalTo(
					[
						'webhook_id' => 7,
						'event_name' => self::EVENT,
						'payload' => ['directory' => 'https://me.example.org/'],
						'attempt' => 1,
						'target_url' => self::PEER,
					]
				)
			);

		$queued = $this->service->dispatchTo(
			webhook: $this->webhook(perTarget: true),
			event: new WebhookEvent(name: self::EVENT, payload: ['directory' => 'https://me.example.org/']),
			url: self::PEER
		);

		$this->assertTrue($queued);
	}

	public function testDispatchToRefusesAWebhookThatIsNotPerTarget(): void {
		$this->jobList->expects($this->never())->method('add');
		$this->expectException(InvalidArgumentException::class);

		$this->service->dispatchTo(
			webhook: $this->webhook(perTarget: false),
			event: new WebhookEvent(name: self::EVENT, payload: []),
			url: self::PEER
		);
	}

	public function testDispatchToRefusesAnInternalAddressBeforeQueueing(): void {
		$this->jobList->expects($this->never())->method('add');
		$this->expectException(RuntimeException::class);

		$this->service->dispatchTo(
			webhook: $this->webhook(perTarget: true),
			event: new WebhookEvent(name: self::EVENT, payload: []),
			url: 'http://169.254.169.254/latest/meta-data/'
		);
	}

	public function testARefusedEnqueueAnswersFalse(): void {
		$this->jobList->method('add')->willThrowException(new \Exception('argument too long'));
		$this->logger->expects($this->once())->method('error');

		$this->assertFalse(
			$this->service->dispatchTo(
				webhook: $this->webhook(perTarget: true),
				event: new WebhookEvent(name: self::EVENT, payload: []),
				url: self::PEER
			)
		);
	}

	public function testAnEventFanOutSkipsAPerTargetWebhook(): void {
		$this->webhookMapper->method('findForEvent')->willReturn([$this->webhook(perTarget: true)]);
		$this->jobList->expects($this->never())->method('add');

		$this->service->dispatchEvent(self::EVENT, ['k' => 'v']);
	}

	public function testTheRetargetedCopyNeverStoresTheTargetAsTheRowUrl(): void {
		$webhook = $this->webhook(perTarget: true);

		$copy = $webhook->forTarget(url: self::PEER);
		$copy->setTotalDeliveries(1);

		$this->assertSame(self::PEER, $copy->getUrl());
		$this->assertSame(7, $copy->getId());
		$this->assertSame('https://template.invalid/', $webhook->getUrl());
		$this->assertArrayNotHasKey('url', $copy->getUpdatedFields());
		$this->assertArrayHasKey('totalDeliveries', $copy->getUpdatedFields());
	}

	public function testTheDeliveryJobSendsToTheJobsTarget(): void {
		$mapper = $this->createMock(WebhookMapper::class);
		$mapper->method('find')->with(7)->willReturn($this->webhook(perTarget: true));
		$service = $this->createMock(WebhookService::class);
		$service->expects($this->once())
			->method('deliverWebhook')
			->with(
				$this->callback(
					fn (WebhookDelivery $delivery): bool => $delivery->webhook->getUrl() === self::PEER
						&& $delivery->event->name === self::EVENT
				)
			)
			->willReturn(true);

		$job = new WebhookDeliveryJob($this->createMock(ITimeFactory::class), $mapper, $service, $this->logger);
		$this->runJob(
			$job,
			['webhook_id' => 7, 'event_name' => self::EVENT, 'payload' => [], 'attempt' => 1, 'target_url' => self::PEER]
		);
	}

	public function testADeliveryWhoseTargetDoesNotMatchTheWebhookIsDropped(): void {
		$mapper = $this->createMock(WebhookMapper::class);
		$mapper->method('find')->willReturnOnConsecutiveCalls(
			$this->webhook(perTarget: false),
			$this->webhook(perTarget: true)
		);
		$service = $this->createMock(WebhookService::class);
		$service->expects($this->never())->method('deliverWebhook');
		$this->logger->expects($this->exactly(2))->method('warning');

		$job = new WebhookDeliveryJob($this->createMock(ITimeFactory::class), $mapper, $service, $this->logger);
		// A target on a webhook that is no longer per target.
		$this->runJob($job, ['webhook_id' => 7, 'event_name' => self::EVENT, 'payload' => [], 'target_url' => self::PEER]);
		// A per-target webhook queued without a target.
		$this->runJob($job, ['webhook_id' => 7, 'event_name' => self::EVENT, 'payload' => []]);
	}

	public function testARetryGoesToTheUrlTheFailedAttemptWentTo(): void {
		$log = new WebhookLog();
		$log->setId(3);
		$log->setWebhook(7);
		$log->setAttempt(1);
		$log->setEventClass(self::EVENT);
		$log->setPayloadArray(['directory' => 'https://me.example.org/']);
		$log->setUrl(self::PEER);

		$this->webhookLogMapper->method('findFailedForRetry')->willReturn([$log]);
		$this->webhookMapper->method('find')->with(7)->willReturn($this->webhook(perTarget: true));
		$service = $this->createMock(WebhookService::class);
		$service->expects($this->once())
			->method('deliverWebhook')
			->with(
				$this->callback(
					fn (WebhookDelivery $delivery): bool => $delivery->webhook->getUrl() === self::PEER
						&& $delivery->attempt === 2
				)
			)
			->willReturn(true);

		$job = new WebhookRetryJob(
			$this->createMock(ITimeFactory::class),
			new WebhookDeliveryStores($this->webhookMapper, $this->webhookLogMapper),
			$service,
			$this->logger
		);
		$this->runJob($job, null);
	}
}//end class
