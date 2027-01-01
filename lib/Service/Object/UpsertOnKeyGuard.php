<?php

/**
 * The lock and the save of an upsert on a declared key.
 * Waits a few seconds for a key another call holds, and turns a refusal by a
 * holder the caller cannot see into a 409 that names no uuid.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/objects-crud/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCA\OpenRegister\Kernel\Contracts\Core\UniqueConstraintListenerInterface;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;

/**
 * Takes the key's lock and saves under it.
 */
class UpsertOnKeyGuard {

	/**
	 * How often to try for a key lock another call holds.
	 */
	private const LOCK_ATTEMPTS = 50;

	/**
	 * Wait between two lock attempts, in microseconds (50 x 0.1 s = 5 s).
	 */
	private const LOCK_WAIT_US = 100000;

	/**
	 * Constructor.
	 *
	 * @param ILockingProvider $lockingProvider Nextcloud's lock provider (memcache or database).
	 */
	public function __construct(private readonly ILockingProvider $lockingProvider) {
	}//end __construct()

	/**
	 * Take the key's exclusive lock, waiting a few seconds for another call to finish.
	 *
	 * Nextcloud's providers refuse a held lock at once rather than wait, so the
	 * wait is here. A lock still held after it is a 503: nothing was written.
	 *
	 * @param string $lockPath The lock path.
	 *
	 * @return void
	 *
	 * @throws UpsertOnKeyException When the lock stays held.
	 */
	public function acquire(string $lockPath): void {
		for ($attempt = 1; $attempt <= self::LOCK_ATTEMPTS; $attempt++) {
			try {
				$this->lockingProvider->acquireLock($lockPath, ILockingProvider::LOCK_EXCLUSIVE, 'an upsert key');
				return;
			} catch (LockedException $exception) {
				if ($attempt === self::LOCK_ATTEMPTS) {
					throw self::lockStillHeld(previous: $exception);
				}

				usleep(self::LOCK_WAIT_US);
			}
		}//end for
	}//end acquire()

	/**
	 * The 503 of a key lock another call still holds.
	 *
	 * @param LockedException $previous The last refusal.
	 *
	 * @return UpsertOnKeyException
	 */
	private static function lockStillHeld(LockedException $previous): UpsertOnKeyException {
		return new UpsertOnKeyException(
			statusCode: 503,
			body: ['error' => 'Another call is writing the record with this key. Try again.'],
			headers: ['Retry-After' => '5'],
			previous: $previous
		);
	}//end lockStillHeld()

	/**
	 * Save, turning a refusal by a holder the caller cannot see into a 409 that names no uuid.
	 *
	 * @param callable(): ObjectEntity                                       $save       The save, bound to the record to update (or none).
	 * @param array{name:string,properties:array<int,string>,action:string} $constraint The constraint.
	 *
	 * @return ObjectEntity The saved record.
	 *
	 * @throws UpsertOnKeyException When a record the caller cannot see holds the key.
	 */
	public function save(callable $save, array $constraint): ObjectEntity {
		try {
			return $save();
		} catch (HookStoppedException $exception) {
			$errors = $exception->getErrors();
			if (($errors['code'] ?? null) !== UniqueConstraintListenerInterface::ERROR_CODE) {
				throw $exception;
			}

			// The lookup ran under the caller's rights and found nothing, yet a
			// record holds the key: one the caller cannot read. Its uuid stays out.
			throw self::hiddenHolder(previous: $exception, constraint: $constraint);
		}//end try
	}//end save()

	/**
	 * The 409 of a key held by a record the caller cannot see; it names no uuid.
	 *
	 * @param HookStoppedException                                           $previous   The uniqueness refusal.
	 * @param array{name:string,properties:array<int,string>,action:string} $constraint The constraint.
	 *
	 * @return UpsertOnKeyException
	 */
	private static function hiddenHolder(HookStoppedException $previous, array $constraint): UpsertOnKeyException {
		return new UpsertOnKeyException(
			statusCode: 409,
			body: [
				'error' => 'A record with this key exists that you cannot change.',
				'constraint' => ($previous->getErrors()['constraint'] ?? $constraint['name']),
			],
			previous: $previous
		);
	}//end hiddenHolder()
}//end class
