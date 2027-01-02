<?php

/**
 * One stretch of work captured against an object, as the caller sent it.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/integration-time-tracker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Throwable;

/**
 * When the work started, how long it took, what it was, and where it is booked when no task is linked yet.
 *
 * @spec openspec/specs/integration-time-tracker/spec.md
 */
final class CapturedTime {

	/**
	 * The longest stretch one entry may hold: a day.
	 */
	public const MAX_MINUTES = 1440;

	/**
	 * The project a new task is created under when the object has no task yet (decision 29 Nov 2026).
	 */
	public const DEFAULT_PROJECT = 'Pipelinq';

	/**
	 * When the work started, in UTC.
	 *
	 * @var DateTimeImmutable
	 */
	public readonly DateTimeImmutable $start;

	/**
	 * How long it took, 1 to {@see MAX_MINUTES}.
	 *
	 * @var integer
	 */
	public readonly int $durationMinutes;

	/**
	 * Constructor.
	 *
	 * @param CapturedTimeSpan $span        When the work started, in UTC, and how long it took.
	 * @param string           $note        What was done; may be empty.
	 * @param string           $taskName    The name a new task gets: the object's name.
	 * @param string           $projectName The project a new task is created under.
	 *
	 * @spec openspec/specs/integration-time-tracker/spec.md
	 */
	public function __construct(
		CapturedTimeSpan $span,
		public readonly string $note,
		public readonly string $taskName,
		public readonly string $projectName = self::DEFAULT_PROJECT,
	) {
		$this->start           = $span->start;
		$this->durationMinutes = $span->durationMinutes;
	}//end __construct()

	/**
	 * A captured time from the request's fields, refused when a field is missing or out of range.
	 *
	 * @param array<string, mixed> $fields   The body: start, durationMinutes, note and project.
	 * @param string               $taskName The name a new task gets.
	 *
	 * @return self The captured time.
	 *
	 * @throws Exception With code 400 when start is not a date-time or the duration is not 1 to 1440 minutes.
	 *
	 * @spec openspec/specs/integration-time-tracker/spec.md
	 */
	public static function fromFields(array $fields, string $taskName): self {
		$project = trim((string)($fields['project'] ?? ''));
		if ($project === '') {
			$project = self::DEFAULT_PROJECT;
		}

		return new self(
			span: new CapturedTimeSpan(
				start: self::startOf(value: $fields['start'] ?? null),
				durationMinutes: self::minutesOf(value: $fields['durationMinutes'] ?? null)
			),
			note: trim((string)($fields['note'] ?? '')),
			taskName: $taskName,
			projectName: $project
		);
	}//end fromFields()

	/**
	 * When the work ended: the start plus the duration.
	 *
	 * @return DateTimeImmutable The end, in UTC.
	 *
	 * @spec openspec/specs/integration-time-tracker/spec.md
	 */
	public function end(): DateTimeImmutable {
		return $this->start->modify('+' . $this->durationMinutes . ' minutes');
	}//end end()

	/**
	 * The start as a UTC date-time.
	 *
	 * @param mixed $value The raw start.
	 *
	 * @return DateTimeImmutable The start.
	 *
	 * @throws Exception With code 400 when it is not a date-time.
	 */
	private static function startOf(mixed $value): DateTimeImmutable {
		if (is_string($value) === false || trim($value) === '') {
			throw new Exception('start is required (an ISO 8601 date-time)', 400);
		}

		try {
			return (new DateTimeImmutable(trim($value)))->setTimezone(new DateTimeZone('UTC'));
		} catch (Throwable $e) {
			throw new Exception('start must be an ISO 8601 date-time', 400);
		}
	}//end startOf()

	/**
	 * The duration as whole minutes within range.
	 *
	 * @param mixed $value The raw duration.
	 *
	 * @return int The minutes.
	 *
	 * @throws Exception With code 400 when it is not a whole number from 1 to 1440.
	 */
	private static function minutesOf(mixed $value): int {
		$minutes = filter_var($value, FILTER_VALIDATE_INT);
		if ($minutes === false || $minutes < 1 || $minutes > self::MAX_MINUTES) {
			throw new Exception(sprintf('durationMinutes must be a whole number from %s to %s', '1', (string)self::MAX_MINUTES), 400);
		}

		return $minutes;
	}//end minutesOf()
}//end class
