<?php

/**
 * The run records held for a saved object are written once the save completes, and only then.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Listener\LifecycleActionRecordListener;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionRecorder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Listener\LifecycleActionRecordListener::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Event\ObjectUpdatedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\AbstractObjectEntityEvent::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Event\ObjectCreatedEvent::class)]
final class LifecycleActionRecordListenerTest extends TestCase {

	/**
	 * An updated object's held records are flushed under its uuid.
	 *
	 * @return void
	 */
	public function testAnUpdatedObjectFlushesItsRecords(): void {
		$recorder = $this->createMock(LifecycleActionRecorder::class);
		$recorder->expects($this->once())->method('flush')->with('4a7c1e2b-0000-4000-8000-000000000001')->willReturn(2);

		$object = new ObjectEntity();
		$object->setUuid('4a7c1e2b-0000-4000-8000-000000000001');

		(new LifecycleActionRecordListener(recorder: $recorder))->handle(event: new ObjectUpdatedEvent(newObject: $object));
	}//end testAnUpdatedObjectFlushesItsRecords()

	/**
	 * An object without a uuid has nothing to flush under.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutUuidFlushesNothing(): void {
		$recorder = $this->createMock(LifecycleActionRecorder::class);
		$recorder->expects($this->never())->method('flush');

		(new LifecycleActionRecordListener(recorder: $recorder))->handle(event: new ObjectUpdatedEvent(newObject: new ObjectEntity()));
	}//end testAnObjectWithoutUuidFlushesNothing()

	/**
	 * Another event (a create) leaves the held records alone.
	 *
	 * @return void
	 */
	public function testAnotherEventFlushesNothing(): void {
		$recorder = $this->createMock(LifecycleActionRecorder::class);
		$recorder->expects($this->never())->method('flush');

		$object = new ObjectEntity();
		$object->setUuid('4a7c1e2b-0000-4000-8000-000000000002');

		(new LifecycleActionRecordListener(recorder: $recorder))->handle(event: new ObjectCreatedEvent(object: $object));
	}//end testAnotherEventFlushesNothing()
}//end class
