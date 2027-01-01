<?php

/**
 * A report section over the history of a status field.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\Core\Audit\AuditReaderInterface;

/**
 * Turns the audit trail of one field into transitions with the time spent before each.
 *
 * Every object the section reads (with the caller's rights, the field checked
 * readable) contributes one transition per change of the field from one value
 * to another: `from`, `to`, and `duration`, the time between the change that
 * set `from` and the change that left it. The value an object is created with
 * starts the clock and is not a transition; the status an object is in now has
 * no end yet, so it counts in no duration.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
class ReportStatusHistory {
	/**
	 * What a status history section may group by. `status` is the status that
	 * was left (`from`); `transition` is `from` and `to` as one key.
	 */
	public const GROUP_FIELDS = ['status', 'from', 'to', 'transition'];

	/**
	 * The metrics a status history section may take; all but count read `duration`.
	 * `median` and `p90` interpolate as the spreadsheet PERCENTILE.INC rule does (ReportDistribution).
	 * `bottleneck` is the median in hours times the number of visits, whatever the `durationUnit`.
	 */
	public const METRICS = ['count', 'avg', 'sum', 'min', 'max', 'median', 'p90', 'bottleneck'];

	/**
	 * The seconds in the hour the `bottleneck` score counts in.
	 */
	private const BOTTLENECK_UNIT = 3600.0;

	/**
	 * The percentile rank of each percentile metric.
	 */
	private const PERCENTILE_RANKS = ['median' => 50.0, 'p90' => 90.0];

	/**
	 * The separator in a `transition` key.
	 */
	public const TRANSITION_SEPARATOR = ' → ';

	/**
	 * Constructor.
	 *
	 * @param ReportRowReader          $reader Reads the section's objects with the caller's rights.
	 * @param AuditReaderInterface $trail  Reads one object's change history (purged rows left out).
	 */
	public function __construct(
		private readonly ReportRowReader $reader,
		private readonly AuditReaderInterface $trail,
	) {
	}//end __construct()

	/**
	 * The section's groups: one total row, or one row per status, `from`, `to` or transition,
	 * ordered and cut as the section asks.
	 *
	 * @param ReportSectionSpan    $span    Where the section counts (its source's `statusField` is the field) and over which period.
	 * @param array<string, mixed> $section The section: `type`, `groupBy`, `metric`, `durationUnit`, `rows`, and the ordering options.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws InvalidArgumentException When the section asks for something a status history cannot give.
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller may not read the schema or the field.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function groups(ReportSectionSpan $span, array $section): array {
		$plan    = self::plan(section: $section);
		$transitions = $this->transitionsIn(span: $span);
		if ($plan['rework'] === true) {
			$transitions = array_values(array_filter($transitions, static fn (array $transition): bool => $transition['rework']));
		}

		$buckets = self::bucketsOf(transitions: $transitions, groupBy: $plan['groupBy']);
		if ($plan['groupBy'] === null) {
			return [['key' => (string)($section['title'] ?? 'Total'), 'value' => self::measure(durations: ($buckets[''] ?? []), plan: $plan)]];
		}

		if ($plan['metric'] === 'bottleneck' && isset($section['orderBy']) === false) {
			// A bottleneck ranking starts with the status where cases wait longest.
			$section['orderBy'] = 'value';
		}

		return (new ReportSectionRows())->shaped(groups: self::measured(buckets: $buckets, plan: $plan), section: $section);
	}//end groups()

	/**
	 * Every transition of the status field in the objects the span reads, object by object.
	 *
	 * @param ReportSectionSpan $span Where the section counts, over which period.
	 *
	 * @return list<array{from: string, to: string, duration: int, rework: bool}>
	 */
	private function transitionsIn(ReportSectionSpan $span): array {
		$field = (string)$span->source->statusField;
		[$register, $schema] = $this->reader->pair(registerRef: $span->source->register, schemaRef: $span->source->schema);

		$transitions = [];
		foreach ($this->reader->rows(register: $register, schema: $schema, filter: $span->narrowedFilter(), fields: [$field]) as $row) {
			array_push($transitions, ...$this->transitionsOf(row: $row, span: $span));
		}

		return $transitions;
	}//end transitionsIn()

	/**
	 * The durations of the transitions by group key ('' for a total).
	 *
	 * @param list<array{from: string, to: string, duration: int, rework: bool}> $transitions The transitions.
	 * @param string|null                                          $groupBy     One of GROUP_FIELDS, null for a total.
	 *
	 * @return array<string, list<int>>
	 */
	private static function bucketsOf(array $transitions, ?string $groupBy): array {
		$buckets = [];
		foreach ($transitions as $transition) {
			$buckets[self::keyOf(transition: $transition, groupBy: $groupBy)][] = $transition['duration'];
		}

		return $buckets;
	}//end bucketsOf()

	/**
	 * One group per bucket, its durations measured as the plan says.
	 *
	 * @param array<string, list<int>>                               $buckets The durations by key.
	 * @param array{groupBy: string|null, metric: string, unit: int, rework: bool} $plan    The plan.
	 *
	 * @return array<int, array{key: string, value: int|float|null}>
	 */
	private static function measured(array $buckets, array $plan): array {
		$groups = [];
		foreach ($buckets as $key => $durations) {
			$groups[] = ['key' => (string)$key, 'value' => self::measure(durations: $durations, plan: $plan)];
		}

		return $groups;
	}//end measured()

	/**
	 * The transitions of one object's field, oldest first.
	 *
	 * @param array<string, mixed> $row  The rendered object.
	 * @param ReportSectionSpan    $span Where the section counts; its source names the status field and the working clock.
	 *
	 * @return list<array{from: string, to: string, duration: int, rework: bool}>
	 */
	private function transitionsOf(array $row, ReportSectionSpan $span): array {
		$uuid = self::uuidOf(row: $row);
		if ($uuid === '') {
			return [];
		}

		$field   = (string)$span->source->statusField;
		$entries = $this->trail->findChangesForObject(objectUuid: $uuid);

		return self::transitions(changes: self::changesOf(entries: $entries, field: $field), clock: $span->source->workingClock);
	}//end transitionsOf()

	/**
	 * The value the field took at each change, oldest first.
	 *
	 * @param array<int, array<string, mixed>> $entries The object's changes (`created`, `changed`), in any order.
	 * @param string                           $field   The status field.
	 *
	 * @return list<array{value: string, at: int}>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public static function changesOf(array $entries, string $field): array {
		// The sort is stable, so changes written in the same second keep the reader's order.
		usort($entries, static fn (array $left, array $right): int => self::timeOf(entry: $left) <=> self::timeOf(entry: $right));

		$changes = [];
		foreach ($entries as $entry) {
			$change = self::changeOf(entry: $entry, field: $field);
			if ($change !== null) {
				$changes[] = $change;
			}
		}

		return $changes;
	}//end changesOf()

	/**
	 * The value one change gave the field, with its moment; null when it did not set the field to a scalar.
	 *
	 * @param array<string, mixed> $entry The change.
	 * @param string               $field The status field.
	 *
	 * @return array{value: string, at: int}|null
	 */
	private static function changeOf(array $entry, string $field): ?array {
		$changed = ($entry['changed'] ?? null);
		$new = null;
		if (is_array($changed) === true && is_array($changed[$field] ?? null) === true) {
			$new = ($changed[$field]['new'] ?? null);
		}

		if (is_scalar($new) === false) {
			return null;
		}

		return ['value' => (string)$new, 'at' => self::timeOf(entry: $entry)];
	}//end changeOf()

	/**
	 * Consecutive changes as transitions: each change to another value ends the previous one.
	 *
	 * @param list<array{value: string, at: int}> $changes The changes, oldest first.
	 * @param ReportWorkingClock|null             $clock   The working clock durations are measured on, null for calendar time.
	 *
	 * @return list<array{from: string, to: string, duration: int, rework: bool}>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public static function transitions(array $changes, ?ReportWorkingClock $clock=null): array {
		[$transitions, $current, $visited] = [[], null, []];
		foreach ($changes as $change) {
			if ($current !== null && $change['value'] === $current['value']) {
				continue;
			}

			if ($current !== null) {
				// Rework: the object moves into a status it was in before.
				$transitions[] = self::transitionOf(move: ['from' => $current, 'to' => $change], clock: $clock) + ['rework' => isset($visited[$change['value']])];
			}

			$visited[$change['value']] = true;
			$current = $change;
		}

		return $transitions;
	}//end transitions()

	/**
	 * One move between two consecutive status values, its duration in calendar time or on a working clock.
	 *
	 * @param array{from: array{value: string, at: int}, to: array{value: string, at: int}} $move  The value that was left and the one taken.
	 * @param ReportWorkingClock|null                                                        $clock The working clock, null for calendar time.
	 *
	 * @return array{from: string, to: string, duration: int}
	 */
	private static function transitionOf(array $move, ?ReportWorkingClock $clock): array {
		$duration = max(0, ($move['to']['at'] - $move['from']['at']));
		if ($clock !== null) {
			$duration = $clock->secondsBetween(start: $move['from']['at'], end: $move['to']['at']);
		}

		return ['from' => $move['from']['value'], 'to' => $move['to']['value'], 'duration' => $duration];
	}//end transitionOf()

	/**
	 * The section's grouping, metric and unit, checked before anything is read.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return array{groupBy: string|null, metric: string, unit: int, rework: bool}
	 *
	 * @throws InvalidArgumentException When the type, grouping, metric or unit is not one a status history gives.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public static function plan(array $section): array {
		return [
			'groupBy' => self::groupByOf(section: $section),
			'metric' => self::oneOf(value: (string)($section['metric'] ?? 'count'), allowed: self::METRICS),
			'unit' => self::unitOf(section: $section),
			'rework' => self::reworkOf(section: $section),
		];
	}//end plan()

	/**
	 * Whether the section counts only rework: moves into a status the object was in before.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return bool
	 *
	 * @throws InvalidArgumentException When `rework` is set to something other than true or false.
	 *
	 * @spec openspec/changes/report-status-history-rework/specs/rapportage-bi-export/spec.md#requirement-a-status-history-section-may-count-only-rework
	 */
	private static function reworkOf(array $section): bool {
		$rework = ($section['rework'] ?? false);
		if (is_bool($rework) === false) {
			throw new InvalidArgumentException('A status history section\'s `rework` MUST be true or false');
		}

		return $rework;
	}//end reworkOf()

	/**
	 * The grouping of a grouped section, null for a total.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return string|null
	 *
	 * @throws InvalidArgumentException When the section is of another type, has a second field, or groups by another field.
	 */
	private static function groupByOf(array $section): ?string {
		$type = (string)($section['type'] ?? 'grouped');
		if ($type === 'total') {
			return null;
		}

		if ($type !== 'grouped' || isset($section['columnBy']) === true) {
			throw new InvalidArgumentException('A status history section MUST be of type grouped or total, without `columnBy`');
		}

		return self::oneOf(value: (string)($section['groupBy'] ?? ''), allowed: self::GROUP_FIELDS);
	}//end groupByOf()

	/**
	 * A value that must be one of a list.
	 *
	 * @param string       $value   The value.
	 * @param list<string> $allowed The allowed values.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When the value is not in the list.
	 */
	private static function oneOf(string $value, array $allowed): string {
		if (in_array(needle: $value, haystack: $allowed, strict: true) === false) {
			throw new InvalidArgumentException(sprintf('A status history section cannot use "%s"; use one of: %s', $value, implode(', ', $allowed)));
		}

		return $value;
	}//end oneOf()

	/**
	 * The seconds in the section's `durationUnit`.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return int
	 *
	 * @throws InvalidArgumentException When the unit is unknown.
	 */
	private static function unitOf(array $section): int {
		$name = (string)($section['durationUnit'] ?? 'days');

		return (ReportMetricExpression::DATEDIFF_UNITS[$name] ?? throw new InvalidArgumentException('Unknown status history `durationUnit` "'.$name.'"'));
	}//end unitOf()

	/**
	 * A bucket's value: its count, or its durations measured in the unit (sum, min, max, average, median or P90).
	 *
	 * @param list<int>                                            $durations The durations in seconds.
	 * @param array{groupBy: string|null, metric: string, unit: int, rework: bool} $plan      The plan.
	 *
	 * @return int|float|null Null when a duration metric has no durations.
	 *
	 * @spec openspec/changes/report-status-history-bottleneck/specs/rapportage-bi-export/spec.md#requirement-a-status-history-section-may-score-the-bottleneck-per-status
	 */
	private static function measure(array $durations, array $plan): int|float|null {
		if ($plan['metric'] === 'count') {
			return count($durations);
		}

		if ($durations === []) {
			return null;
		}

		if ($plan['metric'] === 'bottleneck') {
			$hours = self::secondsOf(durations: $durations, metric: 'median') / self::BOTTLENECK_UNIT;

			return round($hours * (float)count($durations), 4);
		}

		return round(self::secondsOf(durations: $durations, metric: $plan['metric']) / (float)$plan['unit'], 4);
	}//end measure()

	/**
	 * The durations folded into one figure in seconds: sum, min, max, median, P90 or, by default, the average.
	 *
	 * @param non-empty-list<int> $durations The durations in seconds.
	 * @param string              $metric    One of METRICS other than count.
	 *
	 * @return float
	 *
	 * @spec openspec/changes/report-status-history-percentiles/specs/rapportage-bi-export/spec.md#requirement-a-status-history-section-may-take-the-median-and-p90-of-the-time-per-status
	 */
	private static function secondsOf(array $durations, string $metric): float {
		return (float)match ($metric) {
			'sum' => array_sum($durations),
			'min' => min($durations),
			'max' => max($durations),
			'median', 'p90' => (new ReportDistribution())->percentile(values: array_map(floatval(...), $durations), rank: self::PERCENTILE_RANKS[$metric]),
			default => array_sum($durations) / count($durations),
		};
	}//end secondsOf()

	/**
	 * A transition's group key; '' for a total.
	 *
	 * @param array{from: string, to: string, duration: int, rework: bool} $transition The transition.
	 * @param string|null                                    $groupBy    One of GROUP_FIELDS, null for a total.
	 *
	 * @return string
	 */
	private static function keyOf(array $transition, ?string $groupBy): string {
		return match ($groupBy) {
			null => '',
			'to' => $transition['to'],
			'transition' => $transition['from'].self::TRANSITION_SEPARATOR.$transition['to'],
			default => $transition['from'],
		};
	}//end keyOf()

	/**
	 * A change's moment as a timestamp; 0 when it has none.
	 *
	 * @param array<string, mixed> $entry The change.
	 *
	 * @return int
	 */
	private static function timeOf(array $entry): int {
		$time = strtotime((string)($entry['created'] ?? ''));
		if ($time === false) {
			return 0;
		}

		return $time;
	}//end timeOf()

	/**
	 * A rendered object's uuid, from `@self` or the top level.
	 *
	 * @param array<string, mixed> $row The rendered object.
	 *
	 * @return string
	 */
	private static function uuidOf(array $row): string {
		$self = $row['@self'] ?? [];
		if (is_array($self) === true && is_string($self['id'] ?? null) === true) {
			return $self['id'];
		}

		if (is_array($self) === true && is_string($self['uuid'] ?? null) === true) {
			return $self['uuid'];
		}

		return (string)($row['id'] ?? $row['uuid'] ?? '');
	}//end uuidOf()
}//end class
