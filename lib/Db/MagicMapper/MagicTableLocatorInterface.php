<?php

/**
 * MagicTableLocatorInterface: Finds, names and ensures the magic table of a register and schema.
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
 * Finds, names and ensures the magic table of a register and schema.
 *
 * One role of MagicMapperInterface: a caller that needs only this role types against it. It is the union of
 * MagicTablePresenceInterface (name, existence, ensure, rebuild) and MagicTableMappingInterface (list tables,
 * register and schema pairs, mapping enabled).
 */
interface MagicTableLocatorInterface extends MagicTablePresenceInterface, MagicTableMappingInterface {
}//end interface
