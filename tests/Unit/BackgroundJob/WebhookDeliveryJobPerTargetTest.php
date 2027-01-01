<?php

/**
 * WebhookDeliveryJob and per-target webhooks: a queued delivery goes to its
 * own `target_url` only on a webhook that delivers per target; any mismatch is
 * dropped, never sent to the row's own URL.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-a-per-target-webhook-delivers-only-to-the-url-it-is-given-req-ptd-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use OCA\OpenRegister\BackgroundJob\WebhookDeliveryJob;
use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Db\WebhookMapper;
use OCA\OpenRegister\Service\WebhookDelivery;
use OCA\OpenRegister\Service\WebhookService;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * Where a queued delivery goes.
 */
#[CoversClass(\OCA\OpenRegister\BackgroundJob\WebhookDeliveryJob::class)]
#[UsesClass(\OCA\OpenRegister\Db\Webhook::class)]
#[UsesClass(\OCA\OpenRegister\Service\WebhookDelivery::class)]
#[UsesClass(\OCA\OpenRegister\Service\WebhookEvent::class)]
class WebhookDeliveryJobPerTargetTest extends TestCase {

	/**
	 * The webhook mapper.
	 *
	 * @var WebhookMapper&MockObject
	 */
	private WebhookMapper&MockObject $webhooks;

	/**
	 * The webhook service.
	 *
	 * @var WebhookService&MockObject
	 */
	private WebhookService&MockObject $service;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Mocks for the job.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->webhooks = $this->createMock(WebhookMapper::class);
		$this->service  = $this->createMock(WebhookService::class);
		$this->logger   = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * A stored webhook with its own URL, per target or not.
	 *
	 * @param bool $perTarget Whether it delivers per target.
	 *
	 * @return Webhook The webhook.
	 */
	private function webhook(bool $perTarget): Webhook {
		$webhook = new Webhook();
		$webhook->setName('Zaak events');
		$webhook->setUrl('https://own.example.org/hook');
		$webhook->setConfigurationArray([Webhook::PER_TARGET_DELIVERY => $perTarget]);

		return $webhook;
	}//end webhook()

	/**
	 * Run the job with this argument.
	 *
	 * @param array<string, mixed> $argument The job argument.
	 *
	 * @return void
	 */
	private function runWith(array $argument): void {
		$job = new WebhookDeliveryJob(
			runtime: new \OCA\OpenRegister\BackgroundJob\JobRuntime(
				time: $this->createMock(ITimeFactory::class),
				logger: $this->logger
			),
			services: new \OCA\OpenRegister\BackgroundJob\Support\WebhookDeliveryServices(
				webhookMapper: $this->webhooks,
				webhookService: $this->service
			)
		);
		(new ReflectionMethod($job, 'run'))->invoke($job, $argument);
	}//end runWith()

	/**
	 * A per-target webhook sends to the job's target URL, not its own.
	 *
	 * @return void
	 */
	public function testAPerTargetWebhookSendsToTheJobsTarget(): void {
		$stored = $this->webhook(perTarget: true);
		$this->webhooks->method('find')->with(5)->willReturn($stored);
		$this->service->expects($this->once())->method('deliverWebhook')->with(
			$this->callback(
				static fn (WebhookDelivery $delivery): bool => $delivery->webhook->getUrl() === 'https://subscriber.example.org/in'
			)
		)->willReturn(true);

		$this->runWith(['webhook_id' => 5, 'event_name' => 'ObjectCreated', 'payload' => [], 'target_url' => 'https://subscriber.example.org/in']);

		$this->assertSame('https://own.example.org/hook', $stored->getUrl(), 'the stored row keeps its own URL');
	}//end testAPerTargetWebhookSendsToTheJobsTarget()

	/**
	 * Every mismatch between the job's target and the webhook's mode is dropped with a warning and sends nothing.
	 *
	 * @return array<string, array{0: bool, 1: array<string, mixed>}>
	 */
	public static function mismatches(): array {
		return [
			'per-target webhook, no target'  => [true, []],
			'per-target webhook, empty target' => [true, ['target_url' => '']],
			'plain webhook given a target'   => [false, ['target_url' => 'https://subscriber.example.org/in']],
		];
	}//end mismatches()

	/**
	 * A mismatch is dropped.
	 *
	 * @param bool                 $perTarget Whether the webhook delivers per target.
	 * @param array<string, mixed> $target    The target part of the argument.
	 *
	 * @return void
	 */
	#[DataProvider('mismatches')]
	public function testAMismatchIsDroppedAndNothingIsSent(bool $perTarget, array $target): void {
		$this->webhooks->method('find')->willReturn($this->webhook(perTarget: $perTarget));
		$this->service->expects($this->never())->method('deliverWebhook');
		$this->logger->expects($this->once())->method('warning')->with(
			'[WebhookDeliveryJob] Dropped a delivery whose target does not match the webhook',
			$this->callback(
				static fn (array $context): bool => $context['webhook_id'] === 5
					&& $context['event'] === 'ObjectCreated'
					&& $context['per_target'] === $perTarget
			)
		);

		$this->runWith(array_merge(['webhook_id' => 5, 'event_name' => 'ObjectCreated', 'payload' => []], $target));
	}//end testAMismatchIsDroppedAndNothingIsSent()
}//end class
