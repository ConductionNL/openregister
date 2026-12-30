<?php

/**
 * DateInputParserInterface: the date parsing controllers need from Core.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/format-validators/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Turns a date given in a request into a moment, reading null, empty and
 * whitespace-only input as absence rather than "now".
 *
 * Controllers in every component parse request dates through this contract,
 * so none of them depends on the Core class that implements it (ADR-013).
 */
interface DateInputParserInterface {

	/**
	 * The moment the value names, or null when it is absent or not a date.
	 *
	 * @param mixed             $value          The value as given.
	 * @param DateTimeZone|null $assumeTimezone Timezone for a string that carries none of its own.
	 *
	 * @return DateTimeImmutable|null
	 *
	 * @spec openspec/specs/datetime-input-handling/spec.md
	 */
	public function normalize(mixed $value, ?DateTimeZone $assumeTimezone = null): ?DateTimeImmutable;
}//end interface
