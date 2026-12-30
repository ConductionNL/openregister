<?php

/**
 * SeedSlugRoutingInterface: the object lookups a seed import uses to find a stored seed.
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
 * Finds one object by identifier and the slugs that start with a prefix.
 *
 * Two roles of MagicMapperInterface joined, so the seed import types against one contract
 * in the Kernel instead of against the whole mapper.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
interface SeedSlugRoutingInterface extends MagicObjectFinderInterface, MagicSlugLookupInterface {
}//end interface
