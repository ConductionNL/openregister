<?php

/**
 * ConsumerMapperInterface: what callers outside the Db component use of ConsumerMapper.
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

use OCA\OpenRegister\Db\Consumer\ConsumerLookupInterface;
use OCA\OpenRegister\Db\Consumer\ConsumerWritesInterface;

/**
 * Every method of ConsumerMapper that callers outside the Db component use, as the union of its roles.
 *
 * The registrar binds it to ConsumerMapper; guarded by C04InterfaceBindingsTest.
 *
 * Callers depend on this interface or on the thinnest role that covers their use, not on the class.
 */
interface ConsumerMapperInterface extends
	ConsumerLookupInterface, ConsumerWritesInterface
{
}//end interface
