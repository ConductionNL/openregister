<?php

/**
 * SlaCalculatorInterface: business-time arithmetic, as its callers ask for it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Timer
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Timer;

/**
 * The unit and roll vocabulary and the SLA operations of {@see SlaCalculator}.
 *
 * Callers type against this, so the calculator itself is named only where it
 * is built. It is the union of four role interfaces; a caller that needs one
 * role may type against that role alone.
 */
interface SlaCalculatorInterface extends SlaUnitsInterface, SlaRollInterface, SlaArithmeticInterface, SlaMeasureInterface {
}//end interface
