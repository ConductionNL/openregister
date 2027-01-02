<?php

/**
 * EntityEventsInterface: the entity events the mappers announce.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

use OCA\OpenRegister\Kernel\Contracts\EntityEvents\AppEntityEventsInterface;
use OCA\OpenRegister\Kernel\Contracts\EntityEvents\RecordEventsInterface;
use OCA\OpenRegister\Kernel\Contracts\EntityEvents\RegisterSchemaEventsInterface;
use OCA\OpenRegister\Kernel\Contracts\EntityEvents\SourceEventsInterface;

/**
 * Every role together. Callers depend on the thinnest role that covers their use.
 *
 * Not bound in the container: each role is bound to its own publisher in lib/Service/Registers,
 * so a caller that asked for every event at once would get none. Type against a role.
 */
interface EntityEventsInterface extends AppEntityEventsInterface, RegisterSchemaEventsInterface, SourceEventsInterface, RecordEventsInterface {
}//end interface
