<?php

/**
 * WebhookPayloadBuilder: the payload a webhook delivery sends, by strategy.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Webhook;

use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Notifications\Service\Webhook\CloudEventAttributes;
use OCA\OpenRegister\Notifications\Service\Webhook\CloudEventFormatterInterface;
use OCA\OpenRegister\Service\Webhook\WebhookMappingRunner;
use OCA\OpenRegister\Service\Webhook\WebhookPayloadBuilder;
use OCA\OpenRegister\Service\WebhookDelivery;
use OCA\OpenRegister\Service\WebhookEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\Service\WebhookDelivery::class)]
#[UsesClass(\OCA\OpenRegister\Service\WebhookEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\Webhook::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Webhook\CloudEventAttributes::class)]
#[CoversClass(\OCA\OpenRegister\Service\Webhook\WebhookPayloadBuilder::class)]
class WebhookPayloadBuilderTest extends TestCase {

	/**
	 * A webhook with a configuration and an optional mapping.
	 *
	 * @param array<string, mixed> $configuration The configuration.
	 * @param int|null             $mapping       The mapping id.
	 *
	 * @return Webhook
	 */
	private function webhook(array $configuration=[], ?int $mapping=null): Webhook {
		$webhook = new Webhook();
		$webhook->setUuid('wh-1');
		$webhook->setName('Orders');
		$webhook->setConfiguration(json_encode($configuration));
		$webhook->setMapping($mapping);

		return $webhook;
	}//end webhook()

	/**
	 * An event with a payload.
	 *
	 * @return WebhookEvent
	 */
	private function event(): WebhookEvent {
		return new WebhookEvent('object.created', ['id' => 7]);
	}//end event()

	/**
	 * A payload sent as it is is the event payload, untouched, and no mapping is run.
	 *
	 * @return void
	 */
	public function testPayloadAsIsIsTheEventPayload(): void {
		$mappings = $this->createMock(WebhookMappingRunner::class);
		$mappings->expects($this->never())->method('apply');
		$delivery = new WebhookDelivery($this->webhook(['payloadAsIs' => true], 3), $this->event());

		$this->assertSame(['id' => 7], (new WebhookPayloadBuilder($mappings))->build($delivery));
	}//end testPayloadAsIsIsTheEventPayload()

	/**
	 * A mapping that answers wins over the other formats.
	 *
	 * @return void
	 */
	public function testAMappedPayloadWins(): void {
		$mappings = $this->createMock(WebhookMappingRunner::class);
		$mappings->method('apply')->with($this->anything(), 3)->willReturn(['kanaal' => 'create']);
		$formatter = $this->createMock(CloudEventFormatterInterface::class);
		$formatter->expects($this->never())->method('formatAsCloudEvent');
		$delivery = new WebhookDelivery($this->webhook(['useCloudEvents' => true], 3), $this->event());

		$this->assertSame(['kanaal' => 'create'], (new WebhookPayloadBuilder($mappings, $formatter))->build($delivery));
	}//end testAMappedPayloadWins()

	/**
	 * A mapping that fails falls through to CloudEvents, which carries the webhook and attempt.
	 *
	 * @return void
	 */
	public function testAFailedMappingFallsThroughToCloudEvents(): void {
		$mappings = $this->createMock(WebhookMappingRunner::class);
		$mappings->method('apply')->willReturn(null);
		$formatter = $this->createMock(CloudEventFormatterInterface::class);
		$formatter->expects($this->once())->method('formatAsCloudEvent')->willReturnCallback(
			static function (CloudEventAttributes $attributes, array $payload): array {
				return ['type' => $attributes->type, 'source' => $attributes->source, 'subject' => $attributes->subject, 'data' => $payload];
			}
		);
		$config   = ['useCloudEvents' => true, 'cloudEventSource' => '/orders', 'cloudEventSubject' => 'order-7'];
		$delivery = new WebhookDelivery($this->webhook($config, 3), $this->event(), 2);

		$built = (new WebhookPayloadBuilder($mappings, $formatter))->build($delivery);

		$this->assertSame('object.created', $built['type']);
		$this->assertSame('/orders', $built['source']);
		$this->assertSame('order-7', $built['subject']);
		$this->assertSame(
			['id' => 7, 'webhook' => ['id' => 'wh-1', 'name' => 'Orders'], 'attempt' => 2],
			$built['data']
		);
	}//end testAFailedMappingFallsThroughToCloudEvents()

	/**
	 * CloudEvents without a formatter, or a webhook without the flag, gets the standard envelope.
	 *
	 * @return void
	 */
	public function testTheStandardEnvelopeIsTheDefault(): void {
		$builder  = new WebhookPayloadBuilder($this->createMock(WebhookMappingRunner::class));
		$delivery = new WebhookDelivery($this->webhook(['useCloudEvents' => true]), $this->event(), 3);

		$built = $builder->build($delivery);

		$this->assertSame('object.created', $built['event']);
		$this->assertSame(['id' => 'wh-1', 'name' => 'Orders'], $built['webhook']);
		$this->assertSame(['id' => 7], $built['data']);
		$this->assertSame(3, $built['attempt']);
		$this->assertArrayHasKey('timestamp', $built);

		$formatter = $this->createMock(CloudEventFormatterInterface::class);
		$formatter->expects($this->never())->method('formatAsCloudEvent');
		$plain = new WebhookDelivery($this->webhook(), $this->event());
		$this->assertSame('object.created', (new WebhookPayloadBuilder($this->createMock(WebhookMappingRunner::class), $formatter))->build($plain)['event']);
	}//end testTheStandardEnvelopeIsTheDefault()

	/**
	 * A preview says whether the mapping produced the payload.
	 *
	 * @return void
	 */
	public function testAPreviewSaysWhetherTheMappingApplied(): void {
		$mappings = $this->createMock(WebhookMappingRunner::class);
		$mappings->method('apply')->willReturn(['x' => 1]);
		$builder = new WebhookPayloadBuilder($mappings);

		$mapped = $builder->preview($this->webhook([], 3), $this->event());
		$this->assertTrue($mapped['mapped']);

		$plain = $builder->preview($this->webhook(), $this->event());
		$this->assertFalse($plain['mapped']);
		$this->assertSame('object.created', $plain['payload']['event']);
	}//end testAPreviewSaysWhetherTheMappingApplied()
}//end class
