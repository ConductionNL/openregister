<?php

/**
 * Counts one report section over the audit trail, with the caller's rights.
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
 * @spec openspec/changes/report-audit-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-audit-trail
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;
use LengthException;
use OCA\OpenRegister\Search\Service\Aggregation\AggregateReportPeriods;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;

/**
 * A total, grouped or series section whose template's `dataSource.type` is
 * `auditTrail`: it counts the entries of the audit trail that the signed-in
 * user may read, so an entry about an object the user cannot read is never
 * counted.
 */
class ReportAuditTrailCounts {
	/**
	 * The entry fields a section may filter on, besides register, schema and the period.
	 *
	 * @var array<int, string>
	 */
	public const FILTER_FIELDS = ['action', 'user', 'object', 'cause'];

	/**
	 * The entry fields a grouped section may group by.
	 *
	 * @var array<int, string>
	 */
	public const GROUP_FIELDS = ['action', 'user', 'userName', 'register', 'schema', 'object', 'objectUuid', 'cause', 'purpose'];

	/**
	 * Constructor.
	 *
	 * @param ReportAuditTrailReader       $reader  The audit trail as the signed-in user may read it.
	 * @param ReportAuditTrailScope        $scope   Turns the source's register and schema into the ids the trail stores.
	 * @param ReportAuditTrailEntries|null $entries Lists the entries of an `entries` section; without it the objects stay unnamed.
	 */
	public function __construct(
		private readonly ReportAuditTrailReader $reader,
		private readonly ReportAuditTrailScope $scope,
		private readonly ?ReportAuditTrailEntries $entries = null,
	) {
	}//end __construct()

	/**
	 * A section's data over the audit trail, as `{groups: [{key, value}]}`.
	 *
	 * @param ReportSectionRun $run The section, the register, schema and filters it counts, and the period on the entry's `created`.
	 *
	 * @return array{groups: array<int, array<string, mixed>>}
	 *
	 * @throws InvalidArgumentException When the section type, a filter or the grouping field is not one the trail has,
	 *                                  or the trail is too long to count over this period and filters.
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When nobody is signed in.
	 * @throws \RuntimeException When the named register or schema does not exist.
	 *
	 * @spec openspec/changes/report-audit-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-audit-trail
	 */
	public function data(ReportSectionRun $run): array {
		if ($run->type() === 'entries') {
			return $this->listed(run: $run);
		}

		$counts = $this->counted(run: $run, key: $this->keyOf(run: $run));

		return ['groups' => $this->groups(run: $run, counts: $counts)];
	}//end data()

	/**
	 * An `entries` section: the readable entries of the period, one row each.
	 *
	 * @param ReportSectionRun $run The section, its source and the period.
	 *
	 * @return array{groups: array<int, mixed>, table: array{columns: array<int, string>, rows: array<int, array<int, string>>}}
	 *
	 * @throws InvalidArgumentException When a column is not one the trail carries, or the trail is too long for this period.
	 *
	 * @spec openspec/changes/report-audit-trail-entries/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-list-audit-trail-entries
	 */
	private function listed(ReportSectionRun $run): array {
		$list    = ($this->entries ?? new ReportAuditTrailEntries());
		$columns = $list->columns(section: $run->section);
		try {
			return $list->table(columns: $columns, entries: $this->reader->readable(filters: $this->filters(run: $run)));
		} catch (LengthException $e) {
			throw new InvalidArgumentException($e->getMessage(), 0, $e);
		}
	}//end listed()

	/**
	 * The readable entries of the section's scope, counted per key.
	 *
	 * @param ReportSectionRun                         $run The section.
	 * @param callable(array<string, mixed>): string $key Names the group an entry counts in.
	 *
	 * @return array<int|string, int>
	 *
	 * @throws InvalidArgumentException When a filter is unknown or the trail is too long to count.
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When nobody is signed in.
	 */
	private function counted(ReportSectionRun $run, callable $key): array {
		$counts = [];
		try {
			foreach ($this->reader->readable(filters: $this->filters(run: $run)) as $entry) {
				$value = $key($entry);
				$counts[$value] = (($counts[$value] ?? 0) + 1);
			}
		} catch (LengthException $e) {
			// The caller can fix this with a shorter period or a filter, so it is a 400, not a 500.
			throw new InvalidArgumentException($e->getMessage(), 0, $e);
		}

		return $counts;
	}//end counted()

	/**
	 * The function that names the group an entry counts in, by section type.
	 *
	 * @param ReportSectionRun $run The section.
	 *
	 * @return callable(array<string, mixed>): string
	 *
	 * @throws InvalidArgumentException When the type or grouping field is not one the trail has.
	 */
	private function keyOf(ReportSectionRun $run): callable {
		if ($run->type() === 'total') {
			return static fn (): string => '';
		}

		if ($run->type() === 'series') {
			$gap = $run->interval();
			// The label of an entry's moment is the label of the bucket that holds it.
			return static fn (array $entry): string => AggregateReportPeriods::label(key: (string)($entry['created'] ?? ''), gap: $gap);
		}

		return $this->groupKey(run: $run);
	}//end keyOf()

	/**
	 * The key of a grouped section: the entry's value of the grouping field.
	 *
	 * @param ReportSectionRun $run The section.
	 *
	 * @return callable(array<string, mixed>): string
	 *
	 * @throws InvalidArgumentException When the section is not grouped by a field the trail has.
	 */
	private function groupKey(ReportSectionRun $run): callable {
		$field = (string)($run->section['groupBy'] ?? '');
		if ($run->type() !== 'grouped' || in_array(needle: $field, haystack: self::GROUP_FIELDS, strict: true) === false) {
			throw new InvalidArgumentException(
				sprintf('An audit trail section MUST be total, series, entries or grouped by one of: %s', implode(', ', self::GROUP_FIELDS))
			);
		}

		if ($field === 'purpose') {
			return static fn (array $entry): string => self::purposeOf(entry: $entry);
		}

		return static fn (array $entry): string => (string)($entry[$field] ?? '');
	}//end groupKey()

	/**
	 * The purpose an entry was written under, or `null` when nobody declared one.
	 *
	 * The entry carries the sealed copy in its result summary; the purpose column is the indexed
	 * projection of that value and stays outside the entry's canonical form. An unattributed entry
	 * counts under the key `null` instead of being left out, so the report cannot say that
	 * doelbinding is complete when it is not.
	 *
	 * @param array<string, mixed> $entry A readable audit trail entry.
	 *
	 * @return string The purpose code, or `null`.
	 */
	private static function purposeOf(array $entry): string {
		$purpose = ($entry['purpose'] ?? null);
		$summary = ($entry['resultSummary'] ?? null);
		if ($purpose === null && is_array($summary) === true) {
			$purpose = ($summary['purpose'] ?? null);
		}

		if (is_string($purpose) === true && $purpose !== '') {
			return $purpose;
		}

		return 'null';
	}//end purposeOf()

	/**
	 * The groups a section answers with, from the counts per key.
	 *
	 * @param ReportSectionRun       $run    The section.
	 * @param array<int|string, int> $counts The entries per key.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function groups(ReportSectionRun $run, array $counts): array {
		if ($run->type() === 'total') {
			return [['key' => (string)($run->section['title'] ?? 'Total'), 'value' => array_sum($counts)]];
		}

		if ($run->type() === 'series') {
			return $this->series(run: $run, counts: $counts);
		}

		return $this->ranked(run: $run, counts: $counts);
	}//end groups()

	/**
	 * Every bucket of the period, labelled, with the entries counted under its label.
	 *
	 * @param ReportSectionRun       $run    The section.
	 * @param array<int|string, int> $counts The entries per bucket label.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function series(ReportSectionRun $run, array $counts): array {
		$series = $run->period->labelledSeries(groups: [], gap: $run->interval());
		foreach ($series as $index => $bucket) {
			$series[$index]['value'] = ($counts[(string)$bucket['key']] ?? 0);
		}

		return $series;
	}//end series()

	/**
	 * A grouped section's rows: largest first, then by key, with the listed rows kept,
	 * then ordered and cut as the section asks.
	 *
	 * @param ReportSectionRun       $run    The section.
	 * @param array<int|string, int> $counts The entries per group.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function ranked(ReportSectionRun $run, array $counts): array {
		$groups = [];
		foreach ($counts as $key => $value) {
			$groups[] = ['key' => (string)$key, 'value' => $value];
		}

		// Largest first, then by key, so a report reads the same on every render.
		usort(
			$groups,
			static fn (array $left, array $right): int => [$right['value'], $left['key']] <=> [$left['value'], $right['key']]
		);

		return self::shaped(run: $run, groups: $groups);
	}//end ranked()

	/**
	 * The groups with the listed rows kept, then ordered and cut; without `other` the trail keeps only the `limit` largest groups.
	 *
	 * @param ReportSectionRun                 $run    The section.
	 * @param array<int, array<string, mixed>> $groups The groups, largest first, then by key.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws InvalidArgumentException When `limit` or another ordering option is malformed.
	 *
	 * @spec openspec/changes/report-audit-trail-entries/specs/rapportage-bi-export/spec.md#requirement-a-grouped-section-can-keep-its-largest-groups
	 */
	private static function shaped(ReportSectionRun $run, array $groups): array {
		$section = ['metric' => AggregationQuery::METRIC_COUNT] + $run->section + ['other' => false];
		$rows    = new ReportSectionRows();
		$rows->assertRanking(section: $section, index: (string)($run->section['title'] ?? 'audit trail'));

		return $rows->shaped(groups: $groups, section: $section);
	}//end shaped()

	/**
	 * The column filters of the walk: register, schema, the section's filters and the period.
	 *
	 * @param ReportSectionRun $run The section.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When a filter names a field the trail cannot be filtered on.
	 * @throws \RuntimeException When the named register or schema does not exist.
	 */
	private function filters(ReportSectionRun $run): array {
		$unknown = array_diff(array_keys($run->source->filter), self::FILTER_FIELDS);
		if ($unknown !== []) {
			throw new InvalidArgumentException(
				sprintf('An audit trail source can filter on %s, not on: %s', implode(', ', self::FILTER_FIELDS), implode(', ', $unknown))
			);
		}

		$filters = array_merge($run->source->filter, $this->scope->ids(source: $run->source));
		$filters['created'] = ['gte' => $run->period->from . ' 00:00:00', 'lt' => $run->period->exclusiveEnd() . ' 00:00:00'];

		return $filters;
	}//end filters()
}//end class
