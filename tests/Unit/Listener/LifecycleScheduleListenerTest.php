<?php

/**
 * Unit tests for LifecycleScheduleListener.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Listener\LifecycleScheduleListener;
use OCA\OpenRegister\Service\Lifecycle\LifecycleScheduleReconciler;
use OCA\OpenRegister\Service\Lifecycle\LifecycleScheduleWrite;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Every create and update reconciles the object's `firesAt` timers, and a failure never reaches the write.
 *
 * @spec openspec/changes/scheduled-lifecycle-transition/specs/object-lifecycle/spec.md#requirement-a-lifecycle-transition-may-fire-when-a-named-date-property-passes
 */
class LifecycleScheduleListenerTest extends TestCase {

	/** @var SchemaMapperInterface&MockObject */
	private SchemaMapperInterface $schemas;

	/** @var LifecycleScheduleReconciler&MockObject */
	private LifecycleScheduleReconciler $reconciler;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	private LifecycleScheduleListener $listener;

	protected function setUp(): void {
		parent::setUp();
		$this->schemas = $this->createMock(originalClassName: SchemaMapperInterface::class);
		$this->reconciler = $this->createMock(originalClassName: LifecycleScheduleReconciler::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
		$this->listener = new LifecycleScheduleListener(schemaMapper: $this->schemas, reconciler: $this->reconciler, logger: $this->logger);
	}//end setUp()

	private function object(string $schema = '12'): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('round-1');
		$object->setSchema($schema);
		$object->setObject(['status' => 'booking-open']);

		return $object;
	}//end object()

	/**
	 * @param array<string, mixed>|null $annotation
	 */
	private function schema(?array $annotation): void {
		$schema = new Schema();
		$configuration = [];
		if ($annotation !== null) {
			$configuration['x-openregister-lifecycle'] = $annotation;
		}

		$schema->setConfiguration($configuration);
		$schema->setProperties(['bookingClosesAt' => ['type' => 'string', 'format' => 'date-time']]);
		$this->schemas->method('find')->willReturn($schema);
	}//end schema()

	/**
	 * @return array<string, array{0: callable(ObjectEntity): Event}>
	 */
	public static function writes(): array {
		return [
			'create' => [static fn (ObjectEntity $object): Event => new ObjectCreatedEvent(object: $object)],
			'update' => [static fn (ObjectEntity $object): Event => new ObjectUpdatedEvent(newObject: $object, oldObject: null)],
		];
	}//end writes()

	#[\PHPUnit\Framework\Attributes\DataProvider('writes')]
	public function testAWriteReconcilesTheObjectAgainstItsLifecycle(callable $event): void {
		$annotation = ['field' => 'status', 'transitions' => ['close-booking' => ['from' => ['booking-open'], 'to' => 'booking-closed', 'firesAt' => 'bookingClosesAt']]];
		$this->schema(annotation: $annotation);
		$this->reconciler->expects(self::once())
			->method('reconcile')
			->with(
				self::callback(callback: static fn (LifecycleScheduleWrite $write): bool => $write->object->getUuid() === 'round-1'
					&& $write->annotation === $annotation
					&& $write->properties === ['bookingClosesAt' => ['type' => 'string', 'format' => 'date-time']])
			);

		$this->listener->handle($event($this->object()));
	}//end testAWriteReconcilesTheObjectAgainstItsLifecycle()

	public function testADeletedObjectHasItsLifecycleTimersCancelled(): void {
		$this->schemas->expects(self::never())->method('find');
		$this->reconciler->expects(self::never())->method('reconcile');
		$this->reconciler->expects(self::once())
			->method('cancelAll')
			->with(self::callback(callback: static fn (ObjectEntity $object): bool => $object->getUuid() === 'round-1'), self::isInstanceOf(className: \DateTimeImmutable::class));

		$this->listener->handle(new ObjectDeletedEvent(object: $this->object()));
	}//end testADeletedObjectHasItsLifecycleTimersCancelled()

	public function testAFailedCancellationIsLoggedAndNeverReachesTheDelete(): void {
		$this->reconciler->method('cancelAll')->willThrowException(new RuntimeException('database gone'));
		$this->logger->expects(self::once())->method('warning');

		$this->listener->handle(new ObjectDeletedEvent(object: $this->object()));
	}//end testAFailedCancellationIsLoggedAndNeverReachesTheDelete()

	public function testASchemaWithoutALifecycleIsLeftAlone(): void {
		$this->schema(annotation: null);
		$this->reconciler->expects(self::never())->method('reconcile');

		$this->listener->handle(new ObjectUpdatedEvent(newObject: $this->object(), oldObject: null));
	}//end testASchemaWithoutALifecycleIsLeftAlone()

	public function testAnObjectWithoutASchemaIsLeftAlone(): void {
		$this->schemas->expects(self::never())->method('find');

		$this->listener->handle(new ObjectCreatedEvent(object: $this->object(schema: '')));
	}//end testAnObjectWithoutASchemaIsLeftAlone()

	public function testAFailureIsLoggedAndNeverReachesTheWrite(): void {
		$this->schema(annotation: ['field' => 'status', 'transitions' => []]);
		$this->reconciler->method('reconcile')->willThrowException(new RuntimeException('database gone'));
		$this->logger->expects(self::once())
			->method('warning')
			->with(self::stringContains(string: 'were not reconciled'), self::callback(callback: static fn (array $context): bool => $context['reason'] === 'database gone'));

		$this->listener->handle(new ObjectUpdatedEvent(newObject: $this->object(), oldObject: null));
	}//end testAFailureIsLoggedAndNeverReachesTheWrite()

	public function testASchemaIsReadOncePerBulkWrite(): void {
		$this->schemas = $this->createMock(originalClassName: SchemaMapperInterface::class);
		$schema = new Schema();
		$schema->setConfiguration([]);
		$this->schemas->expects(self::once())->method('find')->willReturn($schema);
		$this->reconciler->expects(self::never())->method('reconcile');
		$listener = new LifecycleScheduleListener(schemaMapper: $this->schemas, reconciler: $this->reconciler, logger: $this->logger);

		$listener->handle(new ObjectCreatedEvent(object: $this->object()));
		$listener->handle(new ObjectCreatedEvent(object: $this->object()));
		$listener->handle(new ObjectUpdatedEvent(newObject: $this->object(), oldObject: null));
	}//end testASchemaIsReadOncePerBulkWrite()

	public function testACachedLifecycleStillReconcilesEveryWrite(): void {
		$annotation = ['field' => 'status', 'transitions' => []];
		$this->schemas = $this->createMock(originalClassName: SchemaMapperInterface::class);
		$schema = new Schema();
		$schema->setConfiguration(['x-openregister-lifecycle' => $annotation]);
		$schema->setProperties(['bookingClosesAt' => ['type' => 'string']]);
		$this->schemas->expects(self::once())->method('find')->willReturn($schema);
		$this->reconciler->expects(self::exactly(count: 2))
			->method('reconcile')
			->with(self::callback(callback: static fn (LifecycleScheduleWrite $write): bool => $write->annotation === $annotation && $write->properties === ['bookingClosesAt' => ['type' => 'string']]));
		$listener = new LifecycleScheduleListener(schemaMapper: $this->schemas, reconciler: $this->reconciler, logger: $this->logger);

		$listener->handle(new ObjectCreatedEvent(object: $this->object()));
		$listener->handle(new ObjectUpdatedEvent(newObject: $this->object(), oldObject: null));
	}//end testACachedLifecycleStillReconcilesEveryWrite()
}//end class
