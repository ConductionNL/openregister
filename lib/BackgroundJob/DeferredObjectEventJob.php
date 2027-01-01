<?php

/**
 * Dispatch an object lifecycle event after the write that caused it committed.
 *
 * `ObjectCreatedEvent` is consumed by roughly two dozen listeners across the
 * fleet — flows, webhooks, CloudEvents, notifications, activity, aggregation,
 * translation projection, search indexing. Dispatched inline they all run
 * inside the HTTP request that performed the write, and the caller waits for
 * every one of them. Measured 2026-07-29 on the development instance, that
 * dispatch was 234-501 ms of a ~530 ms object create — more than the DB insert
 * (76 ms) by a factor of four.
 *
 * None of that work is something the caller needs in order to be told its
 * object was saved. This job carries it out of the request.
 *
 * The job carries identifiers, never the entity: a queued job is serialised to
 * the database, and the object it refers to may legitimately change (or be
 * deleted) before the job runs. Re-reading it at execution time means listeners
 * always see current state, and a deleted object simply produces no event
 * rather than a resurrection of stale data.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/object-write-sub-500ms/specs/object-write-performance/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use OCA\OpenRegister\BackgroundJob\Support\DeferredObjectEventActor;
use OCA\OpenRegister\BackgroundJob\Support\DeferredObjectEventLookup;
use OCA\OpenRegister\BackgroundJob\Support\DeferredObjectEventPlatform;
use OCA\OpenRegister\BackgroundJob\Support\DeferredObjectEventServices;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Object\ObjectEventGate;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;
use OCP\IUser;
use Throwable;

/**
 * Re-dispatches a lifecycle event for one object, outside the write request.
 */
class DeferredObjectEventJob extends QueuedJob {
	/**
	 * Mappers for the scoped re-read, and the state from before an update or delete.
	 *
	 * @var DeferredObjectEventLookup
	 */
	private readonly DeferredObjectEventLookup $lookup;

	/**
	 * Session and user manager that restore the acting user.
	 *
	 * @var DeferredObjectEventActor
	 */
	private readonly DeferredObjectEventActor $actor;

	/**
	 * Event dispatcher and logger.
	 *
	 * @var DeferredObjectEventPlatform
	 */
	private readonly DeferredObjectEventPlatform $platform;

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory                $time     Clock for the job base class.
	 * @param DeferredObjectEventServices $services The re-read and acting user, and the event dispatcher and logger.
	 *
	 * @spec openspec/changes/object-write-sub-500ms/specs/object-write-performance/spec.md
	 */
	public function __construct(
		ITimeFactory $time,
		DeferredObjectEventServices $services,
	) {
		$this->lookup = $services->inputs->lookup;
		$this->actor = $services->inputs->actor;
		$this->platform = $services->platform;
		parent::__construct(time: $time);
	}//end __construct()

	/**
	 * Re-read the object and dispatch its event.
	 *
	 * Never throws. This runs after the write it belongs to has already been
	 * reported as successful, so a failure here must not be able to fail
	 * anything — it is logged and the job ends.
	 *
	 * @param mixed $argument `{uuid, registerId, schemaId, action, user}`, plus `snapshot` for 'updated' and 'deleted'.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-events/spec.md#requirement-creation-side-effects-must-be-held-for-a-draft-and-run-once-when-it-leaves-draft
	 */
	#[\Override]
	protected function run($argument): void {
		$args = (array)$argument;
		$uuid = (string)($args['uuid'] ?? '');
		if ($uuid === '') {
			return;
		}

		$restored = $this->restoreActingUser(uid: (string)($args['user'] ?? ''), uuid: $uuid);
		try {
			$this->dispatchOutsideTheWrite(argument: $args, uuid: $uuid);
		} catch (Throwable $e) {
			$this->logUndispatched(uuid: $uuid, error: $e);
		} finally {
			$this->releaseActingUser(restored: $restored);
		}//end try
	}//end run()

	/**
	 * Dispatch the held event; a quiet write's event stays quiet when it is dispatched here, outside the write.
	 *
	 * @param array<string, mixed> $argument The job argument.
	 * @param string               $uuid     The object's uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-events/spec.md#requirement-creation-side-effects-must-be-held-for-a-draft-and-run-once-when-it-leaves-draft
	 */
	private function dispatchOutsideTheWrite(array $argument, string $uuid): void {
		$this->platform->dispatching(
			quiet: ($argument['quiet'] ?? false) === true,
			dispatch: fn () => $this->dispatch(argument: $argument, ref: self::refOf(argument: $argument, uuid: $uuid))
		);
	}//end dispatchOutsideTheWrite()

	/**
	 * End the impersonation a run set up, so it does not stand for whatever job the worker runs next out of the same process.
	 *
	 * @param bool $restored Whether the run set a user on the session.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-events/spec.md#requirement-creation-side-effects-must-be-held-for-a-draft-and-run-once-when-it-leaves-draft
	 */
	private function releaseActingUser(bool $restored): void {
		if ($restored === true) {
			$this->actor->userSession->setUser(null);
		}
	}//end releaseActingUser()

	/**
	 * The reference of the object a job is for.
	 *
	 * @param mixed  $argument The job arguments.
	 * @param string $uuid     The object's UUID.
	 *
	 * @return ObjectRef
	 */
	private static function refOf(mixed $argument, string $uuid): ObjectRef {
		return new ObjectRef(
			register: (int)(((array)$argument)['registerId'] ?? 0),
			schema: (int)(((array)$argument)['schemaId'] ?? 0),
			id: $uuid
		);
	}//end refOf()

	/**
	 * Log a deferred event that could not be dispatched.
	 *
	 * The object may legitimately be gone by now — a create followed by a
	 * delete before the queue drained — so this is not an error. It is logged
	 * at WARNING rather than INFO deliberately: a deferred event that never
	 * fires is silent by construction, every listener simply does not run, and
	 * the default loglevel (2 = warning) would hide an INFO line. A side effect
	 * that vanished must be visible at the level operators actually keep.
	 *
	 * @param string    $uuid  The object's UUID.
	 * @param Throwable $error Why it could not be dispatched.
	 *
	 * @return void
	 */
	private function logUndispatched(string $uuid, Throwable $error): void {
		$this->platform->logger->warning(
			message: '[DeferredObjectEventJob] Could not dispatch deferred event for ' . $uuid . ': ' . $error->getMessage(),
			context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $uuid]
		);
	}//end logUndispatched()

	/**
	 * Log a deferred update or delete whose kept state is missing; nothing is dispatched.
	 *
	 * @param string $uuid The object's UUID.
	 * @param string $why  What is missing.
	 *
	 * @return void
	 */
	private function logUnkept(string $uuid, string $why): void {
		$this->platform->logger->warning(
			message: '[DeferredObjectEventJob] Could not dispatch deferred event for ' . $uuid . ': ' . $why,
			context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $uuid]
		);
	}//end logUnkept()

	/**
	 * Restore the acting user for the dispatch.
	 *
	 * A background job has no session, and OpenRegister reads are
	 * organisation-filtered against the session user — so listeners that
	 * consult the register (the CloudEvent firehose gate is the clearest
	 * example) see an empty instance and skip. Verified 2026-07-29:
	 * dispatching without this ran clean, logged nothing, and produced zero
	 * CloudEvents where the inline path produced one. Deferring side effects
	 * without carrying identity does not move the work — it deletes it.
	 *
	 * @param string $uid  The acting user's uid, empty when none was captured.
	 * @param string $uuid The object's uuid, for the warning.
	 *
	 * @return bool Whether a user was set on the session.
	 *
	 * @spec openspec/specs/object-events/spec.md#requirement-creation-side-effects-must-be-held-for-a-draft-and-run-once-when-it-leaves-draft
	 */
	private function restoreActingUser(string $uid, string $uuid): bool {
		$actingUser = $this->actingUser(uid: $uid);
		if ($actingUser === null) {
			$this->warnNoActingUser(uid: $uid, uuid: $uuid);
			return false;
		}

		$this->actor->userSession->setUser($actingUser);
		return true;
	}//end restoreActingUser()

	/**
	 * The user the job acts for, or null when none was captured or the account is gone.
	 *
	 * @param string $uid The acting user's uid, empty when none was captured.
	 *
	 * @return IUser|null
	 */
	private function actingUser(string $uid): ?IUser {
		if ($uid === '') {
			return null;
		}

		return $this->actor->userManager->get($uid);
	}//end actingUser()

	/**
	 * Log that no acting user could be restored for an object.
	 *
	 * @param string $uid  The captured uid, empty when none was captured.
	 * @param string $uuid The object's uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-events/spec.md#requirement-creation-side-effects-must-be-held-for-a-draft-and-run-once-when-it-leaves-draft
	 */
	private function warnNoActingUser(string $uid, string $uuid): void {
		$this->platform->logger->warning(
			message: '[DeferredObjectEventJob] No acting user for ' . $uuid
				. '; listeners that read organisation-scoped data will see nothing.',
			context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $uuid, 'uid' => $uid]
		);
	}//end warnNoActingUser()

	/**
	 * Dispatch the event the job was queued for.
	 *
	 * A job without an action is a created event (jobs queued before updated
	 * and deleted were deferred carry none).
	 *
	 * @param array<string, mixed> $argument The job arguments.
	 * @param ObjectRef            $ref      The object's reference.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md#requirement-an-update-or-delete-event-can-run-after-the-response-with-the-state-before-the-write
	 */
	private function dispatch(array $argument, ObjectRef $ref): void {
		$action = (string)($argument['action'] ?? 'created');
		if ($action === 'updated') {
			$this->dispatchUpdated(ref: $ref, snapshotId: (int)($argument['snapshot'] ?? 0));
			return;
		}

		if ($action === 'deleted') {
			$this->dispatchDeleted(ref: $ref, snapshotId: (int)($argument['snapshot'] ?? 0));
			return;
		}

		$this->dispatchCreated(ref: $ref);
	}//end dispatch()

	/**
	 * Dispatch an updated event: the object as it is now, and as it was before the write.
	 *
	 * The snapshot is taken first, so it is removed even when the object is gone.
	 * Without the old state the event is not dispatched: listeners compare old
	 * and new, and a missing old object would read as a creation to some.
	 *
	 * @param ObjectRef $ref        The object's reference.
	 * @param int       $snapshotId The kept state's id.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md#requirement-an-update-or-delete-event-can-run-after-the-response-with-the-state-before-the-write
	 */
	private function dispatchUpdated(ObjectRef $ref, int $snapshotId): void {
		$old = $this->lookup->snapshots->take(snapshotId: $snapshotId);
		if ($old === null) {
			$this->logUnkept(uuid: $ref->id, why: 'the state before the update is not kept (snapshot ' . $snapshotId . ')');
			return;
		}

		// A soft delete is an update too; its new state is the deleted row.
		(new ObjectEventGate(events: $this->platform->eventDispatcher))->updated(new: $this->reRead(ref: $ref, includeDeleted: true), old: $old);
	}//end dispatchUpdated()

	/**
	 * Dispatch a deleted event with the object as it was when deleted.
	 *
	 * @param ObjectRef $ref        The object's reference.
	 * @param int       $snapshotId The kept state's id.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md#requirement-an-update-or-delete-event-can-run-after-the-response-with-the-state-before-the-write
	 */
	private function dispatchDeleted(ObjectRef $ref, int $snapshotId): void {
		$deleted = $this->lookup->snapshots->take(snapshotId: $snapshotId);
		if ($deleted === null) {
			$this->logUnkept(uuid: $ref->id, why: 'the deleted object is not kept (snapshot ' . $snapshotId . ')');
			return;
		}

		(new ObjectEventGate(events: $this->platform->eventDispatcher))->deleted(object: $deleted);
	}//end dispatchDeleted()

	/**
	 * Re-read the object, scoped to its register and schema, and dispatch its created event.
	 *
	 * @param ObjectRef $ref The object's register id and schema id (0 when unknown) and its uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-events/spec.md#requirement-creation-side-effects-must-be-held-for-a-draft-and-run-once-when-it-leaves-draft
	 */
	private function dispatchCreated(ObjectRef $ref): void {
		(new ObjectEventGate(events: $this->platform->eventDispatcher))->created(object: $this->reRead(ref: $ref, includeDeleted: false));
	}//end dispatchCreated()

	/**
	 * The object as it is now, read scoped to its register and schema.
	 *
	 * @param ObjectRef $ref            The object's reference.
	 * @param bool      $includeDeleted Whether a soft-deleted row is found too.
	 *
	 * @return ObjectEntity
	 */
	private function reRead(ObjectRef $ref, bool $includeDeleted): ObjectEntity {
		// Scoped read: the register and schema are known, so this never
		// reaches the cross-table fan-out.
		return $this->lookup->objectMapper->find(
			identifier: $ref->id,
			register: $this->registerOf(ref: $ref),
			schema: $this->schemaOf(ref: $ref),
			includeDeleted: $includeDeleted,
			_rbac: false,
			_multitenancy: false
		);
	}//end reRead()

	/**
	 * The register of a reference; null when it names none.
	 *
	 * @param ObjectRef $ref The object reference.
	 *
	 * @return Register|null
	 */
	private function registerOf(ObjectRef $ref): ?Register {
		if ((int)$ref->register > 0) {
			return $this->lookup->registerMapper->find((int)$ref->register);
		}

		return null;
	}//end registerOf()

	/**
	 * The schema of a reference; null when it names none.
	 *
	 * @param ObjectRef $ref The object reference.
	 *
	 * @return Schema|null
	 */
	private function schemaOf(ObjectRef $ref): ?Schema {
		if ((int)$ref->schema > 0) {
			return $this->lookup->schemaMapper->find((int)$ref->schema);
		}

		return null;
	}//end schemaOf()
}//end class
