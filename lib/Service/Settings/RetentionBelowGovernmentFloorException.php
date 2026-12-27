<?php

/**
 * A soft-delete retention under the government-record floor
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-government-records-enforce-minimum-retention
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Settings;

use InvalidArgumentException;

/**
 * Thrown by {@see GovernmentRetentionFloor}; the settings controller answers it with 400.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-government-records-enforce-minimum-retention
 */
class RetentionBelowGovernmentFloorException extends InvalidArgumentException {
}//end class
