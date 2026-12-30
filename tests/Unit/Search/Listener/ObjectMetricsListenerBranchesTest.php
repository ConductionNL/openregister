<?php

/**
 * The branches of ObjectMetricsListener its main test does not reach.
 *
 * MetricsService::recordMetric() swallows an \Exception itself, so the listener's own
 * catch only runs for an \Error out of the service or a failure while the listener
 * builds the record (the user session). Both must be logged, never thrown.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Search\Listener\ObjectMetricsListener;
use OCA\OpenRegister\Search\Service\MetricRecord;
use OCA\OpenRegister\Search\Service\MetricsService;
use OCP\EventDispatcher\Event;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Search\Listener\ObjectMetricsListener::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Event\AbstractObjectEntityEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\ObjectUpdatedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\MetricOutcome::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\MetricRecord::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\MetricSubject::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Event\ObjectCreatedEvent::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Event\ObjectDeletedEvent::class)]
final class ObjectMetricsListenerBranchesTest extends TestCase {

	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('obj-uuid-7');
		$object->setRegister('5');
		$object->setSchema('9');

		return $object;
	}//end object()

	public function testAnotherEventRecordsAndLogsNothing(): void {
		$metrics = $this->createMock(MetricsService::class);
		$metrics->expects($this->never())->method('recordMetric');
		$session = $this->createMock(IUserSession::class);
		$session->expects($this->never())->method('getUser');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		(new ObjectMetricsListener($metrics, $session, $logger))->handle(new Event());
	}//end testAnotherEventRecordsAndLogsNothing()

	public function testAnErrorOutOfTheServiceIsLoggedWithItsMetricTypeNotThrown(): void {
		$metrics = $this->createMock(MetricsService::class);
		$metrics->method('recordMetric')->willThrowException(new \TypeError('bad row'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[ObjectMetricsListener] Failed to record CRUD metric',
			$this->callback(
				static fn (array $context): bool => $context['metric_type'] === MetricsService::METRIC_OBJECT_UPDATED
					&& $context['error'] === 'bad row'
					&& isset($context['file'], $context['line'])
			)
		);

		$listener = new ObjectMetricsListener($metrics, $this->createMock(IUserSession::class), $logger);
		$listener->handle(new ObjectUpdatedEvent(newObject: $this->object()));
	}//end testAnErrorOutOfTheServiceIsLoggedWithItsMetricTypeNotThrown()

	public function testAFailingUserSessionIsLoggedAndNothingIsRecorded(): void {
		$metrics = $this->createMock(MetricsService::class);
		$metrics->expects($this->never())->method('recordMetric');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willThrowException(new \RuntimeException('session gone'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->anything(),
			$this->callback(
				static fn (array $context): bool => $context['metric_type'] === MetricsService::METRIC_OBJECT_DELETED
					&& $context['error'] === 'session gone'
			)
		);

		(new ObjectMetricsListener($metrics, $session, $logger))->handle(new ObjectDeletedEvent(object: $this->object()));
	}//end testAFailingUserSessionIsLoggedAndNothingIsRecorded()

	public function testAnAnonymousWriteIsRecordedWithoutAUser(): void {
		$recorded = null;
		$metrics  = $this->createMock(MetricsService::class);
		$metrics->expects($this->once())->method('recordMetric')->willReturnCallback(
			static function (MetricRecord $record) use (&$recorded): void {
				$recorded = $record;
			}
		);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		(new ObjectMetricsListener($metrics, $session, $logger))->handle(new ObjectCreatedEvent(object: $this->object()));

		$this->assertInstanceOf(MetricRecord::class, $recorded);
		$this->assertSame(MetricsService::METRIC_OBJECT_CREATED, $recorded->metricType);
		$this->assertNull($recorded->subject->userId);
		$this->assertSame('obj-uuid-7', $recorded->subject->entityId);
		$this->assertSame('object', $recorded->subject->entityType);
		$this->assertSame('success', $recorded->outcome->status);
		$this->assertSame(['register' => '5', 'schema' => '9'], $recorded->metadata);
	}//end testAnAnonymousWriteIsRecordedWithoutAUser()
}//end class
