<?php

/**
 * FlowMapperInterface: the surface of FlowMapper that callers type against.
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

use OCA\OpenRegister\Db\Flow\FlowListingInterface;
use OCA\OpenRegister\Db\Flow\FlowLookupInterface;
use OCA\OpenRegister\Db\Flow\FlowSweepsInterface;
use OCA\OpenRegister\Db\Flow\FlowWritesInterface;

/**
 * Every public method of FlowMapper, as the union of its four roles.
 *
 * Callers depend on this interface or on the thinnest role that covers their use, not on the class.
 */
interface FlowMapperInterface extends
	FlowLookupInterface, FlowListingInterface, FlowSweepsInterface, FlowWritesInterface
{
}//end interface
