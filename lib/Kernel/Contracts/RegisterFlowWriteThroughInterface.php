<?php

/**
 * Copies a flow written in the `flows` register into the flow table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts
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

namespace OCA\OpenRegister\Kernel\Contracts;

use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/**
 * Write-through from the `flows` register to the flow table (openregister#2905).
 *
 * The ordered listener list (Processes) registers this contract on the object
 * created and updated events, next to the flow trigger listeners. Platform
 * implements it (RegisterFlowWriteThroughListener, the per-write twin of the
 * upgrade's MigrateRegisterFlowsToTable) and aliases it in
 * PlatformListenerBindings, so the list names no class of a higher area.
 *
 * @template T of Event
 * @template-extends IEventListener<T>
 */
interface RegisterFlowWriteThroughInterface extends IEventListener {
}//end interface
