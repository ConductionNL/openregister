<?php

/**
 * ContactLinkMapperInterface: what callers outside the Db component use of ContactLinkMapper.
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

use OCA\OpenRegister\Db\ContactLink\ContactLinkFinderInterface;
use OCA\OpenRegister\Db\ContactLink\ContactLinkObjectLinksInterface;
use OCA\OpenRegister\Db\ContactLink\ContactLinkPartiesInterface;
use OCA\OpenRegister\Db\ContactLink\ContactLinkWritesInterface;

/**
 * Every public method of ContactLinkMapper, as the union of its four roles.
 *
 * Callers depend on this interface or on the thinnest role that covers their use, not on the class.
 */
interface ContactLinkMapperInterface extends
	ContactLinkFinderInterface, ContactLinkPartiesInterface, ContactLinkObjectLinksInterface, ContactLinkWritesInterface
{
}//end interface
