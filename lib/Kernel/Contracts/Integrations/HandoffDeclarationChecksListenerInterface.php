<?php

/**
 * Checks a schema's hand-off declaration when the schema is saved.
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
 * Checks a schema's hand-off declaration when the schema is saved.
 *
 * The ordered listener list (Processes) registers this contract in its slot of ListenerRegistrar::registerSchemaDeclarationChecks().
 * Integrations implements it and aliases it to HandoffDeclarationChecksListener in its own bindings,
 * so the listener runs at the same place in the order without the list
 * naming a class of a higher area.
 *
 * @template T of Event
 * @template-extends IEventListener<T>
 */
interface HandoffDeclarationChecksListenerInterface extends IEventListener {
}//end interface
