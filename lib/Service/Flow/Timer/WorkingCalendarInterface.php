<?php

/**
 * WorkingCalendarInterface: what callers outside the component use of WorkingCalendar.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Timer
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

namespace OCA\OpenRegister\Service\Flow\Timer;

/**
 * Declares only what callers outside the component use of WorkingCalendar; the rest
 * of the class stays its own.
 *
 * It is the union of WorkingDaysInterface (the calendar's slug and time zone, its non-working dates, whether a
 * moment is a working day, local time) and WorkingHoursInterface (working weekdays, day start and end, hours per
 * day, service hours).
 */
interface WorkingCalendarInterface extends WorkingDaysInterface, WorkingHoursInterface {
}//end interface
