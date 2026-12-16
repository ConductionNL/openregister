<?php

/**
 * ObjectLockingInterface: Locks and unlocks an object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Objects
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Objects;

use OCA\OpenRegister\Kernel\Contracts\Value\LockRequest;
use OCA\OpenRegister\Kernel\Contracts\Value\UnlockRequest;

/**
 * Locks and unlocks an object.
 *
 * A role of {@see \OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface}, which extends it.
 */
interface ObjectLockingInterface
{

    /**
     * Lock an object
     *
     * Locks an object to prevent concurrent modifications.
     *
     * @param LockRequest $request  The object, process, duration and flow run step of the lock. A
     *                              run-scoped lock refuses every other caller including the run's
     *                              own runAs user.
     * @param bool        $advisory When true, treat the identifier as a synthetic
     *                              pre-creation key and take the appConfig-backed
     *                              advisory lock without scanning object tables
     *
     * @return array Lock information
     *
     * @throws \Exception If lock operation fails
     *
     * @spec exclude One-line delegation to lock handler; lock behavior owned by object-lifecycle.
     */
    public function lockObject(LockRequest $request, bool $advisory=false): array;

    /**
     * Unlock an object
     *
     * Removes the lock from an object, allowing other processes to modify it.
     *
     * @param UnlockRequest $request The object, the advisory flag and the flow run releasing a
     *                               run-scoped lock. A request with `break` set is refused;
     *                               breakObjectLock() breaks a lock.
     *
     * @return bool True if unlocked successfully
     *
     * @throws \Exception If unlock operation fails
     *
     * @spec exclude One-line delegation to lock handler; unlock behavior owned by object-lifecycle.
     */
    public function unlockObject(UnlockRequest $request): bool;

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
    public function breakObjectLock(string $identifier): bool;

}//end interface
