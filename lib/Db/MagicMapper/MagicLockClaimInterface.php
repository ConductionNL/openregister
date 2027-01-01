<?php

/**
 * MagicLockClaimInterface: Claims the lock on a table row, and locks or unlocks an object by uuid.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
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

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Db\LockTerms;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterSchema;

/**
 * Claims the lock on a table row, and locks or unlocks an object by uuid.
 *
 * One role of MagicObjectLockInterface: a caller that needs only this role types against it.
 */
interface MagicLockClaimInterface {
	/**
	 * Claim a lock on an object for an explicit owner, atomically, without a session.
	 *
	 * @param ObjectEntity   $entity  The object to lock.
	 * @param RegisterSchema $table   The register and schema the object is stored under.
	 * @param string         $ownerId The owner the lock is taken for.
	 * @param LockTerms      $terms   What the lock is taken for, its duration in seconds (null for no expiry)
	 *                                and the flow run taking it, for a run-scoped lock.
	 *
	 * @return bool True when this caller now holds the lock; false when another holder has it.
	 */
	public function claimObjectEntity(ObjectEntity $entity, RegisterSchema $table, string $ownerId, LockTerms $terms): bool;

	/**
	 * Lock an object.
	 *
	 * @param string $uuid The object UUID
	 * @param int|null $lockDuration Lock duration in seconds
	 *
	 * @return array Lock result.
	 *
	 * @psalm-return array{locked: mixed, uuid: string}
	 */
	public function lockObject(string $uuid, ?int $lockDuration = null): array;

	/**
	 * Unlock an object.
	 *
	 * @param string $uuid The object UUID
	 *
	 * @return bool True on success
	 */
	public function unlockObject(string $uuid): bool;
}//end interface
