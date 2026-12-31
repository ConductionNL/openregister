<?php

/**
 * MagicEntityLockInterface: Locks and unlocks an object entity in its register and schema table.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterSchema;

/**
 * Locks and unlocks an object entity in its register and schema table.
 *
 * One role of MagicObjectLockInterface: a caller that needs only this role types against it.
 */
interface MagicEntityLockInterface {
	/**
	 * Lock an object in its register+schema table and announce it.
	 *
	 * @param RegisterSchema  $table The register and schema whose table holds the object.
	 * @param MagicObjectLock $lock  The object and the lock terms: duration, process and taking run.
	 *
	 * @throws \Exception If locking fails.
	 *
	 * @return ObjectEntity The locked object.
	 */
	public function lockIn(RegisterSchema $table, MagicObjectLock $lock): ObjectEntity;

	/**
	 * Unlock an object in its register+schema table and announce it.
	 *
	 * @param RegisterSchema    $table  The register and schema whose table holds the object.
	 * @param MagicObjectUnlock $unlock The object, the releasing run and whether the lock is broken.
	 *
	 * @throws \Exception When the object is locked by someone else and the lock is not broken.
	 *
	 * @return ObjectEntity The unlocked object.
	 */
	public function unlockIn(RegisterSchema $table, MagicObjectUnlock $unlock): ObjectEntity;
}//end interface
