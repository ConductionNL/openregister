<?php

/**
 * AppEntityEventsInterface: Announce that an application, configuration or organisation was created, updated or deleted.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\EntityEvents
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\EntityEvents;

/**
 * Announce that an application, configuration or organisation was created, updated or deleted.
 *
 * A facade over the three per-entity roles. One role of EntityEventsInterface, which extends every role.
 * Callers type against the thinnest role they use: ApplicationEventsInterface,
 * ConfigurationEventsInterface or OrganisationEventsInterface.
 * Not bound in the container: each of the three roles is bound to its own publisher.
 */
interface AppEntityEventsInterface extends ApplicationEventsInterface, ConfigurationEventsInterface, OrganisationEventsInterface {
}//end interface
