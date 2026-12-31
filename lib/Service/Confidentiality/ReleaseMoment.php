<?php

/**
 * OpenRegister ReleaseMoment
 *
 * Reads a classified object's stored release moment as a date.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Confidentiality
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/confidentiality-classification/spec.md#requirement-read-access-to-a-classified-object-must-require-tier-clearance-or-a-met-release-condition
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Confidentiality;

use DateTimeImmutable;
use Throwable;

/**
 * A stored release moment as a date: missing, blank or unreadable values
 * give no moment, so the object stays unreleased.
 *
 * @spec openspec/specs/confidentiality-classification/spec.md#requirement-read-access-to-a-classified-object-must-require-tier-clearance-or-a-met-release-condition
 */
final class ReleaseMoment
{
    /**
     * The stored value as a date; null when it is missing, blank or not a date.
     *
     * @param mixed $value The stored value.
     *
     * @return DateTimeImmutable|null The moment.
     *
     * @spec openspec/specs/confidentiality-classification/spec.md#requirement-read-access-to-a-classified-object-must-require-tier-clearance-or-a-met-release-condition
     */
    public function of(mixed $value): ?DateTimeImmutable
    {
        if (is_string($value) === false || trim($value) === '') {
            return null;
        }

        try {
            return new DateTimeImmutable($value);
        } catch (Throwable) {
            return null;
        }
    }//end of()
}//end class
