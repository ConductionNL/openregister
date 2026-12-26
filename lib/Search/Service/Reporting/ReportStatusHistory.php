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
	 */
	public const METRICS = ['count', 'avg', 'sum', 'min', 'max'];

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
	 * The section's groups: one total row, or one row per status, `from`, `to` or transition.
	 *
	 * @param ReportSectionSource  $source  Where the section counts; its `statusField` is the field.
	 * @param array<string, mixed> $section The section: `type`, `groupBy`, `metric`, `durationUnit`, `rows`.
	 * @param array<string, mixed> $filter  The source filter, narrowed to the period.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws InvalidArgumentException When the section asks for something a status history cannot give.
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller may not read the schema or the field.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function groups(ReportSectionSource $source, array $section, array $filter): array {
		$plan = self::plan(section: $section);
		$field = (string)$source->statusField;

		[$register, $schema] = $this->reader->pair(registerRef: $source->register, schemaRef: $source->schema);
		$buckets = [];
		foreach ($this->reader->rows(register: $register, schema: $schema, filter: $filter, fields: [$field]) as $row) {
			foreach ($this->transitionsOf(row: $row, field: $field) as $transition) {
				$key = (string)($section['title'] ?? 'Total');
				if ($plan['groupBy'] !== null) {
					$key = self::keyOf(transition: $transition, groupBy: $plan['groupBy']);
				}

				$buckets[$key][] = $transition['duration'];
			}
		}

		if ($plan['groupBy'] === null) {
			$key = (string)($section['title'] ?? 'Total');
			return [['key' => $key, 'value' => self::measure(durations: ($buckets[$key] ?? []), plan: $plan)]];
		}

		$groups = [];
		foreach ($buckets as $key => $durations) {
			$groups[] = ['key' => (string)$key, 'value' => self::measure(durations: $durations, plan: $plan)];
		}

		return (new ReportSectionRows())->withListedRows(groups: $groups, rows: ($section['rows'] ?? []));
	}//end groups()

	/**
	 * The transitions of one object's field, oldest first.
	 *
	 * @param array<string, mixed> $row   The rendered object.
	 * @param string               $field The status field.
	 *
	 * @return list<array{from: string, to: string, duration: int}>
	 */
	private function transitionsOf(array $row, string $field): array {
		$uuid = self::uuidOf(row: $row);
		if ($uuid === '') {
			return [];
		}

		return self::transitions(changes: self::changesOf(entries: $this->trail->findChangesForObject(objectUuid: $uuid), field: $field));
	}//end transitionsOf()

	/**
	 * The value the field took at each change, oldest first.
	 *
	 * @param array<int, array<string, mixed>> $entries The object's audit entries, in any order.
	 * @param string                           $field   The status field.
	 *
	 * @return list<array{value: string, at: int}>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public static function changesOf(array $entries, string $field): array {
		usort(
			$entries,
			static fn (array $left, array $right): int => self::orderOf(entry: $left) <=> self::orderOf(entry: $right)
		);

		$changes = [];
		foreach ($entries as $entry) {
			$change = (($entry['changed'] ?? [])[$field] ?? null);
			if (is_array($change) === false || array_key_exists('new', $change) === false) {
				continue;
			}

			$value = $change['new'];
			if (is_scalar($value) === false) {
				continue;
			}

			$changes[] = ['value' => (string)$value, 'at' => self::timeOf(entry: $entry)];
		}

		return $changes;
	}//end changesOf()

	/**
	 * Consecutive changes as transitions: each change to another value ends the previous one.
	 *
	 * @param list<array{value: string, at: int}> $changes The changes, oldest first.
	 *
	 * @return list<array{from: string, to: string, duration: int}>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public static function transitions(array $changes): array {
		$transitions = [];
		$current = null;
		foreach ($changes as $change) {
			if ($current !== null && $change['value'] !== $current['value']) {
				$transitions[] = ['from' => $current['value'], 'to' => $change['value'], 'duration' => max(0, $change['at'] - $current['at'])];
			}

			if ($current === null || $change['value'] !== $current['value']) {
				$current = $change;
			}
		}

		return $transitions;
	}//end transitions()

	/**
	 * The section's grouping, metric and unit, checked before anything is read.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return array{groupBy: string|null, metric: string, unit: int}
	 *
	 * @throws InvalidArgumentException When the type, grouping, metric or unit is not one a status history gives.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public static function plan(array $section): array {
		$type = (string)($section['type'] ?? 'grouped');
		if ($type !== 'grouped' && $type !== 'total') {
			throw new InvalidArgumentException('A status history section MUST be of type grouped or total');
		}

		$groupBy = null;
		if ($type === 'grouped') {
			$groupBy = (string)($section['groupBy'] ?? '');
			if (in_array(needle: $groupBy, haystack: self::GROUP_FIELDS, strict: true) === false || isset($section['columnBy']) === true) {
				throw new InvalidArgumentException('A status history section MUST group by one of: '.implode(', ', self::GROUP_FIELDS));
			}
		}

		$metric = (string)($section['metric'] ?? 'count');
		if (in_array(needle: $metric, haystack: self::METRICS, strict: true) === false) {
			throw new InvalidArgumentException('A status history section MUST measure one of: '.implode(', ', self::METRICS));
		}

		$unitName = (string)($section['durationUnit'] ?? 'days');
		$unit = (ReportMetricExpression::DATEDIFF_UNITS[$unitName] ?? null);
		if ($unit === null) {
			throw new InvalidArgumentException('Unknown status history `durationUnit` "'.$unitName.'"');
		}

		return ['groupBy' => $groupBy, 'metric' => $metric, 'unit' => $unit];
	}//end plan()

	/**
	 * A bucket's value: its count, or its durations measured in the unit.
	 *
	 * @param list<int>                                            $durations The durations in seconds.
	 * @param array{groupBy: string|null, metric: string, unit: int} $plan      The plan.
	 *
	 * @return int|float|null Null when a duration metric has no durations.
	 */
	private static function measure(array $durations, array $plan): int|float|null {
		if ($plan['metric'] === 'count') {
			return count($durations);
		}

		if ($durations === []) {
			return null;
		}

		$seconds = match ($plan['metric']) {
			'sum' => array_sum($durations),
			'min' => min($durations),
			'max' => max($durations),
			default => array_sum($durations) / count($durations),
		};

		return round((float)$seconds / (float)$plan['unit'], 4);
	}//end measure()

	/**
	 * A transition's group key.
	 *
	 * @param array{from: string, to: string, duration: int} $transition The transition.
	 * @param string                                         $groupBy    One of GROUP_FIELDS.
	 *
	 * @return string
	 */
	private static function keyOf(array $transition, string $groupBy): string {
		return match ($groupBy) {
			'to' => $transition['to'],
			'transition' => $transition['from'].self::TRANSITION_SEPARATOR.$transition['to'],
			default => $transition['from'],
		};
	}//end keyOf()

	/**
	 * An audit entry's place in time: its timestamp, then its id.
	 *
	 * @param array<string, mixed> $entry The entry.
	 *
	 * @return array{0: int, 1: int}
	 */
	private static function orderOf(array $entry): array {
		return [self::timeOf(entry: $entry), (int)($entry['id'] ?? 0)];
	}//end orderOf()

	/**
	 * An audit entry's time as a timestamp: when the change happened (`occurredAt`, set on
	 * history brought in by an import), else when it was written; 0 when it has neither.
	 *
	 * @param array<string, mixed> $entry The entry.
	 *
	 * @return int
	 */
	private static function timeOf(array $entry): int {
		$created = ($entry['occurredAt'] ?? null);
		if (is_string($created) === false || $created === '') {
			$created = ($entry['created'] ?? null);
		}

		if (is_string($created) === false || $created === '') {
			return 0;
		}

		$time = strtotime($created);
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
