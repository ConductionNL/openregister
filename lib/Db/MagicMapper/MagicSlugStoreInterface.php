<?php

/**
 * MagicSlugStoreInterface: Reads and writes the slug column of a magic table.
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
 * Reads and writes the slug column of a magic table.
 *
 * One role of MagicMapperInterface: a caller that needs only this role types against it.
 *
 * It is the union of MagicSlugLookupInterface (slugs by prefix, holder and state in one table, the slug for a
 * move, writing the slug column) and MagicSlugScanInterface (duplicate, all and backfill pages of the slugs of a
 * register and schema).
 */
interface MagicSlugStoreInterface extends MagicSlugLookupInterface, MagicSlugScanInterface {
}//end interface
