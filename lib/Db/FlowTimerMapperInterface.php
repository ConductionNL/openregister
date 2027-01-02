<?php

/**
 * FlowTimerMapperInterface: what callers outside the component use of FlowTimerMapper.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Db\FlowTimer\FlowTimerCalendarInterface;
use OCA\OpenRegister\Db\FlowTimer\FlowTimerLookupInterface;
use OCA\OpenRegister\Db\FlowTimer\FlowTimerMomentsInterface;
use OCA\OpenRegister\Db\FlowTimer\FlowTimerSweepsInterface;
use OCA\OpenRegister\Db\FlowTimer\FlowTimerWritesInterface;

/**
 * The flow-timer table: arming, the sweep's due queries and the subject and run lookups, as the union of its roles.
 *
 * Callers depend on this interface or on the thinnest role that covers their use, not on the class.
 */
interface FlowTimerMapperInterface extends
	FlowTimerWritesInterface, FlowTimerLookupInterface, FlowTimerSweepsInterface,
	FlowTimerCalendarInterface, FlowTimerMomentsInterface
{
}//end interface
