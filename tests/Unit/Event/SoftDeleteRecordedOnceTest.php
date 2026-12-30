<?php

declare(strict_types=1);

/**
 * A soft delete yields one deletion record in activity and metrics.
 *
 * The normal delete dispatches the update that stamps `_deleted` and a soft
 * ObjectDeletedEvent; erasure, retention, merge, cascade and orphan clean-up
 * dispatch only the update. Each path records one "deleted" activity entry and
 * one delete metric, never an "updated" one as well.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Event
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 */

namespace OCA\OpenRegister\Tests\Unit\Event;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\SoftDeleteAnnouncements;
use OCA\OpenRegister\Notifications\Listener\ActivityEventListener;
use OCA\OpenRegister\Notifications\Service\ActivityService;
use OCA\OpenRegister\Search\Listener\ObjectMetricsListener;
use OCA\OpenRegister\Search\Service\MetricRecord;
use OCA\OpenRegister\Search\Service\MetricsService;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
class SoftDeleteRecordedOnceTest extends TestCase {

	/**
	 * Activity calls, as "<method> <uuid>".
	 *
	 * @var list<string>
	 */
	private array $activity = [];

	/**
	 * Metric types recorded, as "<type> <uuid>".
	 *
	 * @var list<string>
	 */
	private array $metrics = [];

	private ActivityEventListener $activityListener;

	private ObjectMetricsListener $metricsListener;

	protected function setUp(): void {
		parent::setUp();
		$activity = $this->createMock(originalClassName: ActivityService::class);
		foreach (['publishObjectUpdated', 'publishObjectDeleted'] as $method) {
			$activity->method($method)->willReturnCallback(
				function (ObjectEntity $object) use ($method): void {
					$this->activity[] = $method . ' ' . $object->getUuid();
				}
			);
		}

		$metrics = $this->createMock(originalClassName: MetricsService::class);
		$metrics->method('recordMetric')->willReturnCallback(
			function (MetricRecord $record): void {
				$this->metrics[] = $record->metricType . ' ' . $record->subject->entityId;
			}
		);

		$this->activityListener = new ActivityEventListener(activityService: $activity);
		$this->metricsListener  = new ObjectMetricsListener(
			metricsService: $metrics,
			userSession: $this->createMock(originalClassName: IUserSession::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end setUp()

	/**
	 * The normal soft delete (update, then soft delete event) records one deletion.
	 *
	 * @return void
	 */
	public function testUpdateThenSoftDeleteRecordsOneDeletion(): void {
		[$before, $after] = $this->softDeletion();

		$this->dispatch(event: new ObjectUpdatedEvent(newObject: $after, oldObject: $before));
		$this->dispatch(event: (new ObjectDeletedEvent(object: $after))->asSoft());

		$this->assertRecordedOnce(uuid: $after->getUuid());
	}//end testUpdateThenSoftDeleteRecordsOneDeletion()

	/**
	 * A soft delete event that arrives before its update (deferred to the commit) still records one deletion.
	 *
	 * @return void
	 */
	public function testSoftDeleteBeforeUpdateRecordsOneDeletion(): void {
		[$before, $after] = $this->softDeletion();

		$this->dispatch(event: (new ObjectDeletedEvent(object: $after))->asSoft());
		$this->dispatch(event: new ObjectUpdatedEvent(newObject: $after, oldObject: $before));

		$this->assertRecordedOnce(uuid: $after->getUuid());
	}//end testSoftDeleteBeforeUpdateRecordsOneDeletion()

	/**
	 * Erasure, retention, merge, cascade and orphan clean-up only dispatch the
	 * update; it records one deletion, not an update.
	 *
	 * @return void
	 */
	public function testUpdateAloneRecordsOneDeletion(): void {
		[$before, $after] = $this->softDeletion();

		$this->dispatch(event: new ObjectUpdatedEvent(newObject: $after, oldObject: $before));

		$this->assertRecordedOnce(uuid: $after->getUuid());
	}//end testUpdateAloneRecordsOneDeletion()

	/**
	 * Deleting the same object again after a restore is a second deletion, recorded again.
	 *
	 * @return void
	 */
	public function testASecondSoftDeleteIsRecordedAgain(): void {
		[$before, $after] = $this->softDeletion();
		$this->dispatch(event: new ObjectUpdatedEvent(newObject: $after, oldObject: $before));

		$again = clone $after;
		$again->setDeleted(['deletedBy' => 'admin', 'deletedAt' => '2026-12-28T13:00:00+00:00']);
		$this->dispatch(event: new ObjectUpdatedEvent(newObject: $again, oldObject: $before));

		$uuid = $after->getUuid();
		$this->assertSame(expected: ['publishObjectDeleted ' . $uuid, 'publishObjectDeleted ' . $uuid], actual: $this->activity);
		$this->assertSame(expected: [MetricsService::METRIC_OBJECT_DELETED . ' ' . $uuid, MetricsService::METRIC_OBJECT_DELETED . ' ' . $uuid], actual: $this->metrics);
	}//end testASecondSoftDeleteIsRecordedAgain()

	/**
	 * An ordinary update and a permanent delete keep their own records.
	 *
	 * @return void
	 */
	public function testOrdinaryUpdateAndPermanentDeleteAreUnchanged(): void {
		$object = $this->object();
		$this->dispatch(event: new ObjectUpdatedEvent(newObject: $object, oldObject: clone $object));
		$this->dispatch(event: new ObjectDeletedEvent(object: $object));

		$uuid = $object->getUuid();
		$this->assertSame(expected: ['publishObjectUpdated ' . $uuid, 'publishObjectDeleted ' . $uuid], actual: $this->activity);
		$this->assertSame(expected: [MetricsService::METRIC_OBJECT_UPDATED . ' ' . $uuid, MetricsService::METRIC_OBJECT_DELETED . ' ' . $uuid], actual: $this->metrics);
	}//end testOrdinaryUpdateAndPermanentDeleteAreUnchanged()

	/**
	 * An update of an object that was already deleted announces no new soft delete.
	 *
	 * @return void
	 */
	public function testUpdateOfADeletedObjectIsNoSoftDelete(): void {
		[, $after] = $this->softDeletion();

		$this->assertNull(actual: (new SoftDeleteAnnouncements(consumer: 'test'))->deletedObject(new ObjectUpdatedEvent(newObject: $after, oldObject: clone $after)));
		$this->assertNull(actual: (new SoftDeleteAnnouncements(consumer: 'test'))->deletedObject(new ObjectUpdatedEvent(newObject: $after)));
	}//end testUpdateOfADeletedObjectIsNoSoftDelete()

	/**
	 * Send an event to both listeners.
	 *
	 * @param \OCP\EventDispatcher\Event $event The event.
	 *
	 * @return void
	 */
	private function dispatch(\OCP\EventDispatcher\Event $event): void {
		$this->activityListener->handle($event);
		$this->metricsListener->handle($event);
	}//end dispatch()

	/**
	 * Assert one "deleted" activity entry and one delete metric for the object.
	 *
	 * @param string $uuid The object uuid.
	 *
	 * @return void
	 */
	private function assertRecordedOnce(string $uuid): void {
		$this->assertSame(expected: ['publishObjectDeleted ' . $uuid], actual: $this->activity);
		$this->assertSame(expected: [MetricsService::METRIC_OBJECT_DELETED . ' ' . $uuid], actual: $this->metrics);
	}//end assertRecordedOnce()

	/**
	 * An object as stored before a soft delete and as written by it.
	 *
	 * @return array{0: ObjectEntity, 1: ObjectEntity}
	 */
	private function softDeletion(): array {
		$before = $this->object();
		$after  = clone $before;
		$after->setDeleted(['deletedBy' => 'admin', 'deletedAt' => '2026-12-28T12:00:00+00:00', 'objectId' => $before->getUuid()]);

		return [$before, $after];
	}//end softDeletion()

	/**
	 * A stored object with a uuid of its own.
	 *
	 * @return ObjectEntity
	 */
	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid(sprintf('%08x-0000-4000-8000-%012x', random_int(0, 0xffffffff), random_int(0, 0xffffffffffff)));
		$object->setRegister('1');
		$object->setSchema('2');

		return $object;
	}//end object()
}//end class
