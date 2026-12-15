<?php

/**
 * MagicObjectSearchInterface: Searches, counts and facets objects.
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
 * Searches, counts and facets objects, as the union of its role interfaces. One role of
 * MagicMapperInterface: a caller depends on the role it uses.
 */
interface MagicObjectSearchInterface extends
	MagicSearchListingInterface,
	MagicSearchCountsInterface,
	MagicFacetsInterface {
}//end interface
