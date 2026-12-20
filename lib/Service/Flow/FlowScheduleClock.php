<?php

/**
 * FlowScheduleClock — reads a scheduled flow's cron and finds its next occurrence.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/or-flow-scheduled-trigger/specs/flow-scheduled-trigger/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use Cron\CronExpression;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Throwable;

/**
 * The cron arithmetic of the flow scheduler: whether a candidate's cron reads,
 * and the first occurrence after a baseline in the candidate's timezone.
 *
 * @spec openspec/changes/or-flow-scheduled-trigger/specs/flow-scheduled-trigger/spec.md
 */
final class FlowScheduleClock {

	/**
	 * A candidate's cron expression, trimmed, or null when it is empty or does not parse.
	 *
	 * @param array<string, mixed> $candidate The candidate flow.
	 *
	 * @return string|null The cron expression, or null.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) cron-expression only offers parsing as a static factory.
	 *
	 * @spec openspec/changes/or-flow-scheduled-trigger/specs/flow-scheduled-trigger/spec.md
	 */
	public function cronOf(array $candidate): ?string {
		$cron = trim((string)($candidate['cron'] ?? ''));
		if ($cron === '' || CronExpression::isValidExpression($cron) === false) {
			return null;
		}

		return $cron;
	}//end cronOf()

	/**
	 * The first cron occurrence after a flow's baseline, or null when the cron or the baseline cannot be read.
	 *
	 * With a timezone on the candidate the cron's fields are read in it ("0 7 * * *"
	 * is 07:00 in Europe/Amsterdam, summer and winter); without one, in the server's.
	 *
	 * @param array<string, mixed> $candidate The candidate flow, for its cron and timezone.
	 * @param string               $baseline  The last fire, or the moment the flow was scheduled from.
	 *
	 * @return DateTimeInterface|null The next run date.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-trigger-is-a-node-and-a-flow-may-carry-several
	 */
	public function nextRunAfter(array $candidate, string $baseline): ?DateTimeInterface {
		// An unreadable cron is '', which the expression refuses below: no next run.
		$cron     = (string)$this->cronOf(candidate: $candidate);
		$timezone = $this->timezoneOf(candidate: $candidate);
		try {
			$from = new DateTimeImmutable($baseline);
			if ($timezone === null) {
				return (new CronExpression($cron))->getNextRunDate($from);
			}

			return (new CronExpression($cron))->getNextRunDate($from->setTimezone($timezone), 0, false, $timezone->getName());
		} catch (Throwable $e) {
			return null;
		}
	}//end nextRunAfter()

	/**
	 * The timezone a candidate's cron is read in, or null for the server's.
	 *
	 * An identifier PHP does not know reads as the server's timezone: the
	 * trigger node refuses one on save, so only a candidate a source wrote by
	 * hand can carry it, and refusing to schedule it would stop the flow.
	 *
	 * @param array<string, mixed> $candidate The candidate flow.
	 *
	 * @return DateTimeZone|null The timezone, or null.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-trigger-is-a-node-and-a-flow-may-carry-several
	 */
	private function timezoneOf(array $candidate): ?DateTimeZone {
		$name = trim((string)($candidate['timezone'] ?? ''));
		if ($name === '' || in_array(needle: $name, haystack: DateTimeZone::listIdentifiers(), strict: true) === false) {
			return null;
		}

		return new DateTimeZone($name);
	}//end timezoneOf()
}//end class
