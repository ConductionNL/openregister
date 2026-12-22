<?php

/**
 * Removes a brokered credential's stored secret when its object is deleted by any route.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Integrations
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec exclude Container wiring; the listener carries its own spec.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Integrations;

use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/**
 * Removes a brokered credential's stored secret when its object is deleted by any route.
 *
 * The ordered listener list registers this contract in
 * IntegrationsListenerRegistrar::credentialSecretPurge(); Integrations aliases it to
 * CredentialSecretPurgeListener in its own bindings.
 *
 * @template T of Event
 * @template-extends IEventListener<T>
 */
interface CredentialSecretPurgeListenerInterface extends IEventListener {
}//end interface
