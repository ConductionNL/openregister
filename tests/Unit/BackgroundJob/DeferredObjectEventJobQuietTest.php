<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use OCA\OpenRegister\BackgroundJob\DeferredObjectEventJob;
use OCA\OpenRegister\BackgroundJob\Support\DeferredObjectEventActor;
use OCA\OpenRegister\BackgroundJob\Support\DeferredObjectEventInputs;
use OCA\OpenRegister\BackgroundJob\Support\DeferredObjectEventLookup;
use OCA\OpenRegister\BackgroundJob\Support\DeferredObjectEventPlatform;
use OCA\OpenRegister\BackgroundJob\Support\DeferredObjectEventServices;
use OCA\OpenRegister\Db\MagicMapper\DeferredEventSnapshots;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Kernel\Contracts\Objects\QuietWrites;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * A deferred event of a quiet write is dispatched quiet; any other stays as it was.
 *
 * @spec openspec/changes/flow-runs-can-suppress-events/specs/object-events/spec.md
 */
class DeferredObjectEventJobQuietTest extends TestCase {

	/**
	 * Run the job for a created event and return what it dispatched.
	 *
	 * @param array<string, mixed> $argument The job argument.
	 *
	 * @return array<int, object>
	 */
	private function dispatched(array $argument): array {
		$seen = [];
		$events = $this->createMock(IEventDispatcher::class);
		$events->method('dispatchTyped')->willReturnCallback(static function (object $event) use (&$seen): void {
			$seen[] = $event;
		});

		$objects = $this->createMock(MagicMapperInterface::class);
		$objects->method('find')->willReturn(new ObjectEntity());

		$job = new DeferredObjectEventJob(
			$this->createMock(ITimeFactory::class),
			new DeferredObjectEventServices(
				inputs: new DeferredObjectEventInputs(
					lookup: new DeferredObjectEventLookup(
						catalog: new SchemaCatalog(
							registers: $this->createMock(RegisterMapperInterface::class),
							schemas: $this->createMock(SchemaMapperInterface::class),
							tables: $objects
						),
						snapshots: $this->createMock(DeferredEventSnapshots::class)
					),
					actor: new DeferredObjectEventActor($this->createMock(IUserSession::class), $this->createMock(IUserManager::class))
				),
				platform: new DeferredObjectEventPlatform($events, new NullLogger())
			)
		);

		$method = new \ReflectionMethod(DeferredObjectEventJob::class, 'run');
		$method->setAccessible(true);
		$method->invoke($job, $argument);

		return $seen;
	}//end dispatched()

	public function testAQuietWritesDeferredEventIsQuiet(): void {
		$seen = $this->dispatched(['uuid' => 'u-1', 'action' => 'created', 'quiet' => true]);

		$this->assertCount(1, $seen);
		$this->assertInstanceOf(ObjectCreatedEvent::class, $seen[0]);
		$this->assertTrue($seen[0]->isQuiet());
		$this->assertFalse((new QuietWrites())->active(), 'the job closes the scope after the dispatch');
	}

	public function testAnOrdinaryDeferredEventIsNotQuiet(): void {
		$seen = $this->dispatched(['uuid' => 'u-1', 'action' => 'created']);

		$this->assertCount(1, $seen);
		$this->assertFalse($seen[0]->isQuiet());
	}
}
