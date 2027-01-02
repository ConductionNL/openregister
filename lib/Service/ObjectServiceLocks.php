<?php

/**
 * Object locking on ObjectService
 *
 * Lock, claim, unlock and break-lock, moved out of ObjectService unchanged.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Structural move of existing methods, no functional requirement.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Contract\LockRequest as PublishedLockRequest;
use OCA\OpenRegister\Contract\UnlockRequest as PublishedUnlockRequest;
use Exception;
use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\Value\LockRequest;

/**
 * Object locking on ObjectService.
 */
trait ObjectServiceLocks
{

    /**
     * Lock an object
     *
     * Locks an object to prevent concurrent modifications.
     *
     * @param PublishedLockRequest $request The object, process, duration, flow run step and advisory flag of
     *                                      the lock. A run-scoped lock refuses every other caller including
     *                                      the run's own runAs user.
     *
     * @return array Lock information
     *
     * @throws \Exception If lock operation fails
     *
     * @spec exclude One-line delegation to lock handler; lock behavior owned by object-lifecycle.
     */
    #[\Override]
    public function lockObject(PublishedLockRequest $request): array
    {
        return $this->lockHandler->lock(request: $request);
    }//end lockObject()

    /**
     * Claim a lock for an explicit owner, atomically, without a session.
     *
     * For background jobs and workers that have no signed-in user. Succeeds
     * when the object is unlocked, its lock expired, or the same owner (and
     * run) already holds it; of two racing claimers only one gets true. No
     * RBAC check runs, as there is no user to check: locks taken for a person
     * keep going through lockObject().
     *
     * @param LockRequest $request The object, process, duration and flow run step of the lock.
     * @param string      $ownerId The owner the lock is taken for.
     *
     * @return bool True when the caller now holds the lock; false when another holder has it.
     *
     * @throws \InvalidArgumentException When the owner id is empty.
     *
     * @spec exclude One-line delegation to lock handler; lock behavior owned by object-lifecycle.
     */
    public function claimObject(LockRequest $request, string $ownerId): bool
    {
        return $this->lockHandler->claim(request: $request, ownerId: $ownerId);
    }//end claimObject()

    /**
     * Unlock an object
     *
     * Removes the lock from an object, allowing other processes to modify it.
     *
     * @param PublishedUnlockRequest $request The object, the advisory flag and the flow run releasing a
     *                                        run-scoped lock. A request with `break` set is refused;
     *                                        breakObjectLock() breaks a lock.
     *
     * @return bool True if unlocked successfully
     *
     * @throws \InvalidArgumentException When the request asks to break the lock
     * @throws \Exception If unlock operation fails
     *
     * @spec exclude One-line delegation to lock handler; unlock behavior owned by object-lifecycle.
     */
    #[\Override]
    public function unlockObject(PublishedUnlockRequest $request): bool
    {
        if ($request->break === true) {
            throw new InvalidArgumentException('unlockObject() does not break locks; use breakObjectLock().');
        }

        return $this->lockHandler->unlock(request: $request);
    }//end unlockObject()

    /**
     * Break a lock as an administrator, recording the displacement.
     *
     * @param string $identifier The object whose lock is to be broken
     *
     * @return bool True when a lock was broken
     *
     * @throws \Exception If the caller is not an administrator
     *
     * @spec exclude One-line delegation to lock handler; break behavior owned by the lock handler.
     */
    #[\Override]
    public function breakObjectLock(string $identifier): bool
    {
        return $this->lockHandler->breakLock(identifier: $identifier);
    }//end breakObjectLock()
}//end trait
