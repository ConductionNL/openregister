<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\Notifications\NotificationRulesInterface;
use OCA\OpenRegister\Listener\AnnotationNotificationListener;
use OCA\OpenRegister\Listener\FlowTriggerListener;
use OCA\OpenRegister\Listener\WebhookEventListener;
use OCA\OpenRegister\Notifications\Listener\ActivityEventListener;
use OCA\OpenRegister\Notifications\Service\ActivityService;
use OCA\OpenRegister\Service\Deferral\ListenerDeferralService;
use OCA\OpenRegister\Service\Flow\FlowTriggerServiceInterface;
use OCA\OpenRegister\Service\Flow\FlowTriggerSlugsInterface;
use OCA\OpenRegister\Kernel\Contracts\Objects\QuietWrites;
use OCA\OpenRegister\Service\WebhookService;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The listeners that tell people or other systems stay silent on a quiet write.
 *
 * Each listener is handed a quiet event made inside the scope and then dispatched
 * outside it, the way a deferred event reaches it.
 *
 * @spec openspec/changes/flow-runs-can-suppress-events/specs/object-events/spec.md
 */
class QuietEventListenersTest extends TestCase {

	/**
	 * An object event made inside the quiet-write scope.
	 *
	 * @return ObjectCreatedEvent
	 */
	private function quietCreated(): ObjectCreatedEvent {
		$object = new ObjectEntity();
		$object->setUuid('case-1');
		$object->setRegister('16');
		$object->setSchema('26');
		$object->setObject(['assignee' => 'alice']);

		return (new QuietWrites())->during(operation: static fn (): ObjectCreatedEvent => new ObjectCreatedEvent(object: $object));
	}//end quietCreated()

	public function testTheNotificationListenerNotifiesNobody(): void {
		$rules = $this->createMock(originalClassName: NotificationRulesInterface::class);
		$rules->expects($this->never())->method('dispatch');
		$schemas = $this->createMock(originalClassName: SchemaMapper::class);
		$schemas->expects($this->never())->method('find');
		$deferral = $this->createMock(originalClassName: ListenerDeferralService::class);
		$deferral->expects($this->never())->method('defer');

		(new AnnotationNotificationListener(dispatcher: $rules, schemaMapper: $schemas, deferral: $deferral))->handle($this->quietCreated());
	}

	public function testTheActivityListenerPublishesNothing(): void {
		$activity = $this->createMock(originalClassName: ActivityService::class);
		$activity->expects($this->never())->method($this->anything());

		$listener = new ActivityEventListener(activityService: $activity);
		$listener->handle($this->quietCreated());
		$listener->handle((new QuietWrites())->during(operation: static fn (): ObjectUpdatedEvent => new ObjectUpdatedEvent(newObject: new ObjectEntity())));
	}

	public function testTheWebhookListenerDeliversNothing(): void {
		$webhooks = $this->createMock(originalClassName: WebhookService::class);
		$webhooks->expects($this->never())->method($this->anything());

		(new WebhookEventListener(webhookService: $webhooks, logger: $this->createMock(originalClassName: LoggerInterface::class)))->handle($this->quietCreated());
	}

	public function testTheFlowTriggerListenerStartsNoFlow(): void {
		$triggers = $this->createMock(originalClassName: FlowTriggerServiceInterface::class);
		$triggers->expects($this->never())->method('fire');

		(new FlowTriggerListener(triggers: $triggers, userSession: $this->createMock(originalClassName: IUserSession::class), slugs: $this->createMock(originalClassName: FlowTriggerSlugsInterface::class)))->handle($this->quietCreated());
	}

	public function testAnEventThatIsNotQuietStillReachesTheWebhookListener(): void {
		$webhooks = $this->createMock(originalClassName: WebhookService::class);
		$webhooks->expects($this->once())->method('hasWebhooksFor')->willReturn(false);

		(new WebhookEventListener(webhookService: $webhooks, logger: $this->createMock(originalClassName: LoggerInterface::class)))->handle(new ObjectCreatedEvent(object: new ObjectEntity()));
	}
}
