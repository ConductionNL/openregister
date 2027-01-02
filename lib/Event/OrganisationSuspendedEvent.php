<?php

/**
 * OpenRegister OrganisationSuspendedEvent
 *
 * This file contains the event class dispatched when an organisation is suspended
 * in the OpenRegister application.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Event
 * @package  OCA\OpenRegister\Event
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Event;

/**
 * Event dispatched when an organisation is suspended.
 *
 * Carries the organisation as it was saved, with status `suspended`. Other apps
 * listen to it to stop work for that tenant.
 *
 * @spec openspec/specs/tenant-lifecycle/spec.md
 */
class OrganisationSuspendedEvent extends AbstractOrganisationEvent {
}//end class
