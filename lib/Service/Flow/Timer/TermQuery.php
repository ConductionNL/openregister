<?php

/**
 * The question the term diagnostic answers: this SLA, from this anchor, on
 * this calendar, with these escalation rungs.
 *
 * The four always travel together from the diagnostic endpoint into
 * {@see TermDiagnostic::explain()} and on to its rungs, so they are one value.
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
 * @spec openspec/specs/flow-business-timers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Timer;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * A calendar, an anchor moment, an SLA and an optional ladder.
 *
 * @spec openspec/specs/flow-business-timers/spec.md
 */
final class TermQuery {

	/**
	 * The resolved calendar.
	 *
	 * @var WorkingCalendar
	 */
	public readonly WorkingCalendar $calendar;

	/**
	 * How the calendar was resolved, when it was; null for a definition given as is.
	 *
	 * @var ResolvedWorkingCalendar|null
	 */
	public readonly ?ResolvedWorkingCalendar $resolution;

	/**
	 * Constructor.
	 *
	 * @param WorkingCalendar|ResolvedWorkingCalendar $calendar The calendar, or a resolved calendar with how it was resolved.
	 * @param DateTimeInterface                       $anchor   The anchor moment.
	 * @param array<string, mixed>                    $sla      `{value, unit, rollToWorkingDay?}`.
	 * @param array<int, mixed>                       $ladder   Optional rungs, each `{value, unit}`.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-working-calendar-resolves-per-record-type-unit-and-instance-req-wca-005
	 */
	public function __construct(
		WorkingCalendar|ResolvedWorkingCalendar $calendar,
		public readonly DateTimeInterface $anchor,
		public readonly array $sla,
		public readonly array $ladder = [],
	) {
		if ($calendar instanceof ResolvedWorkingCalendar) {
			$this->resolution = $calendar;
			$this->calendar   = $calendar->calendar;
			return;
		}

		$this->resolution = null;
		$this->calendar   = $calendar;
	}//end __construct()

	/**
	 * A query on a resolved calendar, so the diagnostic names how it was resolved.
	 *
	 * @param ResolvedWorkingCalendar $resolution The resolved calendar and its provenance.
	 * @param DateTimeInterface       $anchor     The anchor moment.
	 * @param array<string, mixed>    $sla        `{value, unit, rollToWorkingDay?}`.
	 * @param array<int, mixed>       $ladder     Optional rungs.
	 *
	 * @return self The query.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-working-calendar-resolves-per-record-type-unit-and-instance-req-wca-005
	 */
	public static function resolved(ResolvedWorkingCalendar $resolution, DateTimeInterface $anchor, array $sla, array $ladder = []): self {
		return new self(calendar: $resolution, anchor: $anchor, sla: $sla, ladder: $ladder);
	}//end resolved()

	/**
	 * The anchor as an immutable instant, which every measurement starts from.
	 *
	 * @return DateTimeImmutable The anchor.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	public function start(): DateTimeImmutable {
		return DateTimeImmutable::createFromInterface($this->anchor);
	}//end start()
}//end class
