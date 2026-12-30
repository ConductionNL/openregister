<?php

/**
 * Which webhooks intercept a request for an event type.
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
 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-request-interception-must-support-pre-event-webhooks
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Webhook;

use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Db\WebhookMapperInterface;
use OCA\OpenRegister\Notifications\Service\Webhook\WebhookInterceptionCacheInterface;
use OCA\OpenRegister\Service\Webhook\WebhookInterceptionMatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The matcher selects interception webhooks and caches whether any exist.
 */
#[CoversClass(WebhookInterceptionMatcher::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Webhook::class)]
class WebhookInterceptionMatcherTest extends TestCase {

	/**
	 * The webhook store.
	 *
	 * @var WebhookMapperInterface&MockObject
	 */
	private WebhookMapperInterface $mapper;

	/**
	 * Set up the store.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->mapper = $this->createMock(originalClassName: WebhookMapperInterface::class);
	}//end setUp()

	/**
	 * A webhook with the given id, configuration, events and owner.
	 *
	 * @param int         $id     The id
	 * @param array       $config The configuration
	 * @param array       $events The event classes it listens to; empty for all
	 * @param string|null $owner  The owner, or null for an administrator's webhook
	 *
	 * @return Webhook
	 */
	private function webhook(int $id, array $config, array $events = [], ?string $owner = null): Webhook {
		$webhook = new Webhook();
		$webhook->setId($id);
		$webhook->setConfigurationArray($config);
		$webhook->setEventsArray($events);
		$webhook->setOwner($owner);
		return $webhook;
	}//end webhook()

	/**
	 * Only interception webhooks that listen to the event are found, in store order.
	 *
	 * @return void
	 */
	public function testFindKeepsOnlyInterceptionWebhooksForTheEvent(): void {
		$all = $this->webhook(id: 1, config: ['interceptRequests' => true]);
		$plain = $this->webhook(id: 2, config: []);
		$other = $this->webhook(id: 3, config: ['interceptRequests' => true], events: ['OCA\\OpenRegister\\Event\\SchemaCreatedEvent']);
		$creating = $this->webhook(id: 4, config: ['interceptRequests' => true], events: ['OCA\\OpenRegister\\Event\\ObjectCreatingEvent']);
		$this->mapper->method('findEnabled')->willReturn([$all, $plain, $other, $creating]);

		$found = (new WebhookInterceptionMatcher(webhookMapper: $this->mapper))->find(eventType: 'object.creating');

		$this->assertSame(expected: [1, 4], actual: array_map(static fn (Webhook $webhook): int => $webhook->getId(), $found));
	}//end testFindKeepsOnlyInterceptionWebhooksForTheEvent()

	/**
	 * An owned webhook never intercepts, even when it opts in.
	 *
	 * @return void
	 */
	public function testAnOwnedWebhookNeverIntercepts(): void {
		$matcher = new WebhookInterceptionMatcher(webhookMapper: $this->mapper);

		$this->assertFalse(condition: $matcher->matches(webhook: $this->webhook(id: 1, config: ['interceptRequests' => true], owner: 'alice'), eventType: 'object.creating'));
		$this->assertTrue(condition: $matcher->matches(webhook: $this->webhook(id: 2, config: ['interceptRequests' => true], owner: ' '), eventType: 'object.creating'));
	}//end testAnOwnedWebhookNeverIntercepts()

	/**
	 * A cached flag answers without scanning the store.
	 *
	 * @return void
	 */
	public function testAnyAnswersFromTheCache(): void {
		$cache = $this->createMock(originalClassName: WebhookInterceptionCacheInterface::class);
		$cache->method('get')->with('object.creating')->willReturn(false);
		$cache->expects($this->never())->method('set');
		$this->mapper->expects($this->never())->method('findEnabledForInterceptionScan');

		$this->assertFalse(condition: (new WebhookInterceptionMatcher(webhookMapper: $this->mapper, interceptionCache: $cache))->any(eventType: 'object.creating'));
	}//end testAnyAnswersFromTheCache()

	/**
	 * On a cache miss the scan decides, and its answer is cached.
	 *
	 * @return void
	 */
	public function testAnyScansAndCachesOnAMiss(): void {
		$cache = $this->createMock(originalClassName: WebhookInterceptionCacheInterface::class);
		$cache->method('get')->willReturn(null);
		$cache->expects($this->once())->method('set')->with('object.creating', true);
		$this->mapper->method('findEnabledForInterceptionScan')->willReturn([
			$this->webhook(id: 1, config: []),
			$this->webhook(id: 2, config: ['interceptRequests' => true]),
		]);

		$this->assertTrue(condition: (new WebhookInterceptionMatcher(webhookMapper: $this->mapper, interceptionCache: $cache))->any(eventType: 'object.creating'));
	}//end testAnyScansAndCachesOnAMiss()

	/**
	 * Without a cache, no interception webhook in the scan means false.
	 *
	 * @return void
	 */
	public function testAnyIsFalseWithoutInterceptionWebhooks(): void {
		$this->mapper->method('findEnabledForInterceptionScan')->willReturn([$this->webhook(id: 1, config: ['interceptRequests' => false])]);

		$this->assertFalse(condition: (new WebhookInterceptionMatcher(webhookMapper: $this->mapper))->any(eventType: 'object.updating'));
	}//end testAnyIsFalseWithoutInterceptionWebhooks()

	/**
	 * A dot-notation event type names its event class; a one-part type defaults to Created.
	 *
	 * @return void
	 */
	public function testEventClassFromEventType(): void {
		$matcher = new WebhookInterceptionMatcher(webhookMapper: $this->mapper);

		$this->assertSame(expected: 'OCA\\OpenRegister\\Event\\ObjectCreatingEvent', actual: $matcher->eventClass(eventType: 'object.creating'));
		$this->assertSame(expected: 'OCA\\OpenRegister\\Event\\SchemaCreatedEvent', actual: $matcher->eventClass(eventType: 'schema'));
	}//end testEventClassFromEventType()
}//end class
