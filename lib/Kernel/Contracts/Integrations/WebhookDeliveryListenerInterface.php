<?php

/**
 * Delivers object, register, schema, lock, unlock and revert events to the webhooks that subscribe to them.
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
 * Delivers object, register, schema, lock, unlock and revert events to the webhooks that subscribe to them.
 *
 * The ordered listener list (Processes) registers this contract in
 * ListenerRegistrar::registerWebhookAndGraphQlListeners() and FlowsListenerRegistrar::registerTriggerListeners().
 * Integrations implements it and aliases it to WebhookEventListener in its own bindings,
 * so the listener runs at the same place in the order without the list
 * naming a class of a higher area.
 *
 * @template T of Event
 * @template-extends IEventListener<T>
 */
interface WebhookDeliveryListenerInterface extends IEventListener {
}//end interface
