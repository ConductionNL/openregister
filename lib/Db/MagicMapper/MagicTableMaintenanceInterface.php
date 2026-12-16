<?php

/**
 * MagicTableMaintenanceInterface: Creates, syncs, heals, indexes and drops magic tables, and clears their caches.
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
 * Creates, syncs, heals, indexes and drops magic tables, and clears their caches, as the union of
 * its role interfaces. One role of MagicMapperInterface: a caller depends on the role it uses.
 */
interface MagicTableMaintenanceInterface extends
	MagicMetadataColumnRepairInterface,
	MagicTableLifecycleInterface,
	MagicTableIndexesInterface,
	MagicTableCacheInterface,
	MagicQueryAccessInterface {
}//end interface
