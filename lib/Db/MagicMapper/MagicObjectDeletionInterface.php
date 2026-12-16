<?php

/**
 * MagicObjectDeletionInterface: Guards and performs the deletion and purging of objects.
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
 * Guards and performs the deletion and purging of objects.
 *
 * One role of MagicMapperInterface: a caller that needs only this role types against it.
 *
 * It is the union of MagicEntityDeletionInterface (check and delete one entity, soft-delete a batch of entities)
 * and MagicBulkDeletionInterface (delete or purge by schema, table or uuids).
 */
interface MagicObjectDeletionInterface extends MagicEntityDeletionInterface, MagicBulkDeletionInterface {
}//end interface
