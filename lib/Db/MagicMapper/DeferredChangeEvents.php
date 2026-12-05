<?php

/**
 * Hand an object's updated or deleted event to a background job, with the state before the write.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Db
 * @package   OCA\OpenRegister\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md#requirement-an-update-or-delete-event-can-run-after-the-response-with-the-state-before-the-write
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\BackgroundJob\JobHandles;
use OCA\OpenRegister\Db\AfterCommitQueue;
use OCA\OpenRegister\Db\DeferredEventSnapshots;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterSchema;
use OCP\BackgroundJob\IJobList;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The updated and deleted halves of the object-event deferral.
 *
 * The created event already moves to `DeferredObjectEventJob` when the instance
 * opts in (`defer_object_events`). An updated event needs the object as it was
 * and a deleted event the object that is gone; neither can be re-read by the job,
 * so the state is kept in `DeferredEventSnapshots` inside the write's transaction
 * and the job argument carries only the snapshot id.
 *
 * Each method answers false, meaning "dispatch it inline yourself", whenever the
 * deferral does not apply or cannot be set up, so a failure degrades to the
 * inline behaviour, never to a lost event. Drafts are always answered inline,
 * as for the created event.
 *
 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md#requirement-an-update-or-delete-event-can-run-after-the-response-with-the-state-before-the-write
 */
final class DeferredChangeEvents {

	/**
	 * Constructor.
	 *
	 * @param ObjectEventDeferral    $deferral    Whether this request defers.
	 * @param DeferredEventSnapshots $snapshots   Where the state before the write is kept.
	 * @param IJobList|null          $jobList     The job list, null when it cannot be had.
	 * @param IUserSession           $userSession The acting user, who travels with the job.
	 * @param LoggerInterface        $logger      For a deferral that falls back to inline.
	 */
	public function __construct(
		private readonly ObjectEventDeferral $deferral,
		private readonly DeferredEventSnapshots $snapshots,
		private readonly ?IJobList $jobList,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Defer an updated event.
	 *
	 * @param ObjectEntity   $new    The object after the write.
	 * @param ObjectEntity   $old    The object before the write.
	 * @param RegisterSchema $table  Its register and schema.
	 * @param callable       $inline Dispatches the event inline; called when queueing fails after the commit.
	 *
	 * @return bool True when the event was handed off and must NOT be dispatched inline.
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md#requirement-an-update-or-delete-event-can-run-after-the-response-with-the-state-before-the-write
	 */
	public function updated(ObjectEntity $new, ObjectEntity $old, RegisterSchema $table, callable $inline): bool {
		if ($new->isDraft() === true || $old->isDraft() === true) {
			return false;
		}

		return $this->handOff(action: 'updated', kept: $old, uuid: (string)$new->getUuid(), table: $table, inline: $inline);
	}//end updated()

	/**
	 * Defer a deleted event.
	 *
	 * @param ObjectEntity   $object The object that was deleted.
	 * @param RegisterSchema $table  Its register and schema.
	 * @param callable       $inline Dispatches the event inline; called when queueing fails after the commit.
	 *
	 * @return bool True when the event was handed off and must NOT be dispatched inline.
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md#requirement-an-update-or-delete-event-can-run-after-the-response-with-the-state-before-the-write
	 */
	public function deleted(ObjectEntity $object, RegisterSchema $table, callable $inline): bool {
		if ($object->isDraft() === true) {
			return false;
		}

		return $this->handOff(action: 'deleted', kept: $object, uuid: (string)$object->getUuid(), table: $table, inline: $inline);
	}//end deleted()

	/**
	 * Keep the state and queue the job once the write commits.
	 *
	 * @param string         $action 'updated' or 'deleted'.
	 * @param ObjectEntity   $kept   The state the job hands to the listeners as the old or deleted object.
	 * @param string         $uuid   The object's uuid.
	 * @param RegisterSchema $table  Its register and schema.
	 * @param callable       $inline The inline dispatch, for a queueing failure after the commit.
	 *
	 * @return bool True when handed off.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AfterCommitQueue is the write transaction's ambient queue; a static call is how every writer reaches it.
	 */
	private function handOff(string $action, ObjectEntity $kept, string $uuid, RegisterSchema $table, callable $inline): bool {
		if ($uuid === '' || $this->jobList === null || $this->deferral->defers() === false) {
			return false;
		}

		if ($this->snapshots->available() === false) {
			return false;
		}

		try {
			$snapshotId = $this->snapshots->keep(object: $kept);
		} catch (Throwable $e) {
			$this->logFallback(error: $e, uuid: $uuid);
			return false;
		}

		$argument = [
			'uuid' => $uuid,
			'registerId' => (int)($table->register->getId() ?? 0),
			'schemaId' => (int)($table->schema->getId() ?? 0),
			'action' => $action,
			'snapshot' => $snapshotId,
			// A job has no session and reads are organisation-filtered against
			// the session user: without the actor every listener sees nothing.
			'user' => ($this->userSession->getUser()?->getUID() ?? ''),
		];

		$jobList = $this->jobList;
		AfterCommitQueue::defer(function () use ($jobList, $argument, $inline, $uuid): void {
			try {
				$jobList->add(JobHandles::DEFERRED_OBJECT_EVENT, $argument);
			} catch (Throwable $e) {
				$this->logFallback(error: $e, uuid: $uuid);
				$inline();
			}
		});

		return true;
	}//end handOff()

	/**
	 * Log that a deferral falls back to the inline dispatch.
	 *
	 * @param Throwable $error The failure.
	 * @param string    $uuid  The object's uuid.
	 *
	 * @return void
	 */
	private function logFallback(Throwable $error, string $uuid): void {
		$this->logger->warning(
			message: '[MagicMapper] Could not defer an object event; dispatching inline instead: ' . $error->getMessage(),
			context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $uuid]
		);
	}//end logFallback()
}//end class
