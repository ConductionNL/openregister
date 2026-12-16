<?php

/**
 * CaseItemMapperInterface: what callers outside the Db component use of CaseItemMapper.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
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

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Db\CaseItem\CaseItemListingInterface;
use OCA\OpenRegister\Db\CaseItem\CaseItemLookupInterface;
use OCA\OpenRegister\Db\CaseItem\CaseItemWritesInterface;

/**
 * Every method of CaseItemMapper that callers outside the Db component use, as the union of its roles.
 *
 * Callers depend on this interface or on the thinnest role that covers their use, not on the class.
 */
interface CaseItemMapperInterface extends
	CaseItemWritesInterface, CaseItemLookupInterface, CaseItemListingInterface
{
}//end interface
