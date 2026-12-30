<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use OCA\OpenRegister\BackgroundJob\DeferredObjectEventJob;
use OCA\OpenRegister\BackgroundJob\Support\DeferredObjectEventActor;
use OCA\OpenRegister\BackgroundJob\Support\DeferredObjectEventLookup;
use OCA\OpenRegister\BackgroundJob\Support\DeferredObjectEventPlatform;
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
		$events = $this->createMock(originalClassName: IEventDispatcher::class);
		$events->method('dispatchTyped')->willReturnCallback(static function (object $event) use (&$seen): void {
			$seen[] = $event;
		});

		$objects = $this->createMock(originalClassName: MagicMapperInterface::class);
		$objects->method('find')->willReturn(new ObjectEntity());

		$job = new DeferredObjectEventJob(
			time: $this->createMock(originalClassName: ITimeFactory::class),
			lookup: new DeferredObjectEventLookup(
				catalog: new SchemaCatalog(
					registers: $this->createMock(originalClassName: RegisterMapperInterface::class),
					schemas: $this->createMock(originalClassName: SchemaMapperInterface::class),
					tables: $objects
				),
				snapshots: $this->createMock(originalClassName: DeferredEventSnapshots::class)
			),
			actor: new DeferredObjectEventActor(userSession: $this->createMock(originalClassName: IUserSession::class), userManager: $this->createMock(originalClassName: IUserManager::class)),
			platform: new DeferredObjectEventPlatform(eventDispatcher: $events, logger: new NullLogger())
		);

		$method = new \ReflectionMethod(DeferredObjectEventJob::class, 'run');
		$method->setAccessible(true);
		$method->invoke($job, $argument);

		return $seen;
	}//end dispatched()

	public function testAQuietWritesDeferredEventIsQuiet(): void {
		$seen = $this->dispatched(argument: ['uuid' => 'u-1', 'action' => 'created', 'quiet' => true]);

		$this->assertCount(expectedCount: 1, haystack: $seen);
		$this->assertInstanceOf(expected: ObjectCreatedEvent::class, actual: $seen[0]);
		$this->assertTrue(condition: $seen[0]->isQuiet());
		$this->assertFalse(condition: (new QuietWrites())->active(), message: 'the job closes the scope after the dispatch');
	}

	public function testAnOrdinaryDeferredEventIsNotQuiet(): void {
		$seen = $this->dispatched(argument: ['uuid' => 'u-1', 'action' => 'created']);

		$this->assertCount(expectedCount: 1, haystack: $seen);
		$this->assertFalse(condition: $seen[0]->isQuiet());
	}
}
