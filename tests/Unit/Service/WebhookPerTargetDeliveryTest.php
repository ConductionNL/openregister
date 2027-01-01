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
 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-a-per-target-webhook-delivers-only-to-the-url-it-is-given-req-ptd-001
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

	/**
	 * The webhook mapper double.
	 *
	 * @var WebhookMapper&MockObject
	 */
	private WebhookMapper&MockObject $webhookMapper;

	/**
	 * The webhook log mapper double.
	 *
	 * @var WebhookLogMapper&MockObject
	 */
	private WebhookLogMapper&MockObject $webhookLogMapper;

	/**
	 * The job list double.
	 *
	 * @var IJobList&MockObject
	 */
	private IJobList&MockObject $jobList;

	/**
	 * The logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The service under test.
	 *
	 * @var WebhookService
	 */
	private WebhookService $service;

	/**
	 * Build the service over doubled stores and a doubled job list.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->webhookMapper    = $this->createMock(WebhookMapper::class);
		$this->webhookLogMapper = $this->createMock(WebhookLogMapper::class);
		$this->jobList          = $this->createMock(IJobList::class);
		$this->logger           = $this->createMock(LoggerInterface::class);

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
	}//end setUp()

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
		$webhook->setEventsArray(events: [self::EVENT]);
		$webhook->setConfigurationArray(configuration: [Webhook::PER_TARGET_DELIVERY => $perTarget]);
		$webhook->resetUpdatedFields();
		return $webhook;
	}//end webhook()

	/**
	 * Run a job's protected run() method.
	 *
	 * @param object $job      The job.
	 * @param mixed  $argument The job argument.
	 *
	 * @return void
	 */
	private function runJob(object $job, mixed $argument): void {
		$method = (new \ReflectionClass(objectOrClass: $job))->getMethod(name: 'run');
		$method->setAccessible(accessible: true);
		$method->invokeArgs(object: $job, args: [$argument]);
	}//end runJob()

	/**
	 * A delivery job for the jobs below, over a given mapper and service.
	 *
	 * @param WebhookMapper  $mapper  The webhook mapper.
	 * @param WebhookService $service The webhook service.
	 *
	 * @return WebhookDeliveryJob
	 */
	private function deliveryJob(WebhookMapper $mapper, WebhookService $service): WebhookDeliveryJob {
		return new WebhookDeliveryJob(
			runtime: new \OCA\OpenRegister\BackgroundJob\JobRuntime(
				time: $this->createMock(ITimeFactory::class),
				logger: $this->logger
			),
			services: new \OCA\OpenRegister\BackgroundJob\Support\WebhookDeliveryServices(
				webhookMapper: $mapper,
				webhookService: $service
			)
		);
	}//end deliveryJob()

	/**
	 * DispatchTo() queues one job carrying the named URL as its target.
	 *
	 * @return void
	 */
	public function testDispatchToQueuesOneDeliveryToTheNamedUrl(): void {
		$queuedArgument = null;
		$this->jobList->expects($this->once())
			->method('add')
			->willReturnCallback(
				function (string $job, array $argument) use (&$queuedArgument): void {
					$this->assertSame(WebhookDeliveryJob::class, $job);
					$queuedArgument = $argument;
				}
			);

		$queued = $this->service->dispatchTo(
			webhook: $this->webhook(perTarget: true),
			event: new WebhookEvent(name: self::EVENT, payload: ['directory' => 'https://me.example.org/']),
			url: self::PEER
		);

		$this->assertTrue($queued);
		$this->assertSame(
			[
				'webhook_id' => 7,
				'event_name' => self::EVENT,
				'payload'    => ['directory' => 'https://me.example.org/'],
				'attempt'    => 1,
				'target_url' => self::PEER,
			],
			$queuedArgument
		);
	}//end testDispatchToQueuesOneDeliveryToTheNamedUrl()

	/**
	 * DispatchTo() refuses a webhook without the per-target flag.
	 *
	 * @return void
	 */
	public function testDispatchToRefusesAWebhookThatIsNotPerTarget(): void {
		$this->jobList->expects($this->never())->method('add');
		$this->expectException(InvalidArgumentException::class);

		$this->service->dispatchTo(
			webhook: $this->webhook(perTarget: false),
			event: new WebhookEvent(name: self::EVENT, payload: []),
			url: self::PEER
		);
	}//end testDispatchToRefusesAWebhookThatIsNotPerTarget()

	/**
	 * DispatchTo() runs the outbound guard before anything is queued.
	 *
	 * @return void
	 */
	public function testDispatchToRefusesAnInternalAddressBeforeQueueing(): void {
		$this->jobList->expects($this->never())->method('add');
		$this->expectException(RuntimeException::class);

		$this->service->dispatchTo(
			webhook: $this->webhook(perTarget: true),
			event: new WebhookEvent(name: self::EVENT, payload: []),
			url: 'http://169.254.169.254/latest/meta-data/'
		);
	}//end testDispatchToRefusesAnInternalAddressBeforeQueueing()

	/**
	 * A job list that refuses the job answers false and logs it.
	 *
	 * @return void
	 */
	public function testARefusedEnqueueAnswersFalse(): void {
		$this->jobList->method('add')->willThrowException(new \Exception('argument too long'));
		$this->logger->expects($this->once())->method('error');

		$queued = $this->service->dispatchTo(
			webhook: $this->webhook(perTarget: true),
			event: new WebhookEvent(name: self::EVENT, payload: []),
			url: self::PEER
		);

		$this->assertFalse($queued);
	}//end testARefusedEnqueueAnswersFalse()

	/**
	 * Characterisation: the refusal log names the per-target delivery, its webhook,
	 * event and error, and carries no payload length.
	 *
	 * @return void
	 */
	public function testARefusedEnqueueLogsWhichDelivery(): void {
		$this->jobList->method('add')->willThrowException(new \Exception('argument too long'));
		$logged = [];
		$this->logger->method('error')->willReturnCallback(
			function (string $message, array $context) use (&$logged): void {
				$logged[] = [$message, $context];
			}
		);

		$this->service->dispatchTo(
			webhook: $this->webhook(perTarget: true),
			event: new WebhookEvent(name: self::EVENT, payload: ['a' => 1]),
			url: self::PEER
		);

		$this->assertCount(1, $logged);
		$this->assertSame('[WebhookService] A per-target webhook delivery could not be enqueued and was not sent', $logged[0][0]);
		$this->assertSame(['file', 'line', 'webhook_id', 'event', 'error'], array_keys($logged[0][1]));
		$this->assertSame(7, $logged[0][1]['webhook_id']);
		$this->assertSame(self::EVENT, $logged[0][1]['event']);
		$this->assertSame('argument too long', $logged[0][1]['error']);
	}//end testARefusedEnqueueLogsWhichDelivery()

	/**
	 * Characterisation: an administrator's per-target webhook with allowPrivateTargets
	 * may send to a private address; an owned one with the same setting may not.
	 *
	 * @return void
	 */
	public function testAllowPrivateTargetsHoldsOnlyForAnAdministratorsWebhook(): void {
		$admin = $this->webhook(perTarget: true);
		$admin->setConfigurationArray(configuration: [Webhook::PER_TARGET_DELIVERY => true, 'allowPrivateTargets' => true]);
		$this->jobList->expects($this->once())->method('add');

		$this->assertTrue(
			$this->service->dispatchTo(webhook: $admin, event: new WebhookEvent(name: self::EVENT, payload: []), url: 'http://10.0.0.5/hook')
		);

		$owned = $this->webhook(perTarget: true);
		$owned->setConfigurationArray(configuration: [Webhook::PER_TARGET_DELIVERY => true, 'allowPrivateTargets' => true]);
		$owned->setOwner('alice');
		$this->expectException(RuntimeException::class);
		$this->service->dispatchTo(webhook: $owned, event: new WebhookEvent(name: self::EVENT, payload: []), url: 'http://10.0.0.5/hook');
	}//end testAllowPrivateTargetsHoldsOnlyForAnAdministratorsWebhook()

	/**
	 * The event fan-out never queues a delivery for a per-target webhook.
	 *
	 * @return void
	 */
	public function testAnEventFanOutSkipsAPerTargetWebhook(): void {
		$this->webhookMapper->method('findForEvent')->willReturn([$this->webhook(perTarget: true)]);
		$this->jobList->expects($this->never())->method('add');

		$this->service->dispatchEvent(eventName: self::EVENT, payload: ['k' => 'v']);
	}//end testAnEventFanOutSkipsAPerTargetWebhook()

	/**
	 * The retargeted copy sends to the target but never writes it back to the row.
	 *
	 * @return void
	 */
	public function testTheRetargetedCopyNeverStoresTheTargetAsTheRowUrl(): void {
		$webhook = $this->webhook(perTarget: true);

		$copy = $webhook->forTarget(url: self::PEER);
		$copy->setTotalDeliveries(1);

		$this->assertSame(self::PEER, $copy->getUrl());
		$this->assertSame(7, $copy->getId());
		$this->assertSame('https://template.invalid/', $webhook->getUrl());
		$this->assertArrayNotHasKey('url', $copy->getUpdatedFields());
		$this->assertArrayHasKey('totalDeliveries', $copy->getUpdatedFields());
	}//end testTheRetargetedCopyNeverStoresTheTargetAsTheRowUrl()

	/**
	 * A payloadAsIs webhook sends the event payload itself, without the envelope.
	 *
	 * @return void
	 */
	public function testAPayloadAsIsWebhookSendsThePayloadUnwrapped(): void {
		$webhook = $this->webhook(perTarget: true);
		$webhook->setConfigurationArray(
			configuration: [Webhook::PER_TARGET_DELIVERY => true, Webhook::PAYLOAD_AS_IS => true]
		);
		$payload = ['directory' => 'https://me.example.org/', 'timestamp' => '2026-11-29T01:00:00+00:00', 'source' => 'opencatalogi'];

		$builder = (new \ReflectionMethod(objectOrMethod: $this->service, method: 'payloadBuilder'))->invoke($this->service);
		$body = $builder->build(
			delivery: new WebhookDelivery(webhook: $webhook, event: new WebhookEvent(name: self::EVENT, payload: $payload))
		);

		$this->assertSame($payload, $body);
		$this->assertFalse($this->webhook(perTarget: true)->sendsPayloadAsIs());
	}//end testAPayloadAsIsWebhookSendsThePayloadUnwrapped()

	/**
	 * The delivery job sends a per-target job to its target URL.
	 *
	 * @return void
	 */
	public function testTheDeliveryJobSendsToTheJobsTarget(): void {
		$mapper = $this->createMock(WebhookMapper::class);
		$mapper->method('find')->willReturn($this->webhook(perTarget: true));
		$sent    = [];
		$service = $this->createMock(WebhookService::class);
		$service->expects($this->once())
			->method('deliverWebhook')
			->willReturnCallback(
				function (WebhookDelivery $delivery) use (&$sent): bool {
					$sent[] = [$delivery->webhook->getUrl(), $delivery->event->name];
					return true;
				}
			);

		$this->runJob(
			job: $this->deliveryJob(mapper: $mapper, service: $service),
			argument: ['webhook_id' => 7, 'event_name' => self::EVENT, 'payload' => [], 'attempt' => 1, 'target_url' => self::PEER]
		);

		$this->assertSame([[self::PEER, self::EVENT]], $sent);
	}//end testTheDeliveryJobSendsToTheJobsTarget()

	/**
	 * A target on a webhook that is no longer per target is dropped, not sent to the row URL.
	 *
	 * @return void
	 */
	public function testATargetOnAWebhookThatIsNotPerTargetIsDropped(): void {
		$mapper = $this->createMock(WebhookMapper::class);
		$mapper->method('find')->willReturn($this->webhook(perTarget: false));
		$service = $this->createMock(WebhookService::class);
		$service->expects($this->never())->method('deliverWebhook');
		$this->logger->expects($this->once())->method('warning');

		$this->runJob(
			job: $this->deliveryJob(mapper: $mapper, service: $service),
			argument: ['webhook_id' => 7, 'event_name' => self::EVENT, 'payload' => [], 'target_url' => self::PEER]
		);
	}//end testATargetOnAWebhookThatIsNotPerTargetIsDropped()

	/**
	 * A per-target webhook queued without a target is dropped, not sent to the row URL.
	 *
	 * @return void
	 */
	public function testAPerTargetJobWithoutATargetIsDropped(): void {
		$mapper = $this->createMock(WebhookMapper::class);
		$mapper->method('find')->willReturn($this->webhook(perTarget: true));
		$service = $this->createMock(WebhookService::class);
		$service->expects($this->never())->method('deliverWebhook');
		$this->logger->expects($this->once())->method('warning');

		$this->runJob(
			job: $this->deliveryJob(mapper: $mapper, service: $service),
			argument: ['webhook_id' => 7, 'event_name' => self::EVENT, 'payload' => []]
		);
	}//end testAPerTargetJobWithoutATargetIsDropped()

	/**
	 * A failed per-target delivery is retried to the URL of the failed attempt.
	 *
	 * @return void
	 */
	public function testARetryGoesToTheUrlTheFailedAttemptWentTo(): void {
		$log = new WebhookLog();
		$log->setId(3);
		$log->setWebhook(7);
		$log->setAttempt(1);
		$log->setEventClass(self::EVENT);
		$log->setPayloadArray(payload: ['directory' => 'https://me.example.org/']);
		$log->setUrl(self::PEER);

		$this->webhookLogMapper->method('findFailedForRetry')->willReturn([$log]);
		$this->webhookMapper->method('find')->willReturn($this->webhook(perTarget: true));
		$sent    = [];
		$service = $this->createMock(WebhookService::class);
		$service->expects($this->once())
			->method('deliverWebhook')
			->willReturnCallback(
				function (WebhookDelivery $delivery) use (&$sent): bool {
					$sent[] = [$delivery->webhook->getUrl(), $delivery->attempt];
					return true;
				}
			);

		$job = new WebhookRetryJob(
			runtime: new \OCA\OpenRegister\BackgroundJob\JobRuntime(
				time: $this->createMock(ITimeFactory::class),
				logger: $this->logger
			),
			services: new \OCA\OpenRegister\BackgroundJob\Support\WebhookRetryServices(
				stores: new WebhookDeliveryStores(webhookMapper: $this->webhookMapper, webhookLogMapper: $this->webhookLogMapper),
				webhookService: $service
			)
		);
		$this->runJob(job: $job, argument: null);

		$this->assertSame([[self::PEER, 2]], $sent);
	}//end testARetryGoesToTheUrlTheFailedAttemptWentTo()
}//end class
