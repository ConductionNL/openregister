<?php

/**
 * HandoffServiceInterface: what callers outside the service layer use of HandoffService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Handoff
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

namespace OCA\OpenRegister\Service\Handoff;

use OCA\OpenRegister\Kernel\Contracts\Integrations\ParkedHandoffDrainInterface;

/**
 * Execute, list and drain declared semantic-object handoffs.
 *
 * Declares only the methods the controller, the queue-drain job and the
 * handoff listeners call; the engine's internals stay on the class. Running
 * one handoff is the Kernel port it extends, widened here by the queue-drain
 * arguments.
 *
 * It is the union of HandoffExecutionInterface (run a declared handoff on an object) and
 * HandoffAvailabilityInterface (list the handoffs available on an object, run one on behalf of an app), plus
 * ParkedHandoffDrainInterface.
 */
interface HandoffServiceInterface extends HandoffExecutionInterface, HandoffAvailabilityInterface, ParkedHandoffDrainInterface {
}//end interface
