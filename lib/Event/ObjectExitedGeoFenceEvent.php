<?php

/**
 * OpenRegister event: an updated object crossed a geo-fence
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Event
 * @package  OCA\OpenRegister\Event
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Event;

/**
 * Fired once per geo-fence when an object moves out of it on update.
 *
 * Webhooks subscribe to it like to any other object event.
 *
 * @spec openspec/changes/geo-fence-enter-exit-events/specs/geo-metadata-kaart/spec.md#scenario-trigger-event-on-object-leaving-a-geo-fence
 */
class ObjectExitedGeoFenceEvent extends AbstractGeoFenceMoveEvent {
}//end class
