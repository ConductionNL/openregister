<?php

/**
 * MagicObjectLockInterface: Locks and unlocks objects.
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

/**
 * Locks and unlocks objects.
 *
 * One role of MagicMapperInterface: a caller that needs only this role types against it.
 *
 * It is the union of MagicEntityLockInterface (lock and unlock an entity in its register and schema) and
 * MagicLockClaimInterface (claim a lock on a table row, lock and unlock by uuid).
 */
interface MagicObjectLockInterface extends MagicEntityLockInterface, MagicLockClaimInterface {
}//end interface
