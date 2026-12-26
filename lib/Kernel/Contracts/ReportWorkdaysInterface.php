<?php

/**
 * The working-day count the report engine's DATEDIFF_WORKDAYS asks for.
 *
 * A Kernel port: reporting asks it, and the area that owns the
 * working calendars answers it, so neither depends on the other.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

use Closure;

/**
 * Counts working days on a working calendar.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */
interface ReportWorkdaysInterface {
	/**
	 * A counter on the named calendar, or on the instance's default one, resolved now.
	 *
	 * @param string|null $calendar The calendar's slug, or null for the default.
	 *
	 * @return Closure `fn(DateTimeInterface $later, DateTimeInterface $earlier): int`, the working days
	 *                 after the earlier date up to and including the later one.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function counter(?string $calendar): Closure;
}//end interface
