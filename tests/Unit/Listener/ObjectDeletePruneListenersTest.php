<?php

/**
 * The listeners that remove what belongs to an object (notes and tasks, watchers,
 * read state) act on a permanent delete only.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-events/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Kernel\Contracts\Core\ReadNoticeClearingInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectFollowsInterface;
use OCA\OpenRegister\Listener\ObjectCleanupListener;
use OCA\OpenRegister\Listener\ReadStatePruneListener;
use OCA\OpenRegister\Listener\WatcherPruneListener;
use OCA\OpenRegister\Service\Deferral\ListenerDeferralInterface;
use OCA\OpenRegister\Service\Interaction\ReadStateServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectRelationCleanupServiceInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Runs the three prune listeners on one delete event and records what each removed.
 */
class ObjectDeletePruneListenersTest extends TestCase {

	/**
	 * What the listeners removed, as "<what>: <uuid>".
	 *
	 * @var array<int, string>
	 */
	private array $removed = [];

	/**
	 * Hand one delete event to the notes, watcher and read-state listeners.
	 *
	 * @param ObjectDeletedEvent $event The delete.
	 *
	 * @return void
	 */
	private function deliver(ObjectDeletedEvent $event): void {
		$deferral = $this->createMock(ListenerDeferralInterface::class);
		$deferral->method('isDeferralEnabled')->willReturn(false);
		$notes = $this->createMock(ObjectRelationCleanupServiceInterface::class);
		$notes->method('cleanup')->willReturnCallback(function (string $objectUuid): void {
			$this->removed[] = 'notes: ' . $objectUuid;
		});
		$watchers = $this->createMock(ObjectFollowsInterface::class);
		$watchers->method('cleanupForObject')->willReturnCallback(function (string $objectUuid): int {
			$this->removed[] = 'watchers: ' . $objectUuid;
			return 1;
		});
		$readState = $this->createMock(ReadStateServiceInterface::class);
		$readState->method('cleanupForObject')->willReturnCallback(function (string $objectUuid): int {
			$this->removed[] = 'read state: ' . $objectUuid;
			return 1;
		});
		$logger = $this->createMock(LoggerInterface::class);

		$listeners = [
			new ObjectCleanupListener(deferral: $deferral, cleanup: $notes, logger: $logger),
			new WatcherPruneListener(watchers: $watchers, logger: $logger),
			new ReadStatePruneListener(readState: $readState, clearing: $this->createMock(ReadNoticeClearingInterface::class), logger: $logger),
		];
		foreach ($listeners as $listener) {
			$listener->handle($event);
		}
	}//end deliver()

	/**
	 * An object with the given uuid.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return ObjectEntity
	 */
	private function object(string $uuid): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);

		return $object;
	}//end object()

	/**
	 * A soft delete removes nothing, so a restore finds the notes and watchers still there.
	 *
	 * @spec openspec/specs/object-events/spec.md#scenario-a-restored-object-keeps-its-notes-and-watchers
	 *
	 * @return void
	 */
	public function testASoftDeleteLeavesNotesWatchersAndReadState(): void {
		$event = (new ObjectDeletedEvent(object: $this->object(uuid: 'zaak-1')))->asSoft();

		$this->deliver(event: $event);

		$this->assertTrue($event->isSoft());
		$this->assertSame([], $this->removed);
	}//end testASoftDeleteLeavesNotesWatchersAndReadState()

	/**
	 * A permanent delete is announced as not soft and removes the object's notes, watchers and read state.
	 *
	 * @spec openspec/specs/object-events/spec.md#scenario-a-permanent-delete-prunes
	 *
	 * @return void
	 */
	public function testAPermanentDeletePrunesNotesWatchersAndReadState(): void {
		$event = new ObjectDeletedEvent(object: $this->object(uuid: 'zaak-2'));

		$this->deliver(event: $event);

		$this->assertFalse($event->isSoft());
		$this->assertSame(['notes: zaak-2', 'watchers: zaak-2', 'read state: zaak-2'], $this->removed);
	}//end testAPermanentDeletePrunesNotesWatchersAndReadState()
}//end class
