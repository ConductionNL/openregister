<?php

/**
 * MagicCrossTableReaderInterface: Reads and counts objects across every magic table at once.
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
 * Every cross-table read of MagicMapper, as the union of its role interfaces. Callers depend on this
 * interface or on the role they use, not on the class.
 */
interface MagicCrossTableReaderInterface extends
	MagicUuidReaderInterface,
	MagicIdentifierLookupInterface,
	MagicTrashListingInterface,
	MagicTrashPageInterface,
	MagicFolderLookupInterface,
	MagicMultiTableSearchInterface {
}//end interface
