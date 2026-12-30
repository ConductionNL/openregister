<?php

/**
 * Finds the first instant a temporal value differs from its value now.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Calculation\Moment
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
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Calculation\Moment;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use OCA\OpenRegister\Service\Calculation\EvaluationClock;
use OCA\OpenRegister\Service\Calculation\EvaluationException;

/**
 * The next-change search of design D-4: step one day at a time until the value differs from its value at
 * the start, then bisect inside that day to the second. All in memory, at most about 420 evaluations.
 *
 * Nothing changing within the horizon gives the horizon itself, flagged, so the moment re-checks there.
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
 */
final class NextChangeSearch {

	/**
	 * How far ahead the search looks, in days.
	 */
	public const HORIZON_DAYS = 400;

	private const DAY_SECONDS = 86400;

	/**
	 * The first instant after $from where a calculation's value on this object differs from its value at $from.
	 *
	 * @param CalculationEvaluator $evaluator  The evaluator; it is copied onto a moved clock, never changed.
	 * @param array                $object     The calculation payload of the object.
	 * @param mixed                $expression The calculation's expression.
	 * @param DateTimeImmutable    $from       The instant to search from, normally the save.
	 *
	 * @return NextChange When to arm, and whether that is only the horizon.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function forExpression(
		CalculationEvaluator $evaluator,
		array $object,
		mixed $expression,
		DateTimeImmutable $from
	): NextChange {
		return $this->find(
			valueAt: static fn (DateTimeImmutable $instant): mixed => $evaluator
				->atClock(new EvaluationClock(fixed: $instant))
				->evaluate(object: $object, expression: $expression),
			from: $from
		);
	}//end forExpression()

	/**
	 * The first instant after $from where $valueAt gives a value other than at $from.
	 *
	 * A value that cannot be evaluated at an instant counts as null there, so a calculation that starts or stops
	 * failing is a change too.
	 *
	 * @param callable(DateTimeImmutable): mixed $valueAt The value at an instant.
	 * @param DateTimeImmutable                  $from    The instant to search from.
	 *
	 * @return NextChange When to arm, and whether that is only the horizon.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function find(callable $valueAt, DateTimeImmutable $from): NextChange {
		$start   = $from->getTimestamp();
		$initial = $this->fingerprint(valueAt: $valueAt, timestamp: $start);
		$horizon = $start + (self::HORIZON_DAYS * self::DAY_SECONDS);

		$same = $start;
		for ($day = 1; $day <= self::HORIZON_DAYS; $day++) {
			$probe = $start + ($day * self::DAY_SECONDS);
			if ($this->fingerprint(valueAt: $valueAt, timestamp: $probe) !== $initial) {
				$first = $this->bisect(valueAt: $valueAt, initial: $initial, same: $same, changed: $probe);
				return new NextChange(at: $this->instant(timestamp: $first), horizon: false);
			}

			$same = $probe;
		}

		return new NextChange(at: $this->instant(timestamp: $horizon), horizon: true);
	}//end find()

	/**
	 * Narrow (same, changed] to the first second whose value differs from the initial one.
	 *
	 * @param callable $valueAt The value at an instant.
	 * @param string   $initial The fingerprint of the value at the start.
	 * @param int      $same    A timestamp whose value equals the initial one.
	 * @param int      $changed A later timestamp whose value differs.
	 *
	 * @return int The first differing second.
	 */
	private function bisect(callable $valueAt, string $initial, int $same, int $changed): int {
		while (($changed - $same) > 1) {
			$middle = intdiv($same + $changed, 2);
			if ($this->fingerprint(valueAt: $valueAt, timestamp: $middle) === $initial) {
				$same = $middle;
				continue;
			}

			$changed = $middle;
		}

		return $changed;
	}//end bisect()

	/**
	 * A comparable form of the value at a timestamp: its JSON, with an evaluation failure as null.
	 *
	 * @param callable $valueAt   The value at an instant.
	 * @param int      $timestamp The Unix timestamp.
	 *
	 * @return string The fingerprint.
	 */
	private function fingerprint(callable $valueAt, int $timestamp): string {
		try {
			$value = $valueAt($this->instant(timestamp: $timestamp));
		} catch (EvaluationException) {
			$value = null;
		}

		return (string) json_encode($value);
	}//end fingerprint()

	/**
	 * The UTC instant of a timestamp.
	 *
	 * @param int $timestamp The Unix timestamp.
	 *
	 * @return DateTimeImmutable The instant.
	 */
	private function instant(int $timestamp): DateTimeImmutable {
		return (new DateTimeImmutable('@' . $timestamp))->setTimezone(new DateTimeZone('UTC'));
	}//end instant()
}//end class
