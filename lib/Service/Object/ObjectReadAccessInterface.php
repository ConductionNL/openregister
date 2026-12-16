<?php

/**
 * The read gate the relation endpoints check before they answer.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/referential-integrity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReadAccessInterface as CoreObjectReadAccessInterface;

/**
 * The old name of Core's read-gate port, kept for the callers inside Core that still use it.
 *
 * Bound to ObjectReadAccess in CoreServiceBindings. Every method is declared on the port.
 */
interface ObjectReadAccessInterface extends CoreObjectReadAccessInterface {
}//end interface
