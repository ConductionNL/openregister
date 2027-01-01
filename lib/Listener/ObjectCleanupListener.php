<?php

/**
 * ObjectCleanupListener
 *
 * Listens for ObjectDeletedEvent and cleans up associated notes, tasks,
 * email links, calendar event links, contact links, and deck card links.
 *
 * Post-event listener, so the work is DEFERRED by default (see
 * openspec/changes/archive/2026-12-05-object-event-sync-async-split): the cleanup spans a full
 * CalDAV calendar walk and vCard/VEVENT rewrites, none of which the deleting
 * request needs to wait for. The listener itself now only buffers one entry
 * per deleted object onto ListenerDeferralService; the real work runs in
 * ObjectCleanupJob under the forwarded actor.
 *
 * Setting `openregister/listenerDeferral` to `inline` restores the previous
 * synchronous behaviour — the identical ObjectRelationCleanupService call,
 * executed in-request.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Listener
 * @package   OCA\OpenRegister\Listener
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\BackgroundJob\JobHandles;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Service\Deferral\ListenerDeferralInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectRelationCleanupServiceInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;

/**
 * ObjectCleanupListener cleans up all entity relations when an object is deleted.
 *
 * Handles ObjectDeletedEvent by cleaning up:
 * (a) Notes (comments)
 * (b) CalDAV tasks
 * (c) Email links
 * (d) Calendar event links (unlink, not delete)
 * (e) Contact links (unlink vCard properties + delete DB records)
 * (f) Deck card links
 *
 * Failures in one entity type do not block cleanup of other types, and a
 * failure of the cleanup itself is logged, never thrown: the deletion is
 * already committed when the event fires.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @template-implements IEventListener<ObjectDeletedEvent>
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
class ObjectCleanupListener implements IEventListener {
	/**
	 * Constructor.
	 *
	 * @param ListenerDeferralInterface $deferral Buffers the entry and enqueues the chunk job.
	 * @param ObjectRelationCleanupServiceInterface $cleanup Shared cleanup, used by the inline fallback.
	 * @param LoggerInterface $logger Records a cleanup that failed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function __construct(
		private readonly ListenerDeferralInterface $deferral,
		private readonly ObjectRelationCleanupServiceInterface $cleanup,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Handle the ObjectDeletedEvent.
	 *
	 * Buffers the deleted object's identity for ObjectCleanupJob. The entry
	 * carries register and schema alongside the uuid so the job's re-create
	 * guard can target one magic table instead of a cross-table UUID scan.
	 *
	 * @param Event $event The event to handle
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-event-listener-isolation-must-prevent-cascading-failures
	 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md#requirement-test-all-backgroundjob-command-cron-and-listener-classes
	 */
	#[\Override]
	public function handle(Event $event): void {
		if (self::isPermanentDelete(event: $event) === false) {
			return;
		}

		$this->cleanupNowOrDeferred(object: $event->getObject());
	}//end handle()

	/**
	 * Clean up after the deleted object now, or queue it when deferral is on; a failure is logged.
	 *
	 * @param ObjectEntity $object The permanently deleted object.
	 *
	 * @return void
	 */
	private function cleanupNowOrDeferred(ObjectEntity $object): void {
		try {
			if ($this->deferral->isDeferralEnabled() === false) {
				$this->cleanup->cleanup(objectUuid: (string)$object->getUuid());
				return;
			}

			$this->deferCleanup(object: $object);
		} catch (\Exception $failure) {
			$this->logCleanupFailure(objectUuid: (string)$object->getUuid(), failure: $failure);
		}
	}//end cleanupNowOrDeferred()

	/**
	 * Whether an event is the permanent delete of an object with a uuid. A soft-deleted object can be
	 * restored with its notes, tasks and links, so they go with the permanent delete.
	 *
	 * @param Event $event The event.
	 *
	 * @return bool
	 *
	 * @psalm-assert-if-true ObjectDeletedEvent $event
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	private static function isPermanentDelete(Event $event): bool {
		return $event instanceof ObjectDeletedEvent
			&& (string) $event->getObject()->getUuid() !== ''
			&& $event->isSoft() === false;
	}//end isPermanentDelete()

	/**
	 * Log a cleanup that failed, without undoing the committed deletion.
	 *
	 * @param string     $objectUuid The deleted object's uuid.
	 * @param \Exception $failure    What the cleanup or the deferral threw.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-event-listener-isolation-must-prevent-cascading-failures
	 */
	private function logCleanupFailure(string $objectUuid, \Exception $failure): void {
		$this->logger->error(
			message: '[ObjectCleanupListener] Cleaning up a deleted object\'s relations failed',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'objectUuid' => $objectUuid,
				'error' => $failure->getMessage(),
			]
		);
	}//end logCleanupFailure()

	/**
	 * Buffer the deleted object's identity for ObjectCleanupJob, coalesced on its uuid.
	 *
	 * @param ObjectEntity $object The deleted object; its uuid is non-empty.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	private function deferCleanup(ObjectEntity $object): void {
		$objectUuid = (string)$object->getUuid();
		$this->deferral->defer(
			jobClass: JobHandles::OBJECT_CLEANUP,
			entry: [
				'uuid' => $objectUuid,
				'register' => (string)$object->getRegister(),
				'schema' => (string)$object->getSchema(),
			],
			dedupeKey: $objectUuid
		);
	}//end deferCleanup()
}//end class
