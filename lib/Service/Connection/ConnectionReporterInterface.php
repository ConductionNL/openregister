<?php

/**
 * ConnectionReporterInterface: the part of ConnectionReporter that the settings controllers use.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Connection
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/app-connections/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Connection;

use OCA\OpenRegister\Kernel\Contracts\Integrations\ConnectionReportsInterface;

/**
 * The methods of ConnectionReporter that callers outside its component use.
 * Callers depend on this interface, not on the class.
 *
 * Its methods are declared by the Kernel port it extends, which callers in
 * other areas type against; the report() key is one of
 * {@see ConnectionReporter::KEYS} and its status one of
 * {@see ConnectionReporter::STATUSES}.
 */
interface ConnectionReporterInterface extends ConnectionReportsInterface {
}//end interface
