<?php

/**
 * Unit tests for WebhookInterceptionTargets.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Db\WebhookMapperInterface;
use OCA\OpenRegister\Notifications\Service\Webhook\WebhookInterceptionCacheInterface;
use OCA\OpenRegister\Service\WebhookInterceptionTargets;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/webhook-payload-mapping/spec.md#request-interception-must-support-pre-event-webhooks
 */
class WebhookInterceptionTargetsTest extends TestCase {

	/**
	 * A webhook with the given configuration, events and owner.
	 *
	 * @param array<string, mixed> $configuration The configuration.
	 * @param array<int, string>   $events        The events it listens to.
	 * @param string|null          $owner         The owner, null for an admin webhook.
	 *
	 * @return Webhook The webhook.
	 */
	private function webhook(array $configuration, array $events=[], ?string $owner=null): Webhook {
		$webhook = new Webhook();
		$webhook->setConfigurationArray($configuration);
		$webhook->setEventsArray($events);
		$webhook->setOwner($owner);
		return $webhook;
	}//end webhook()

	public function testFindKeepsOnlyAdminInterceptionWebhooksForTheEvent(): void {
		$intercepting = $this->webhook(configuration: ['interceptRequests' => true]);
		$plain        = $this->webhook(configuration: []);
		$owned        = $this->webhook(configuration: ['interceptRequests' => true], owner: 'alice');
		$otherEvent   = $this->webhook(configuration: ['interceptRequests' => true], events: ['OCA\OpenRegister\Event\SchemaDeletedEvent']);

		$mapper = $this->createMock(WebhookMapperInterface::class);
		$mapper->method('findEnabled')->willReturn([$intercepting, $plain, $owned, $otherEvent]);

		$targets = new WebhookInterceptionTargets(webhookMapper: $mapper);

		$this->assertSame([$intercepting], $targets->find(eventType: 'object.creating'));
	}//end testFindKeepsOnlyAdminInterceptionWebhooksForTheEvent()

	public function testAnyAnswersFromTheCacheWithoutScanning(): void {
		$mapper = $this->createMock(WebhookMapperInterface::class);
		$mapper->expects($this->never())->method('findEnabledForInterceptionScan');
		$cache = $this->createMock(WebhookInterceptionCacheInterface::class);
		$cache->method('get')->with('object.creating')->willReturn(false);

		$targets = new WebhookInterceptionTargets(webhookMapper: $mapper, interceptionCache: $cache);

		$this->assertFalse($targets->any(eventType: 'object.creating'));
	}//end testAnyAnswersFromTheCacheWithoutScanning()

	public function testAnyScansOnACacheMissAndStoresTheFlag(): void {
		$mapper = $this->createMock(WebhookMapperInterface::class);
		$mapper->method('findEnabledForInterceptionScan')->willReturn([$this->webhook(configuration: ['interceptRequests' => true])]);
		$cache = $this->createMock(WebhookInterceptionCacheInterface::class);
		$cache->method('get')->willReturn(null);
		$cache->expects($this->once())->method('set')->with('object.updating', true);

		$targets = new WebhookInterceptionTargets(webhookMapper: $mapper, interceptionCache: $cache);

		$this->assertTrue($targets->any(eventType: 'object.updating'));
	}//end testAnyScansOnACacheMissAndStoresTheFlag()

	public function testAResponseIsProcessedOnlyWhenAskedAndNotAsync(): void {
		$targets = new WebhookInterceptionTargets(webhookMapper: $this->createMock(WebhookMapperInterface::class));

		$this->assertTrue($targets->processesResponse(webhook: $this->webhook(configuration: ['processResponse' => true])));
		$this->assertFalse($targets->processesResponse(webhook: $this->webhook(configuration: ['processResponse' => true, 'async' => true])));
		$this->assertFalse($targets->processesResponse(webhook: $this->webhook(configuration: [])));
	}//end testAResponseIsProcessedOnlyWhenAskedAndNotAsync()
}//end class
