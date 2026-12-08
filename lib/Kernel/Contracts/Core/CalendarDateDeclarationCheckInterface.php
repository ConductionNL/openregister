<?php
/**
 * CalendarDateDeclarationCheckInterface: the check a schema write runs on a calendar-provider block's dates.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * Refuses a calendar-provider block whose declared dates the calendar feed cannot use.
 *
 * Core defines it and runs it in the schema configuration check; the area that
 * reads the dates (Processes, the calendar feed) implements it, so the check
 * refuses at save exactly what the feed would refuse later.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
 */
interface CalendarDateDeclarationCheckInterface {

	/**
	 * Refuse the block when any declared date cannot be used.
	 *
	 * @param array<string, mixed> $calendarConfig The calendarProvider configuration block.
	 *
	 * @throws \InvalidArgumentException When any declared date cannot be used; the message names the property.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
	 */
	public function refuseUnusable(array $calendarConfig): void;
}//end interface
