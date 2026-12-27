<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\BackgroundJob;

use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Notifications\BackgroundJob\ScheduledDedupedDispatch;
use OCA\OpenRegister\Notifications\BackgroundJob\ScheduledDedupeRetention;
use OCA\OpenRegister\Notifications\BackgroundJob\ScheduledFireFingerprint;
use OCA\OpenRegister\Notifications\BackgroundJob\ScheduledNotificationDelivery;
use OCA\OpenRegister\Notifications\BackgroundJob\ScheduledObjectSources;
use OCA\OpenRegister\Notifications\BackgroundJob\ScheduledRuleRun;
use OCA\OpenRegister\Notifications\BackgroundJob\ScheduledScanPass;
use OCA\OpenRegister\Notifications\BackgroundJob\ScheduledScanTables;
use OCA\OpenRegister\Notifications\Db\NotificationDedupeStateMapper;
use OCA\OpenRegister\Notifications\Service\Notification\AnnotationNotificationDispatcher;
use OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterEvaluator;
use OCP\IAppConfig;
use OCP\ICache;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * One pass over every schema's scheduled rules.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
class ScheduledScanPassTest extends TestCase {

	private SchemaMapperInterface&MockObject $schemas;

	private MagicObjectFinderInterface&MockObject $objects;

	private AnnotationNotificationDispatcher&MockObject $dispatcher;

	private NotificationDedupeStateMapper&MockObject $dedupe;

	private IAppConfig&MockObject $appConfig;

	private LoggerInterface&MockObject $logger;

	private ICache&MockObject $cache;

	protected function setUp(): void {
		parent::setUp();
		$this->schemas    = $this->createMock(SchemaMapperInterface::class);
		$this->objects    = $this->createMock(MagicObjectFinderInterface::class);
		$this->dispatcher = $this->createMock(AnnotationNotificationDispatcher::class);
		$this->dedupe     = $this->createMock(NotificationDedupeStateMapper::class);
		$this->appConfig  = $this->createMock(IAppConfig::class);
		$this->logger     = $this->createMock(LoggerInterface::class);
		$this->appConfig->method('getValueString')->willReturnArgument(2);
		$this->cache = $this->createMock(ICache::class);
		$this->cache->method('get')->willReturn(null);
	}//end setUp()

	public function testOnlyScheduledRulesOfAMinuteOrMoreAreFired(): void {
		$this->schemas->method('findAll')->willReturn([
			$this->schema(7, [
				'due' => ['trigger' => ['type' => 'scheduled', 'intervalSec' => 60]],
				'tooFast' => ['trigger' => ['type' => 'scheduled', 'intervalSec' => 30]],
				'onCreate' => ['trigger' => ['type' => 'created']],
			]),
			$this->schema(8, []),
			'not a schema',
		]);
		$object = new ObjectEntity();
		$object->setUuid('u-1');
		$object->setObject(['status' => 'open']);
		$this->objects->expects($this->once())->method('findBySchema')->with(7, $this->anything())->willReturn([$object]);
		$this->dispatcher->expects($this->once())->method('dispatch')
			->with($this->anything(), 'scheduled', ['notificationName' => 'due']);

		$this->cache->expects($this->once())->method('set');

		$this->pass()->scan();
	}//end testOnlyScheduledRulesOfAMinuteOrMoreAreFired()

	public function testWithoutAStateCacheNoRuleIsDue(): void {
		$this->schemas->method('findAll')->willReturn([
			$this->schema(7, ['due' => ['trigger' => ['type' => 'scheduled', 'intervalSec' => 60]]]),
		]);
		$this->objects->expects($this->never())->method('findBySchema');

		$this->pass(cache: false)->scan();
	}//end testWithoutAStateCacheNoRuleIsDue()

	public function testEveryPassEndsWithTheRetentionSweep(): void {
		$this->schemas->method('findAll')->willReturn([]);
		$this->dedupe->expects($this->once())->method('deleteSeenBefore');

		$this->pass()->scan();
	}//end testEveryPassEndsWithTheRetentionSweep()

	public function testAnUnreadableSchemaListIsLoggedAndEndsThePass(): void {
		$this->schemas->method('findAll')->willThrowException(new \RuntimeException('db down'));
		$this->logger->expects($this->once())->method('warning')
			->with('[ScheduledNotificationJob] schema list failed: db down');
		$this->dedupe->expects($this->never())->method('deleteSeenBefore');

		$this->pass()->scan();
	}//end testAnUnreadableSchemaListIsLoggedAndEndsThePass()

	private function schema(int $id, array $notifications): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setConfiguration(['x-openregister-notifications' => $notifications]);

		return $schema;
	}//end schema()

	private function pass(bool $cache=true): ScheduledScanPass {
		$delivery = new ScheduledNotificationDelivery($this->dispatcher, $this->dedupe, $this->appConfig, $this->logger);
		$sources  = new ScheduledObjectSources(
			new ScheduledScanTables($this->schemas, $this->objects),
			new ScheduledFilterEvaluator(logger: $this->logger)
		);

		return new ScheduledScanPass(
			sources: $sources,
			delivery: $delivery,
			ruleRun: new ScheduledRuleRun(
				sources: $sources,
				delivery: $delivery,
				fingerprints: new ScheduledFireFingerprint(),
				dispatch: new ScheduledDedupedDispatch(delivery: $delivery)
			),
			retention: new ScheduledDedupeRetention(delivery: $delivery),
			stateCache: ($cache === true ? $this->cache : null)
		);
	}//end pass()
}//end class
