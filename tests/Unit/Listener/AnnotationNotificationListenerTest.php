<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\BackgroundJob\AnnotationNotificationDispatchJob;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Listener\AnnotationNotificationListener;
use OCA\OpenRegister\Service\Deferral\ListenerDeferralService;
use OCA\OpenRegister\Kernel\Contracts\Notifications\NotificationRulesInterface;
use OCA\OpenRegister\Service\Lifecycle\TransitionActor;
use OCA\OpenRegister\Service\Lifecycle\TransitionMove;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The listener defers notification dispatch to
 * AnnotationNotificationDispatchJob for schemas declaring
 * x-openregister-notifications, capturing the pre-update snapshot for
 * `updated` entries; the kill switch restores the inline dispatch pair.
 */
class AnnotationNotificationListenerTest extends TestCase {
	private NotificationRulesInterface&MockObject $dispatcher;
	private SchemaMapper&MockObject $schemaMapper;
	private ListenerDeferralService&MockObject $deferral;

	protected function setUp(): void {
		parent::setUp();
		$this->dispatcher = $this->createMock(NotificationRulesInterface::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->deferral = $this->createMock(ListenerDeferralService::class);
	}

	private function makeListener(): AnnotationNotificationListener {
		return new AnnotationNotificationListener(
			dispatcher: $this->dispatcher,
			schemaMapper: $this->schemaMapper,
			deferral: $this->deferral,
		);
	}

	private function schemaWithNotifications(): Schema {
		$schema = new Schema();
		$schema->setId(1);
		$schema->setSlug('test-schema');
		$schema->setConfiguration([
			'x-openregister-notifications' => [
				'onSomething' => [
					'trigger' => ['type' => 'created'],
					'channels' => ['nc-notification'],
					'subject' => 'hello',
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
				],
			],
		]);
		return $schema;
	}

	private function fixtureObject(array $data = []): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');
		$object->setRegister('test-register');
		$object->setSchema('test-schema');
		$object->setObject($data);
		return $object;
	}

	public function testCreatedEventDefersACreatedEntry(): void {
		$this->schemaMapper->method('find')->willReturn($this->schemaWithNotifications());
		$this->deferral->method('isDeferralEnabled')->willReturn(true);

		// Dispatch (which can do outbound HTTP/mail) must NOT run inline.
		$this->dispatcher->expects($this->never())->method('dispatch');
		$this->deferral->expects($this->once())->method('defer')
			->willReturnCallback(
				function (string $jobClass, array $entry): void {
					$this->assertSame(AnnotationNotificationDispatchJob::class, $jobClass);
					$this->assertSame('obj-1', $entry['uuid']);
					$this->assertSame('created', $entry['trigger']);
					// The data as the create left it, so a later update cannot change the recipients.
					$this->assertSame(['id' => 'obj-1', 'assignee' => null], $entry['data']);
				}
			);

		$this->makeListener()->handle(new ObjectCreatedEvent($this->fixtureObject(['assignee' => null])));
	}

	public function testUpdatedEventCapturesThePreUpdateSnapshot(): void {
		$this->schemaMapper->method('find')->willReturn($this->schemaWithNotifications());
		$this->deferral->method('isDeferralEnabled')->willReturn(true);

		$newObject = $this->fixtureObject(['title' => 'after']);
		$oldObject = $this->fixtureObject(['title' => 'before']);

		$this->dispatcher->expects($this->never())->method('dispatch');
		$this->deferral->expects($this->once())->method('defer')
			->willReturnCallback(
				function (string $jobClass, array $entry): void {
					$this->assertSame('updated', $entry['trigger']);
					// The old state is unrecoverable later — snapshot it now.
					// (ObjectEntity::getObject() prepends the uuid as `id`.)
					$this->assertSame(['id' => 'obj-1', 'title' => 'before'], $entry['oldData']);
					// What this update changed, so the job compares this update
					// and not a later one queued before it runs.
					$this->assertSame(['set' => ['title' => 'after'], 'unset' => []], $entry['changes']);
				}
			);

		$this->makeListener()->handle(new ObjectUpdatedEvent($newObject, $oldObject));
	}

	public function testTransitionEventForwardsTheTransitionContext(): void {
		$this->schemaMapper->method('find')->willReturn($this->schemaWithNotifications());
		$this->deferral->method('isDeferralEnabled')->willReturn(true);

		$object = $this->fixtureObject();

		$this->deferral->expects($this->once())->method('defer')
			->willReturnCallback(
				function (string $jobClass, array $entry): void {
					$this->assertSame('transition', $entry['trigger']);
					$this->assertSame('approve', $entry['action']);
					$this->assertSame('draft', $entry['from']);
					$this->assertSame('published', $entry['to']);
				}
			);

		$this->makeListener()->handle(
			new ObjectTransitionedEvent(
				object: $object,
				move: new TransitionMove(action: 'approve', from: 'draft', to: 'published'),
				scope: new RegisterSchemaRef(register: 'test-register', schema: 'test-schema'),
				actor: new TransitionActor(userId: 'alice'),
			)
		);
	}

	public function testSchemaWithoutNotificationsEnqueuesNothing(): void {
		$plain = new Schema();
		$plain->setId(2);
		$plain->setSlug('plain');
		$this->schemaMapper->method('find')->willReturn($plain);

		$this->dispatcher->expects($this->never())->method('dispatch');
		$this->deferral->expects($this->never())->method('defer');

		$this->makeListener()->handle(new ObjectCreatedEvent($this->fixtureObject()));
	}

	public function testKillSwitchDispatchesTheInlineUpdatedPair(): void {
		$this->schemaMapper->method('find')->willReturn($this->schemaWithNotifications());
		$this->deferral->method('isDeferralEnabled')->willReturn(false);

		$newObject = $this->fixtureObject(['title' => 'after']);
		$oldObject = $this->fixtureObject(['title' => 'before']);

		$dispatched = [];
		$this->dispatcher->expects($this->exactly(2))->method('dispatch')
			->willReturnCallback(
				function (ObjectEntity $object, string $trigger, array $context = []) use (&$dispatched): void {
					$dispatched[] = [$trigger, $context];
				}
			);
		$this->deferral->expects($this->never())->method('defer');

		$this->makeListener()->handle(new ObjectUpdatedEvent($newObject, $oldObject));

		$expectedContext = [
			// ObjectEntity::getObject() prepends the uuid as `id`.
			'_newData' => ['id' => 'obj-1', 'title' => 'after'],
			'_oldData' => ['id' => 'obj-1', 'title' => 'before'],
		];
		$this->assertSame(
			[
				['updated', $expectedContext],
				['calculatedChange', $expectedContext],
			],
			$dispatched
		);
	}

	/**
	 * A delete dispatches `deleted` inline, even with deferral on, with `soft` in the context (#4054).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function testDeletedEventDispatchesInlineWithTheSoftFlag(): void {
		$this->schemaMapper->method('find')->willReturn($this->schemaWithNotifications());
		$this->deferral->method('isDeferralEnabled')->willReturn(true);
		$object = $this->fixtureObject(data: ['title' => 'gone']);

		$this->deferral->expects($this->never())->method('defer');
		$this->dispatcher->expects($this->once())->method('dispatch')
			->with($object, 'deleted', ['soft' => true]);

		$this->makeListener()->handle((new ObjectDeletedEvent(object: $object))->asSoft());
	}

	/**
	 * A permanent delete carries `soft` false.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function testAPermanentDeleteDispatchesNotSoft(): void {
		$this->schemaMapper->method('find')->willReturn($this->schemaWithNotifications());
		$this->deferral->method('isDeferralEnabled')->willReturn(false);
		$object = $this->fixtureObject();

		$this->dispatcher->expects($this->once())->method('dispatch')
			->with($object, 'deleted', ['soft' => false]);

		$this->makeListener()->handle(new ObjectDeletedEvent(object: $object));
	}

	/**
	 * A schema without notification rules fires nothing on delete.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function testADeleteOnASchemaWithoutRulesFiresNothing(): void {
		$plain = new Schema();
		$plain->setId(2);
		$this->schemaMapper->method('find')->willReturn($plain);

		$this->dispatcher->expects($this->never())->method('dispatch');

		$this->makeListener()->handle((new ObjectDeletedEvent(object: $this->fixtureObject()))->asSoft());
	}

	/**
	 * Spec scenario: a quiet ObjectCreatedEvent on a schema with a notification rule dispatches no notification.
	 *
	 * @spec openspec/changes/flow-runs-can-suppress-events/specs/flow-engine/spec.md#requirement-a-flow-run-can-declare-that-its-writes-suppress-events
	 */
	public function testAQuietObjectEventDispatchesNoNotification(): void {
		$this->schemaMapper->method('find')->willReturn($this->schemaWithNotifications());
		$this->deferral->method('isDeferralEnabled')->willReturn(false);
		$this->dispatcher->expects($this->never())->method('dispatch');

		$object = new ObjectEntity();
		$object->setSchema('1');
		$listener = $this->makeListener();
		$listener->handle((new ObjectCreatedEvent(object: $object))->asQuiet());
		$listener->handle((new ObjectUpdatedEvent(newObject: $object, oldObject: $object))->asQuiet());
	}
}
