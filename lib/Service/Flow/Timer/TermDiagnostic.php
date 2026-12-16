<?php

/**
 * What the term engine would do for a date you choose (row Q8.18).
 *
 * The register's note: "Five working-day implementations in `lib/Service/` that
 * disagree with each other, and no surface that evaluates any of them." An
 * administrator cannot explain to a citizen why a term landed where it did,
 * because the only way to see the engine work is to arm a timer and wait.
 *
 * 🔴 IT ARMS NOTHING AND WRITES NOTHING (D-2). No timer, no ledger event, no
 * audit row. That is not a promise this class makes in a comment: it holds a
 * calculator and a calendar and nothing that can write, so there is no mapper,
 * no connection and no dispatcher to reach for.
 *
 * 🔴 AND IT NARRATES ONLY WHAT THE ENGINE WOULD DO. This class used to REFUSE
 * a `rollToWorkingDay`, because `SlaCalculator` had no roll and a diagnostic
 * that quietly applied one would print a fire moment the engine never produces
 * — believed precisely because it is the diagnostic. The engine has the roll
 * now, and it is the engine's own `SlaCalculator::roll()` that is called here,
 * not a second implementation of the same walk. That is the whole point of
 * D-1: the same code path, narrated.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Timer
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
 * @spec openspec/specs/flow-business-timers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Timer;

use OCA\OpenRegister\Exception\FlowTimerValidationException;
use DateTimeImmutable;

/**
 * Runs the term engine read-only and returns its working.
 *
 * @spec openspec/specs/flow-business-timers/spec.md
 */
class TermDiagnostic implements TermDiagnosticInterface {

	/**
	 * The roll values a caller may ask for, and which this can honour.
	 *
	 * Only `none` can be honoured today. The other two are accepted as INPUT
	 * so the refusal can name them, rather than reading as an unknown word.
	 *
	 * @var array<int, string>
	 */
	public const ROLLS = ['none', 'next', 'previous'];

	/**
	 * How many rungs a ladder may have.
	 *
	 * @var int
	 */
	public const MAX_RUNGS = 20;

	/**
	 * The scope of a calendar definition handed to the diagnostic as is.
	 *
	 * @var string
	 */
	public const SCOPE_GIVEN = 'given';

	/**
	 * Constructor.
	 *
	 * @param SlaCalculatorInterface $calculator The engine the arm path uses.
	 */
	public function __construct(
		private readonly SlaCalculatorInterface $calculator,
	) {
	}//end __construct()

	/**
	 * Explain what arming this SLA against this anchor would compute.
	 *
	 * @param TermQuery $query The calendar, the anchor moment, the SLA and the optional rungs.
	 *
	 * @return array<string, mixed> The fire moment, the walk, the roll, the zone and the rungs.
	 *
	 * @throws FlowTimerValidationException When the SLA, the roll or the ladder is refused.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	#[\Override]
	public function explain(TermQuery $query): array {
		$normalised = $this->calculator->validateSla(sla: $query->sla);
		$roll       = $this->validateRoll(sla: $query->sla);
		$collector  = new WalkCollector();
		$landed     = $this->calculator->addWatched(addition: self::additionOf(query: $query, normalised: $normalised), collector: $collector);

		// The ENGINE'S roll, not a second one. Two implementations of the same
		// walk would agree until the day they did not, and the diagnostic is
		// the surface somebody would believe.
		$rolled = $this->calculator->roll(moment: $landed, rule: new RollRule(roll: $roll, calendar: $query->calendar));

		return self::placeOf(query: $query) + ['sla' => $normalised, 'roll' => $roll]
			+ self::firesOf(calendar: $query->calendar, rolled: $rolled)
			+ self::walkOf(collector: $collector)
			+ ['ladder' => $this->rungs(query: $query)]
			+ self::serviceHoursOf(calendar: $query->calendar, unit: $normalised['unit'])
			+ self::resolutionOf(query: $query);
	}//end explain()

	/**
	 * The addition of a validated SLA to the query's anchor on its calendar.
	 *
	 * @param TermQuery            $query      The calendar and the anchor.
	 * @param array<string, mixed> $normalised The validated SLA.
	 *
	 * @return SlaAddition The addition the engine walks.
	 */
	private static function additionOf(TermQuery $query, array $normalised): SlaAddition {
		return new SlaAddition(
			start: $query->start(),
			value: (float)$normalised['value'],
			unit: $normalised['unit'],
			calendar: $query->calendar
		);
	}//end additionOf()

	/**
	 * The calendar, its zone and the anchor the term is measured from.
	 *
	 * @param TermQuery $query The query.
	 *
	 * @return array{calendar: string, zone: string, anchorAt: string}
	 */
	private static function placeOf(TermQuery $query): array {
		return [
			'calendar' => $query->calendar->getSlug(),
			'zone' => $query->calendar->getTimezone(),
			'anchorAt' => $query->start()->format(DATE_ATOM),
		];
	}//end placeOf()

	/**
	 * Where the term fires, and what the roll moved.
	 *
	 * @param WorkingCalendar      $calendar The resolved calendar.
	 * @param array<string, mixed> $rolled   The engine's roll result.
	 *
	 * @return array<string, mixed> The firing part of the explanation.
	 */
	private static function firesOf(WorkingCalendar $calendar, array $rolled): array {
		$firesAt = $rolled['at'];

		return [
			'firesAt' => $firesAt->format(DATE_ATOM),
			// Absent when the roll changed nothing: `unrolledAt` equal to
			// `firesAt` would read as a roll that happened and did nothing.
			'unrolledAt' => $rolled['unrolledAt']?->format(DATE_ATOM),
			'rolledBy' => $rolled['rolledBy'],
			'firesOnWorkingDay' => $calendar->isWorkingDay($firesAt),
		];
	}//end firesOf()

	/**
	 * The days the walk counted and skipped.
	 *
	 * @param WalkCollector $collector The collector the walk filled.
	 *
	 * @return array<string, mixed> The walk part of the explanation.
	 */
	private static function walkOf(WalkCollector $collector): array {
		return [
			'walk' => $collector->walk(),
			'skipped' => $collector->skipped(),
			'examinedDays' => $collector->examinedCount(),
			'walkTruncated' => $collector->isTruncated(),
		];
	}//end walkOf()

	/**
	 * The windows the calendar keeps, and whether this term ran inside them.
	 *
	 * An hours term on a calendar with windows counts only open time, so two
	 * calendars can answer one term differently.
	 *
	 * @param WorkingCalendar $calendar The resolved calendar.
	 * @param string          $unit     The unit of the validated SLA.
	 *
	 * @return array{serviceHours: array<string, array<int, string>>, serviceHoursApplied: bool}
	 */
	private static function serviceHoursOf(WorkingCalendar $calendar, string $unit): array {
		return [
			'serviceHours' => self::windowsOf(calendar: $calendar),
			'serviceHoursApplied' => $unit === SlaCalculatorInterface::UNIT_HOURS && $calendar->getServiceHours()->areDeclared() === true,
		];
	}//end serviceHoursOf()

	/**
	 * Which scope named the calendar and whether a person's pattern applied.
	 *
	 * A calendar definition handed in as is was resolved by nobody: its scope
	 * reads `given`, and the calendar decided on its own.
	 *
	 * @param TermQuery $query The query.
	 *
	 * @return array{calendarScope: string, workingPattern: string, person: string|null, workingPatternSource: string|null}
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-working-calendar-resolves-per-record-type-unit-and-instance-req-wca-005
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-persons-working-pattern-is-read-from-the-app-that-owns-it-req-wca-006
	 */
	private static function resolutionOf(TermQuery $query): array {
		if ($query->resolution === null) {
			return [
				'calendarScope' => self::SCOPE_GIVEN,
				'workingPattern' => ResolvedWorkingCalendar::PATTERN_CALENDAR,
				'person' => null,
				'workingPatternSource' => null,
			];
		}

		$described = $query->resolution->describe();
		unset($described['calendar']);

		return $described;
	}//end resolutionOf()

	/**
	 * The calendar's service-hours windows by weekday name, as `HH:MM-HH:MM`; empty when it declares none.
	 *
	 * @param WorkingCalendar $calendar The resolved calendar.
	 *
	 * @return array<string, array<int, string>> Weekday name to its windows.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	private static function windowsOf(WorkingCalendar $calendar): array {
		$all = $calendar->getServiceHours()->all();
		$named = [];
		foreach (ServiceHours::WEEKDAYS as $name => $iso) {
			if (($all[$iso] ?? []) === []) {
				continue;
			}

			$named[$name] = array_map(
				static fn (array $window): string => self::clock(minutes: $window['start']) . '-' . self::clock(minutes: $window['end']),
				$all[$iso]
			);
		}

		return $named;
	}//end windowsOf()

	/**
	 * Minutes past midnight as `HH:MM`.
	 *
	 * @param int $minutes The minutes.
	 *
	 * @return string The clock time.
	 */
	private static function clock(int $minutes): string {
		return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
	}//end clock()

	/**
	 * The instant each rung of a ladder would fire at.
	 *
	 * Each rung is measured from the ANCHOR, not from the rung before it,
	 * because that is what the escalation ladder does: a rung is a fraction of
	 * the same term, not a term of its own. Measuring cumulatively would put
	 * every rung later than the engine puts it, and the further down the
	 * ladder the wronger it would read.
	 *
	 * @param TermQuery $query The calendar, the anchor and the rungs.
	 *
	 * @return array<int, array<string, mixed>> The rungs with their instants.
	 *
	 * @throws FlowTimerValidationException When a rung is refused.
	 */
	private function rungs(TermQuery $query): array {
		$ladder = $query->ladder;
		if (count($ladder) > self::MAX_RUNGS) {
			throw new FlowTimerValidationException(
				message: sprintf('A ladder may have at most %d rungs; %d were given.', self::MAX_RUNGS, count($ladder))
			);
		}

		$rungs = [];
		foreach ($ladder as $index => $rung) {
			$rungs[] = ['rung' => (int)$index] + $this->rungOf(query: $query, rung: $rung);
		}

		return $rungs;
	}//end rungs()

	/**
	 * The SLA and the instant of one rung, measured from the anchor.
	 *
	 * @param TermQuery $query The calendar and the anchor.
	 * @param mixed     $rung  The rung's SLA, as submitted.
	 *
	 * @return array{sla: array<string, mixed>, firesAt: string} The rung's SLA and instant.
	 *
	 * @throws FlowTimerValidationException When the rung is refused.
	 */
	private function rungOf(TermQuery $query, mixed $rung): array {
		$normalised = $this->calculator->validateSla(sla: $rung);
		$firesAt    = $this->calculator->add(addition: self::additionOf(query: $query, normalised: $normalised));

		return [
			'sla' => $normalised,
			'firesAt' => $firesAt->format(DATE_ATOM),
		];
	}//end rungOf()

	/**
	 * The roll the caller asked for.
	 *
	 * Accepts the boolean shorthands a hand-written request carries — `true`
	 * means `next`, `false` and null mean `none` — and refuses anything outside
	 * the vocabulary rather than defaulting it.
	 *
	 * @param array<string, mixed> $sla The submitted SLA.
	 *
	 * @return string The roll in effect.
	 *
	 * @throws FlowTimerValidationException On a roll outside the vocabulary.
	 */
	private function validateRoll(array $sla): string {
		$roll = self::normaliseRoll(roll: ($sla['rollToWorkingDay'] ?? 'none'));

		if (in_array($roll, self::ROLLS, true) === false) {
			throw new FlowTimerValidationException(
				message: sprintf(
					"rollToWorkingDay '%s' is refused: use one of %s.",
					$roll,
					implode(', ', self::ROLLS)
				)
			);
		}

		return $roll;
	}//end validateRoll()

	/**
	 * The submitted roll with its boolean and non-string shorthands read.
	 *
	 * @param mixed $roll The submitted `rollToWorkingDay`.
	 *
	 * @return string The roll word, not yet checked against the vocabulary.
	 */
	private static function normaliseRoll(mixed $roll): string {
		// 🔴 `true` IS READ FIRST, and the order is the whole point. A boolean
		// `true` means "roll to the next working day"; normalising non-strings
		// before this would turn it into `none`, which is the opposite
		// instruction and refuses nothing on the way through.
		if ($roll === true) {
			return 'next';
		}

		if (is_string($roll) === false) {
			// `false`, `null`, a number or an array all mean "not a roll this
			// vocabulary knows". Asked as a type rather than as two literals,
			// so a third shape cannot pass straight through.
			return 'none';
		}

		return $roll;
	}//end normaliseRoll()
}//end class
