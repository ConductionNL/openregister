<?php

/**
 * OpenRegister RetentionClock
 *
 * The date arithmetic of a retention evaluation: the moment a term starts
 * counting, the moment it ends, and the expiry an app stored on the row
 * itself. Split out of {@see RetentionEvaluator}, which keeps the rule
 * matching and the archival facts.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/archival-annotation-vocabulary/spec.md#requirement-retentionevaluator-computes-effectiveretention-matchedrule-expiresat
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use Exception;
use InvalidArgumentException;

/**
 * Where a retention term starts, where it ends, and a stored expiry date.
 *
 * Stateless.
 *
 * @spec openspec/specs/archival-annotation-vocabulary/spec.md#requirement-retentionevaluator-computes-effectiveretention-matchedrule-expiresat
 */
final class RetentionClock {

	/**
	 * When a term of `$duration` that starts at `$start` ends, as ATOM.
	 *
	 * @param DateTimeInterface $start    The moment the term starts counting.
	 * @param string            $duration ISO-8601 duration string.
	 *
	 * @return string The expiry instant.
	 *
	 * @throws InvalidArgumentException When the duration cannot be parsed.
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md#requirement-retentionevaluator-computes-effectiveretention-matchedrule-expiresat
	 */
	public function expiresAt(DateTimeInterface $start, string $duration): string {
		return $this->addDuration(createdAt: $start, duration: $duration)->format(DateTimeInterface::ATOM);
	}//end expiresAt()

	/**
	 * Whether a configured property name is a non-empty string.
	 *
	 * @param mixed $property The configured value.
	 *
	 * @return bool
	 */
	private function isName(mixed $property): bool {
		return is_string($property) === true && $property !== '';
	}//end isName()

	/**
	 * The destruction date an app computed and stored on the row, as ATOM, or null when there is none.
	 *
	 * With `retention.dateProperty` set, the app owns the date (dossiq derives
	 * `archiveActionDate` from the case result and its brondatum, ZGW zrc-021)
	 * and the platform adds no duration to `_created`. An empty or unparsable
	 * value means NOT DUE: a row whose date is unknown is never swept (#3552).
	 *
	 * @param mixed                $property The configured property name.
	 * @param array<string, mixed> $row      Row data keyed by field name.
	 *
	 * @return string|null The expiry, or null when the row carries no usable date.
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md#requirement-a-schema-may-name-the-property-its-destruction-date-comes-from
	 */
	public function declaredExpiry(mixed $property, array $row): ?string {
		if ($this->isName(property: $property) === false) {
			return null;
		}

		// A calendar date or timestamp only: a relative phrase ("now",
		// "tomorrow") or blank text would parse as a moment that is due.
		$value = ($row[trim((string)$property)] ?? null);
		if (is_string($value) === false || preg_match('/^\s*\d{4}-\d{2}-\d{2}/', $value) !== 1) {
			return null;
		}

		return $this->atomOf(value: $value);
	}//end declaredExpiry()

	/**
	 * A date or timestamp as ATOM, or null when it does not parse.
	 *
	 * @param string $value The stored value.
	 *
	 * @return string|null
	 */
	private function atomOf(string $value): ?string {
		try {
			return (new DateTimeImmutable($value))->format(DateTimeInterface::ATOM);
		} catch (Exception) {
			return null;
		}
	}//end atomOf()

	/**
	 * The moment a term starts counting: the row's creation, or the first moment after its month, quarter or year.
	 *
	 * @param DateTimeInterface $from      The row's creation moment.
	 * @param mixed             $countFrom One of {@see RetentionEvaluator::COUNT_FROM}; anything else counts from creation.
	 *
	 * @return DateTimeInterface
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md#requirement-a-retention-term-can-count-from-the-end-of-a-period-req-arc-cf-001
	 */
	public function countStart(DateTimeInterface $from, mixed $countFrom): DateTimeInterface {
		$at    = DateTimeImmutable::createFromInterface($from);
		$year  = (int)$at->format('Y');
		$month = (int)$at->format('n');

		return match ($countFrom) {
			'yearEnd' => $at->setDate($year + 1, 1, 1)->setTime(0, 0),
			'quarterEnd' => $at->setDate($year, (intdiv($month - 1, 3) + 1) * 3 + 1, 1)->setTime(0, 0),
			'monthEnd' => $at->setDate($year, $month + 1, 1)->setTime(0, 0),
			default => $at,
		};
	}//end countStart()

	/**
	 * Add an ISO-8601 duration to a datetime, returning a new immutable instance.
	 *
	 * @param DateTimeInterface $createdAt Source instant (typically the row's `_created`).
	 * @param string $duration ISO-8601 duration string.
	 *
	 * @return DateTimeImmutable
	 *
	 * @throws InvalidArgumentException When the duration cannot be parsed.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess)
	 */
	private function addDuration(DateTimeInterface $createdAt, string $duration): DateTimeImmutable {
		try {
			$interval = new DateInterval($duration);
		} catch (Exception $error) {
			throw new InvalidArgumentException(
				sprintf('RetentionEvaluator: cannot parse duration "%s": %s', $duration, $error->getMessage())
			);
		}

		// Convert any DateTimeInterface to DateTimeImmutable for `->add()`.
		$immutable = DateTimeImmutable::createFromInterface($createdAt);

		return $immutable->add($interval);
	}//end addDuration()
}//end class
