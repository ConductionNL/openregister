<?php

/**
 * The cron side of the flow schedule: which candidates carry a valid cron on
 * an enabled schedule trigger, and when their next occurrence falls.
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
 * Reads a scheduled-flow candidate's cron and timezone for FlowScheduleService.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
final class FlowScheduleCron {
	/**
	 * The cron expression of a candidate that is an enabled schedule, or null.
	 *
	 * Every gate a scheduled flow has to pass is here, in the scheduler, and
	 * NOT in the app that contributed the candidate. A source is trusted to say
	 * which flows it owns; it is not trusted to decide which of them may run.
	 * That matters most for `enabled`: a leaf app that got its own filtering
	 * wrong would otherwise be able to run a flow an admin had switched off.
	 *
	 * @param array $candidate The candidate flow reported by a source, shaped
	 *                         `{id, enabled, trigger, cron, owner}`.
	 *
	 * @return string|null The cron expression, or null when the candidate is not
	 *                     a valid enabled schedule.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) cron-expression only offers parsing as a static factory.
	 *
	 * @spec openspec/changes/or-flow-scheduled-trigger/specs/flow-scheduled-trigger/spec.md
	 */
	public function cronOf(array $candidate): ?string {
		if ($this->isScheduleCandidate(candidate: $candidate) === false) {
			return null;
		}

		$cron = trim((string)($candidate['cron'] ?? ''));
		if ($cron === '' || CronExpression::isValidExpression($cron) === false) {
			return null;
		}

		return $cron;
	}//end cronOf()

	/**
	 * Whether a candidate is an enabled flow on the schedule trigger.
	 *
	 * @param array<string, mixed> $candidate The candidate.
	 *
	 * @return bool True for an enabled schedule.
	 *
	 * @spec openspec/changes/or-flow-scheduled-trigger/specs/flow-scheduled-trigger/spec.md
	 */
	private function isScheduleCandidate(array $candidate): bool {
		return ($candidate['enabled'] ?? false) === true && (string)($candidate['trigger'] ?? '') === 'schedule';
	}//end isScheduleCandidate()

	/**
	 * The first cron occurrence after a flow's baseline, or null when the cron or the baseline cannot be read.
	 *
	 * With a timezone on the candidate the cron's fields are read in it ("0 7 * * *"
	 * is 07:00 in Europe/Amsterdam, summer and winter); without one, in the server's.
	 *
	 * @param array<string, mixed> $candidate The candidate flow, its cron already read by cronOf().
	 * @param string               $baseline  The last fire, or the moment the flow was scheduled from.
	 *
	 * @return DateTimeInterface|null The next run date.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-trigger-is-a-node-and-a-flow-may-carry-several
	 */
	public function nextAfter(array $candidate, string $baseline): ?DateTimeInterface {
		$cron = trim((string)($candidate['cron'] ?? ''));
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
	}//end nextAfter()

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
