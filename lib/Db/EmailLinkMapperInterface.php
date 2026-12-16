<?php

/**
 * EmailLinkMapperInterface: what callers outside the Db component use of EmailLinkMapper.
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

use OCA\OpenRegister\Db\EmailLink\EmailLinkFinderInterface;
use OCA\OpenRegister\Db\EmailLink\EmailLinkMessageIdsInterface;
use OCA\OpenRegister\Db\EmailLink\EmailLinkObjectListingInterface;
use OCA\OpenRegister\Db\EmailLink\EmailLinkWritesInterface;

/**
 * Every public method of EmailLinkMapper, as the union of its four roles.
 *
 * Callers depend on this interface or on the thinnest role that covers their use, not on the class.
 */
interface EmailLinkMapperInterface extends
	EmailLinkFinderInterface, EmailLinkObjectListingInterface, EmailLinkMessageIdsInterface, EmailLinkWritesInterface
{
}//end interface
