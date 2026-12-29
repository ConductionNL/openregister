<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\BackgroundJob;

use DateTimeImmutable;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Notifications\BackgroundJob\ScheduledDedupedDispatch;
use OCA\OpenRegister\Notifications\BackgroundJob\ScheduledFire;
use OCA\OpenRegister\Notifications\BackgroundJob\ScheduledFireFingerprint;
use OCA\OpenRegister\Notifications\BackgroundJob\ScheduledNotificationDelivery;
use OCA\OpenRegister\Notifications\BackgroundJob\ScheduledObjectSources;
use OCA\OpenRegister\Notifications\BackgroundJob\ScheduledRuleRun;
use OCA\OpenRegister\Notifications\BackgroundJob\ScheduledScanTables;
use OCA\OpenRegister\Notifications\Db\NotificationDedupeStateMapper;
use OCA\OpenRegister\Notifications\Service\Notification\AnnotationNotificationDispatcher;
use OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterEvaluator;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * One due scheduled rule walked over its schema's objects.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
class ScheduledRuleRunTest extends TestCase {

	private MagicObjectFinderInterface&MockObject $objects;

	private AnnotationNotificationDispatcher&MockObject $dispatcher;

	private NotificationDedupeStateMapper&MockObject $dedupe;

	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		parent::setUp();
		$this->objects    = $this->createMock(MagicObjectFinderInterface::class);
		$this->dispatcher = $this->createMock(AnnotationNotificationDispatcher::class);
		$this->dedupe     = $this->createMock(NotificationDedupeStateMapper::class);
		$this->logger     = $this->createMock(LoggerInterface::class);
	}//end setUp()

	public function testOnlyObjectsMatchingTheFilterAreDispatched(): void {
		$this->objects->expects($this->once())->method('findBySchema')
			->with(7, null, null, ['_rbac' => false, '_multitenancy' => false])
			->willReturn([$this->object('u-1', 'open'), $this->object('u-2', 'closed'), 'not an object']);
		$this->dispatcher->expects($this->once())->method('dispatch')
			->with($this->callback(static fn (ObjectEntity $object): bool => $object->getUuid() === 'u-1'), 'scheduled', ['notificationName' => 'due']);

		$fire = $this->fireRule(filter: ['status' => 'open']);

		$this->assertSame(1, $fire->matched);
		$this->assertSame(1, $fire->dispatched);
	}//end testOnlyObjectsMatchingTheFilterAreDispatched()

	public function testAMatchingObjectWithoutUuidIsSkipped(): void {
		$this->objects->method('findBySchema')->willReturn([$this->object('', 'open')]);
		$this->dispatcher->expects($this->never())->method('dispatch');
		$this->dedupe->expects($this->never())->method('findByKey');

		$fire = $this->fireRule(filter: []);

		$this->assertSame(1, $fire->matched);
		$this->assertSame(0, $fire->dispatched);
	}//end testAMatchingObjectWithoutUuidIsSkipped()

	public function testUnreadableObjectsAreLoggedAndNothingIsDispatched(): void {
		$this->objects->method('findBySchema')->willThrowException(new \RuntimeException('table gone'));
		$this->dispatcher->expects($this->never())->method('dispatch');
		$this->logger->expects($this->once())->method('warning')
			->with('[ScheduledNotificationJob] findBySchema(7, "due") failed: table gone');

		$this->assertSame(0, $this->fireRule(filter: [])->matched);
	}//end testUnreadableObjectsAreLoggedAndNothingIsDispatched()

	public function testTheRunIsLoggedWithItsCounts(): void {
		$this->objects->method('findBySchema')->willReturn([$this->object('u-1', 'open')]);
		$this->logger->expects($this->once())->method('info')
			->with('[ScheduledNotificationJob] fired "due" on schema 7: matched=1 dispatched=1 deduped=0 of 1');

		$this->fireRule(filter: []);
	}//end testTheRunIsLoggedWithItsCounts()

	private function object(string $uuid, string $status): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setObject(['status' => $status]);

		return $object;
	}//end object()

	private function fireRule(array $filter): ScheduledFire {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setProperties(['status' => ['type' => 'string']]);
		$trigger = ['type' => 'scheduled', 'intervalSec' => 60];
		if ($filter !== []) {
			$trigger['filter'] = $filter;
		}

		$fire     = new ScheduledFire(schema: $schema, name: 'due', trigger: $trigger, nowDt: new DateTimeImmutable('2027-03-16T06:00:00Z'));
		$delivery = new ScheduledNotificationDelivery($this->dispatcher, $this->dedupe, $this->createMock(IAppConfig::class), $this->logger);
		$run      = new ScheduledRuleRun(
			sources: new ScheduledObjectSources(
				new ScheduledScanTables($this->createMock(SchemaMapperInterface::class), $this->objects),
				new ScheduledFilterEvaluator(logger: $this->logger)
			),
			delivery: $delivery,
			fingerprints: new ScheduledFireFingerprint(),
			dispatch: new ScheduledDedupedDispatch(delivery: $delivery)
		);
		$run->fire(fire: $fire);

		return $fire;
	}//end fireRule()
}//end class
