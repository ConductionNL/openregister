<?php

/**
 * OpenRegister ObjectLocking
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\ObjectEntity
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Db\ObjectEntity;

use DateInterval;
use DateTime;
use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\LockedException;
use OCP\IUserSession;

/**
 * The pure parts of an object's lock: reading a stored lock payload.
 *
 * The entity keeps the state and the decisions; this class answers the
 * questions that only need the payload.
 *
 * @spec openspec/specs/run-scoped-object-locking/spec.md#requirement-a-lock-refuses-a-write-and-names-its-holder
 */
final class ObjectLocking {

	/**
	 * Holder kind for a lock taken by a flow run.
	 *
	 * @var string
	 */
	public const KIND_RUN = 'run';

	/**
	 * Holder kind for a lock taken by a person; a payload with no `kind` is one.
	 *
	 * @var string
	 */
	public const KIND_USER = 'user';

	/**
	 * Whether a live lock payload is held AGAINST the given caller.
	 *
	 * The rules are those of ObjectEntity::isLockedBySomeoneElse(): a run lock
	 * admits only its recorded run (a run lock without a run uuid admits
	 * nobody), and a user lock admits only its recorded user, never a caller
	 * acting for a run.
	 *
	 * @param array<string, mixed> $lock    The live lock payload.
	 * @param string|null          $userId  The caller's user id, or null when anonymous.
	 * @param string|null          $runUuid The caller's flow-run uuid, when the caller is a run.
	 *
	 * @return bool True when the caller must be refused.
	 *
	 * @spec openspec/specs/run-scoped-object-locking/spec.md#requirement-ownership-is-decided-by-one-predicate
	 */
	public function heldAgainst(array $lock, ?string $userId, ?string $runUuid): bool {
		if ($this->isRunLock(lock: $lock) === true) {
			return $this->runLockHeldAgainst(lock: $lock, runUuid: $runUuid);
		}

		// A USER lock and a caller acting for a run: different holders, so the
		// lock is held against it. The kinds are compared BEFORE the user id,
		// because a run under `alice` matching a lock alice took is exactly the
		// confusion that let a flow take over a person's lock.
		if ($this->isRunCaller(runUuid: $runUuid) === true) {
			return true;
		}

		return (($lock['user'] ?? null) !== $userId);
	}//end heldAgainst()

	/**
	 * Whether a RUN lock is held against the caller: only its recorded run is admitted.
	 *
	 * A run lock without a run uuid is malformed and admits nobody.
	 *
	 * @param array<string, mixed> $lock    The live RUN lock payload.
	 * @param string|null          $runUuid The caller's flow-run uuid, when the caller is a run.
	 *
	 * @return bool True when the caller must be refused.
	 */
	private function runLockHeldAgainst(array $lock, ?string $runUuid): bool {
		$holder = ($lock['runUuid'] ?? null);
		if (is_string($holder) === false || trim($holder) === '') {
			return true;
		}

		return ($runUuid === null || trim($runUuid) !== trim($holder));
	}//end runLockHeldAgainst()

	/**
	 * Whether the caller acts for a flow run (a non-blank run uuid).
	 *
	 * @param string|null $runUuid The caller's flow-run uuid, when the caller is a run.
	 *
	 * @return bool
	 */
	private function isRunCaller(?string $runUuid): bool {
		return ($runUuid !== null && trim($runUuid) !== '');
	}//end isRunCaller()

	/**
	 * Whether a lock payload is a RUN lock; a payload without a kind is a user lock.
	 *
	 * @param array<string, mixed> $lock The lock payload.
	 *
	 * @return bool
	 */
	public function isRunLock(array $lock): bool {
		return (($lock['kind'] ?? self::KIND_USER) === self::KIND_RUN);
	}//end isRunLock()

	/**
	 * Describe the flow run holding a live RUN lock, for a refusal message.
	 *
	 * @param array<string, mixed> $lock The live lock payload.
	 *
	 * @return string The holder description.
	 *
	 * @spec openspec/specs/run-scoped-object-locking/spec.md#requirement-a-lock-refuses-a-write-and-names-its-holder
	 */
	public function runHolder(array $lock): string {
		$run = trim((string) ($lock['runUuid'] ?? ''));
		if ($run === '') {
			return 'a flow run that did not record its identity';
		}

		$runAs = trim((string) ($lock['user'] ?? ''));
		if ($runAs === '') {
			return sprintf('flow run %s', $run);
		}

		return sprintf('flow run %s, running as %s', $run, $runAs);
	}//end runHolder()

	/**
	 * The refusal for a caller the object's lock is held against.
	 *
	 * A LockedException, so the lock endpoint answers 423 with the holder, not a 500.
	 *
	 * @param ObjectEntity $object The locked object.
	 *
	 * @return LockedException The refusal, naming the holder.
	 *
	 * @spec openspec/specs/run-scoped-object-locking/spec.md#requirement-a-lock-refuses-a-write-and-names-its-holder
	 */
	public function heldElsewhere(ObjectEntity $object): LockedException {
		return (new LockedException(message: sprintf('Object is locked by %s', (string)$object->describeLockHolder())))->heldOn(object: $object);
	}//end heldElsewhere()

	/**
	 * The payload that extends the current lock, keeping its creation time and, when none is given, its process.
	 *
	 * @param array<string, mixed>      $payload The caller's new lock payload.
	 * @param array<string, mixed>|null $lock    The current lock payload.
	 *
	 * @throws Exception If the lock data is missing
	 *
	 * @return array<string, mixed> The extended payload.
	 *
	 * @spec openspec/specs/run-scoped-object-locking/spec.md#requirement-a-lock-refuses-a-write-and-names-its-holder
	 */
	public function extension(array $payload, ?array $lock): array {
		if ($lock === null) {
			throw new Exception('Lock data is missing');
		}

		$payload['process'] = ($payload['process'] ?? $lock['process']);
		$payload['created'] = $lock['created'];

		return $payload;
	}//end extension()

	/**
	 * The logged-in user's id.
	 *
	 * @param IUserSession $userSession Current user session
	 *
	 * @throws Exception If no user is logged in
	 *
	 * @return string The user id.
	 *
	 * @spec openspec/specs/run-scoped-object-locking/spec.md#requirement-a-lock-refuses-a-write-and-names-its-holder
	 */
	public function loggedInUid(IUserSession $userSession): string {
		$currentUser = $userSession->getUser();
		if ($currentUser === null) {
			throw new Exception('No user logged in');
		}

		return $currentUser->getUID();
	}//end loggedInUid()

	/**
	 * The stored shape of a lock.
	 *
	 * 🔴 A LOCK WITH NO DURATION CARRIES NO EXPIRATION, AND THAT IS THE WHOLE
	 * POINT OF THIS METHOD. Both callers used to write
	 * `now + ('PT' . ($duration ?? 0) . 'S')`, so a lock taken without a
	 * duration expired at the instant it was taken: `isLocked()` answers
	 * `$now < $expiration`, which is already false by the time the next
	 * request arrives. `POST /lock` still answered `locked: true`, because the
	 * controller writes that literal rather than reading the object back, so
	 * the caller was told they held a lock that had never held anybody out. A
	 * second editor was never kept out, the owner's own release answered 404
	 * naming a lock that was not there, and nothing anywhere said so.
	 *
	 * Leaving the key out is not a new convention: `isLocked()` has always
	 * ended "if no expiration info, treat as permanently locked (until
	 * explicitly unlocked)", which is exactly what a lock with no duration
	 * means. The `?? 0` was writing an expiration precisely so that branch
	 * could never be reached.
	 *
	 * @param array{kind: string, runUuid: ?string, user: string, process: ?string, created: mixed, duration: ?int} $payload The
	 *        lock as stored: kind, holding run, holder, process, first taken, and how long it lasts (null for "until released").
	 * @param DateTime $now The clock, so a take and an extend agree.
	 *
	 * @return array<string, mixed> The payload to store.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function withExpiration(array $payload, DateTime $now): array {
		$duration = $payload['duration'];
		if ($duration === null) {
			// No expiration key at all. See the note above: a zero-second one
			// is not "no expiry", it is "expired".
			return $payload;
		}

		$expiration = clone $now;
		$expiration->add(new DateInterval('PT'.$duration.'S'));
		$payload['expiration'] = $expiration->format('c');

		return $payload;
	}//end withExpiration()

	/**
	 * When a stored lock ends, or null when it records no end.
	 *
	 * @param array<string, mixed> $locked The stored lock payload.
	 *
	 * @return DateTime|null The expiry.
	 *
	 * @spec openspec/specs/run-scoped-object-locking/spec.md#requirement-a-lock-refuses-a-write-and-names-its-holder
	 */
	public function expirationOf(array $locked): ?DateTime {
		if (isset($locked['expiration']) === true) {
			return new DateTime($locked['expiration']);
		}

		if (isset($locked['lockedAt']) === true && isset($locked['duration']) === true) {
			$expiration = new DateTime($locked['lockedAt']);
			$expiration->add(new DateInterval('PT'.(int) $locked['duration'].'S'));
			return $expiration;
		}

		return null;
	}//end expirationOf()
}//end class
