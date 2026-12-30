<?php

/**
 * An app can withhold one webhook delivery before it is sent.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Webhook
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Webhook;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Psr7\Response as GuzzleResponse;
use OCA\OpenRegister\Db\MappingMapper;
use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Db\WebhookLog;
use OCA\OpenRegister\Db\WebhookLogMapper;
use OCA\OpenRegister\Db\WebhookMapper;
use OCA\OpenRegister\Event\WebhookDeliveryRequestedEvent;
use OCA\OpenRegister\Service\MappingService;
use OCA\OpenRegister\Service\Webhook\WebhookDeliveryWithhold;
use OCA\OpenRegister\Service\WebhookDelivery;
use OCA\OpenRegister\Service\WebhookDispatchServices;
use OCA\OpenRegister\Service\WebhookEvent;
use OCA\OpenRegister\Service\WebhookService;
use OCA\OpenRegister\Service\WebhookStores;
use OCP\BackgroundJob\IJobList;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * WebhookDeliveryWithhold, WebhookDeliveryRequestedEvent and the skip in WebhookService::deliverWebhook().
 */
class WebhookDeliveryWithholdTest extends TestCase {

	/**
	 * Requests the HTTP client was asked to send.
	 *
	 * @var int
	 */
	private int $requests = 0;

	/**
	 * Delivery log rows inserted.
	 *
	 * @var int
	 */
	private int $logRows = 0;

	/**
	 * Debug messages logged.
	 *
	 * @var array<int, string>
	 */
	private array $debug = [];

	/**
	 * The events the dispatcher was handed.
	 *
	 * @var array<int, WebhookDeliveryRequestedEvent>
	 */
	private array $asked = [];

	/**
	 * A listener that withholds with this reason, or null for one that lets it pass.
	 *
	 * @var string|null
	 */
	private ?string $withholdWith = null;

	/**
	 * A listener that throws with this message, or null for one that does not.
	 *
	 * @var string|null
	 */
	private ?string $throwWith = null;

	/**
	 * A configuration key that, when true, makes the listener let the delivery pass.
	 *
	 * @var string|null
	 */
	private ?string $withholdUnless = null;

	/**
	 * A listener withholds the delivery: no request is sent, no delivery log is
	 * opened, and the skip is logged with the listener's reason.
	 *
	 * @return void
	 */
	public function testAListenerWithholdsOneDelivery(): void {
		$this->withholdWith = 'BRP-geheimhouding: no transfer to third parties';

		$sent = $this->service(withhold: true)->deliverWebhook($this->delivery(webhook: $this->webhook(configuration: [])));

		$this->assertFalse($sent);
		$this->assertSame(0, $this->requests);
		$this->assertSame(0, $this->logRows);
		$this->assertSame(
			['[WebhookService] Delivery withheld by a listener, skipping delivery: BRP-geheimhouding: no transfer to third parties'],
			$this->debug
		);
	}//end testAListenerWithholdsOneDelivery()

	/**
	 * A listener that throws withholds the delivery and the skip is logged with its error.
	 *
	 * @return void
	 */
	public function testAListenerThatThrowsWithholdsTheDeliveryAndIsLogged(): void {
		$this->throwWith = 'listener exploded';

		$sent = $this->service(withhold: true)->deliverWebhook($this->delivery(webhook: $this->webhook(configuration: [])));

		$this->assertFalse($sent);
		$this->assertSame(0, $this->requests);
		$this->assertSame(0, $this->logRows);
		$this->assertSame(
			['[WebhookService] Delivery withheld because a listener failed, skipping delivery: listener exploded'],
			$this->debug
		);
	}//end testAListenerThatThrowsWithholdsTheDeliveryAndIsLogged()

	/**
	 * Withholding one webhook leaves the other alone: only the one without ownSystem is held back.
	 *
	 * @return void
	 */
	public function testWithholdingOneWebhookLeavesTheOtherAlone(): void {
		$this->withholdWith = 'not an own system';
		$this->withholdUnless = 'ownSystem';
		$service = $this->service(withhold: true);

		$held = $service->deliverWebhook($this->delivery(webhook: $this->webhook(configuration: [])));
		$sent = $service->deliverWebhook($this->delivery(webhook: $this->webhook(configuration: ['ownSystem' => true])));

		$this->assertFalse($held);
		$this->assertTrue($sent);
		$this->assertSame(1, $this->requests);
		$this->assertCount(2, $this->asked);
	}//end testWithholdingOneWebhookLeavesTheOtherAlone()

	/**
	 * A listener that does not withhold lets the delivery go as before.
	 *
	 * @return void
	 */
	public function testAListenerThatPassesLetsTheDeliveryGo(): void {
		$sent = $this->service(withhold: true)->deliverWebhook($this->delivery(webhook: $this->webhook(configuration: [])));

		$this->assertTrue($sent);
		$this->assertSame(1, $this->requests);
		$this->assertCount(1, $this->asked);
	}//end testAListenerThatPassesLetsTheDeliveryGo()

	/**
	 * Without the withhold service (no listeners wired) nothing is asked and the delivery goes.
	 *
	 * @return void
	 */
	public function testWithoutTheHookNothingChanges(): void {
		$this->withholdWith = 'never asked';

		$sent = $this->service(withhold: false)->deliverWebhook($this->delivery(webhook: $this->webhook(configuration: [])));

		$this->assertTrue($sent);
		$this->assertSame(1, $this->requests);
		$this->assertSame([], $this->asked);
	}//end testWithoutTheHookNothingChanges()

	/**
	 * The listener reads the webhook's id, URL and configuration, the event name and the payload.
	 *
	 * @return void
	 */
	public function testTheListenerSeesTheTargetAndThePayload(): void {
		$this->service(withhold: true)->deliverWebhook($this->delivery(webhook: $this->webhook(configuration: ['ownSystem' => true])));

		$this->assertCount(1, $this->asked);
		$event = $this->asked[0];
		$this->assertSame(7, $event->webhookId());
		$this->assertSame('https://93.184.216.34/hook', $event->url());
		$this->assertSame(['ownSystem' => true], $event->configuration());
		$this->assertSame('OCA\\OpenRegister\\Event\\ObjectUpdatedEvent', $event->eventName());
		$this->assertSame(['object' => ['uuid' => 'c-1', 'bsn' => '999993653']], $event->payload());
	}//end testTheListenerSeesTheTargetAndThePayload()

	/**
	 * The first reason given is kept; an empty reason still withholds.
	 *
	 * @return void
	 */
	public function testTheFirstReasonIsKept(): void {
		$event = new WebhookDeliveryRequestedEvent(webhookId: 1, url: 'https://x.invalid', configuration: [], eventName: 'E', payload: []);
		$this->assertFalse($event->isWithheld());
		$this->assertNull($event->withheldReason());

		$event->withhold(reason: 'first');
		$event->withhold(reason: 'second');
		$this->assertTrue($event->isWithheld());
		$this->assertSame('first', $event->withheldReason());

		$blank = new WebhookDeliveryRequestedEvent(webhookId: null, url: '', configuration: [], eventName: 'E', payload: []);
		$blank->withhold(reason: '  ');
		$this->assertSame('withheld by a listener', $blank->withheldReason());
	}//end testTheFirstReasonIsKept()

	/**
	 * An enabled webhook to a public address.
	 *
	 * @param array<string, mixed> $configuration The webhook's configuration.
	 *
	 * @return Webhook
	 */
	private function webhook(array $configuration): Webhook {
		$webhook = new Webhook();
		$webhook->setId(7);
		$webhook->setUuid('webhook-uuid-7');
		$webhook->setName('Outbox');
		$webhook->setUrl('https://93.184.216.34/hook');
		$webhook->setConfigurationArray($configuration);
		$webhook->setMethod('POST');
		$webhook->setEnabled(true);
		$webhook->setMaxRetries(3);
		$webhook->setRetryPolicy('fixed');
		return $webhook;
	}//end webhook()

	/**
	 * A first delivery of an object update.
	 *
	 * @param Webhook $webhook The webhook.
	 *
	 * @return WebhookDelivery
	 */
	private function delivery(Webhook $webhook): WebhookDelivery {
		return new WebhookDelivery(
			webhook: $webhook,
			event: new WebhookEvent(name: 'OCA\\OpenRegister\\Event\\ObjectUpdatedEvent', payload: ['object' => ['uuid' => 'c-1', 'bsn' => '999993653']]),
			attempt: 1
		);
	}//end delivery()

	/**
	 * The service over doubled stores, a doubled HTTP client and, when asked, the withhold hook.
	 *
	 * @param bool $withhold Whether the withhold hook is wired.
	 *
	 * @return WebhookService
	 */
	private function service(bool $withhold): WebhookService {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('debug')->willReturnCallback(function (string $message): void {
			$this->debug[] = $message;
		});

		$logMapper = $this->createMock(WebhookLogMapper::class);
		$logMapper->method('insert')->willReturnCallback(function (WebhookLog $log): WebhookLog {
			$this->logRows++;
			return $log;
		});

		$webhookMapper = $this->createMock(WebhookMapper::class);
		$webhookMapper->method('updateStatistics')->willReturnArgument(0);

		$events = $this->createMock(IEventDispatcher::class);
		$events->method('dispatchTyped')->willReturnCallback(function (Event $event): void {
			if ($event instanceof WebhookDeliveryRequestedEvent) {
				$this->asked[] = $event;
				if ($this->throwWith !== null) {
					throw new \RuntimeException($this->throwWith);
				}

				if ($this->withholdUnless !== null && ($event->configuration()[$this->withholdUnless] ?? false) === true) {
					return;
				}

				if ($this->withholdWith !== null) {
					$event->withhold(reason: $this->withholdWith);
				}
			}
		});

		$hook = null;
		if ($withhold === true) {
			$hook = new WebhookDeliveryWithhold(events: $events);
		}

		$service = new WebhookService(
			stores: new WebhookStores(
				webhookMapper: $webhookMapper,
				webhookLogMapper: $logMapper,
				mappingMapper: $this->createMock(MappingMapper::class),
				mappingService: $this->createMock(MappingService::class)
			),
			dispatch: new WebhookDispatchServices(jobList: $this->createMock(IJobList::class), withhold: $hook),
			logger: $logger
		);

		$client = $this->createMock(GuzzleClient::class);
		$client->method('request')->willReturnCallback(function (): GuzzleResponse {
			$this->requests++;
			return new GuzzleResponse(200, [], '{"ok":true}');
		});
		$property = (new \ReflectionClass($service))->getProperty('client');
		$property->setAccessible(true);
		$property->setValue($service, $client);

		return $service;
	}//end service()
}//end class
