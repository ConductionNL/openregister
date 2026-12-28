<?php

/**
 * ActivityEventListener Unit Test
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Notifications\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\RegisterCreatedEvent;
use OCA\OpenRegister\Event\RegisterDeletedEvent;
use OCA\OpenRegister\Event\RegisterUpdatedEvent;
use OCA\OpenRegister\Event\SchemaCreatedEvent;
use OCA\OpenRegister\Event\SchemaDeletedEvent;
use OCA\OpenRegister\Notifications\Listener\ActivityEventListener;
use OCA\OpenRegister\Notifications\Service\ActivityService;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for ActivityEventListener.
 */
class ActivityEventListenerTest extends TestCase {
	/** @var ActivityService&MockObject */
	private ActivityService $activityService;

	private ActivityEventListener $listener;

	protected function setUp(): void {
		parent::setUp();
		$this->activityService = $this->createMock(ActivityService::class);
		$this->listener = new ActivityEventListener($this->activityService);
	}

	/**
	 * Test: ObjectCreatedEvent dispatches to publishObjectCreated.
	 */
	public function testHandleObjectCreatedEvent(): void {
		$object = new ObjectEntity();
		$event = $this->createMock(ObjectCreatedEvent::class);
		$event->method('getObject')->willReturn($object);

		$this->activityService->expects($this->once())->method('publishObjectCreated')->with($object);
		$this->listener->handle($event);
	}

	/**
	 * Test: ObjectUpdatedEvent dispatches to publishObjectUpdated with new and old objects.
	 */
	public function testHandleObjectUpdatedEvent(): void {
		$newObj = new ObjectEntity();
		$oldObj = new ObjectEntity();
		$event = $this->createMock(ObjectUpdatedEvent::class);
		$event->method('getNewObject')->willReturn($newObj);
		$event->method('getOldObject')->willReturn($oldObj);

		$this->activityService->expects($this->once())->method('publishObjectUpdated')->with($newObj, $oldObj);
		$this->listener->handle($event);
	}

	/**
	 * Test: ObjectDeletedEvent dispatches to publishObjectDeleted.
	 */
	public function testHandleObjectDeletedEvent(): void {
		$object = new ObjectEntity();
		$event = $this->createMock(ObjectDeletedEvent::class);
		$event->method('getObject')->willReturn($object);

		$this->activityService->expects($this->once())->method('publishObjectDeleted')->with($object);
		$this->listener->handle($event);
	}

	/**
	 * Test: RegisterCreatedEvent dispatches to publishRegisterCreated.
	 */
	public function testHandleRegisterCreatedEvent(): void {
		$register = new Register();
		$event = $this->createMock(RegisterCreatedEvent::class);
		$event->method('getRegister')->willReturn($register);

		$this->activityService->expects($this->once())->method('publishRegisterCreated')->with($register);
		$this->listener->handle($event);
	}

	/**
	 * Test: RegisterUpdatedEvent dispatches to publishRegisterUpdated.
	 */
	public function testHandleRegisterUpdatedEvent(): void {
		$register = new Register();
		$event = $this->createMock(RegisterUpdatedEvent::class);
		$event->method('getNewRegister')->willReturn($register);

		$this->activityService->expects($this->once())->method('publishRegisterUpdated')->with($register);
		$this->listener->handle($event);
	}

	/**
	 * Test: RegisterDeletedEvent dispatches to publishRegisterDeleted.
	 */
	public function testHandleRegisterDeletedEvent(): void {
		$register = new Register();
		$event = $this->createMock(RegisterDeletedEvent::class);
		$event->method('getRegister')->willReturn($register);

		$this->activityService->expects($this->once())->method('publishRegisterDeleted')->with($register);
		$this->listener->handle($event);
	}

	/**
	 * Test: SchemaCreatedEvent dispatches to publishSchemaCreated.
	 */
	public function testHandleSchemaCreatedEvent(): void {
		$schema = new Schema();
		$event = $this->createMock(SchemaCreatedEvent::class);
		$event->method('getSchema')->willReturn($schema);

		$this->activityService->expects($this->once())->method('publishSchemaCreated')->with($schema);
		$this->listener->handle($event);
	}

	/**
	 * Test: SchemaDeletedEvent dispatches to publishSchemaDeleted.
	 */
	public function testHandleSchemaDeletedEvent(): void {
		$schema = new Schema();
		$event = $this->createMock(SchemaDeletedEvent::class);
		$event->method('getSchema')->willReturn($schema);

		$this->activityService->expects($this->once())->method('publishSchemaDeleted')->with($schema);
		$this->listener->handle($event);
	}

	/**
	 * Test: Unknown event type is silently ignored.
	 */
	public function testHandleUnknownEventIsIgnored(): void {
		$event = $this->createMock(Event::class);

		$this->activityService->expects($this->never())->method($this->anything());
		$this->listener->handle($event);
	}

	/**
	 * Spec scenario: a quiet object event publishes no activity.
	 *
	 * @spec openspec/changes/flow-runs-can-suppress-events/specs/flow-engine/spec.md#requirement-a-flow-run-can-declare-that-its-writes-suppress-events
	 */
	public function testAQuietObjectEventPublishesNoActivity(): void {
		$this->activityService->expects($this->never())->method($this->anything());

		$object = new ObjectEntity();
		$this->listener->handle((new ObjectCreatedEvent(object: $object))->asQuiet());
		$this->listener->handle((new ObjectUpdatedEvent(newObject: $object, oldObject: $object))->asQuiet());
		$this->listener->handle((new \OCA\OpenRegister\Event\ObjectDeletedEvent(object: $object))->asQuiet());
	}

	/**
	 * A quiet update that soft-deletes an object publishes no "deleted" entry either.
	 *
	 * @spec openspec/changes/flow-runs-can-suppress-events/specs/flow-engine/spec.md#requirement-a-flow-run-can-declare-that-its-writes-suppress-events
	 *
	 * @return void
	 */
	public function testAQuietSoftDeletePublishesNoActivity(): void {
		$this->activityService->expects($this->never())->method($this->anything());

		$before = new ObjectEntity();
		$before->setUuid('6c1e2f30-0000-4000-8000-000000000001');
		$after = new ObjectEntity();
		$after->setUuid($before->getUuid());
		$after->setDeleted(['deletedBy' => 'flow', 'deletedAt' => '2026-12-28T21:00:00+00:00', 'objectId' => $before->getUuid()]);

		$this->listener->handle((new ObjectUpdatedEvent(newObject: $after, oldObject: $before))->asQuiet());
	}
}
