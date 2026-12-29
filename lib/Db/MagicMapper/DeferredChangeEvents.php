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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterSchema;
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
	 * @param ObjectEventDeferral    $deferral  Whether this request defers.
	 * @param DeferredEventSnapshots $snapshots Where the state before the write is kept.
	 * @param DeferredEventQueue     $queue     Adds the job after the commit, with the acting user.
	 */
	public function __construct(
		private readonly ObjectEventDeferral $deferral,
		private readonly DeferredEventSnapshots $snapshots,
		private readonly DeferredEventQueue $queue,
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

		$change = new DeferredChange(action: 'updated', kept: $old, uuid: (string)$new->getUuid(), table: $table);
		return $this->handOff(change: $change, inline: $inline);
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

		$change = new DeferredChange(action: 'deleted', kept: $object, uuid: (string)$object->getUuid(), table: $table);
		return $this->handOff(change: $change, inline: $inline);
	}//end deleted()

	/**
	 * Keep the state and queue the job once the write commits.
	 *
	 * @param DeferredChange $change The action, the kept state, the uuid and the register and schema.
	 * @param callable       $inline The inline dispatch, for a queueing failure after the commit.
	 *
	 * @return bool True when handed off.
	 */
	private function handOff(DeferredChange $change, callable $inline): bool {
		if ($this->canHandOff(change: $change) === false) {
			return false;
		}

		try {
			$snapshotId = $this->snapshots->keep(object: $change->kept);
		} catch (Throwable $e) {
			$this->queue->logFallback(error: $e, uuid: $change->uuid);
			return false;
		}

		$this->queue->afterCommit(argument: $change->argument(snapshotId: $snapshotId), inline: $inline);

		return true;
	}//end handOff()

	/**
	 * Whether the change can be deferred: it has a uuid, and the queue, the deferral and the snapshots are available.
	 *
	 * @param DeferredChange $change The change.
	 *
	 * @return bool True when it can be handed off.
	 */
	private function canHandOff(DeferredChange $change): bool {
		if ($change->uuid === '' || $this->queue->available() === false || $this->deferral->defers() === false) {
			return false;
		}

		return $this->snapshots->available();
	}//end canHandOff()
}//end class
