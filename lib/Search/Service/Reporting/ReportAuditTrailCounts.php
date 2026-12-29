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
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacPredicateInterface;
use OCA\OpenRegister\Kernel\Contracts\ReadableAuditTrailInterface;
use OCA\OpenRegister\Kernel\Contracts\ReferencedAuditTrailInterface;
use OCA\OpenRegister\Search\Service\Aggregation\AggregateReportPeriods;
use OCP\IUserSession;
use RuntimeException;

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
	public const GROUP_FIELDS = ['action', 'user', 'userName', 'register', 'schema', 'object', 'objectUuid', 'cause'];

	/**
	 * Constructor.
	 *
	 * @param ReadableAuditTrailInterface $trail       The audit trail as far as a user may read it.
	 * @param ReportAuditTrailScope       $scope       Turns the source's register and schema into the ids the trail stores.
	 * @param IUserSession                $userSession Whose rights the count runs with.
	 * @param ReferencedAuditTrailInterface|null $referenced The trail walked by column filters, for a source with a reference scope.
	 * @param MagicRbacPredicateInterface|null   $access     Tells which referenced objects the signed-in user may read.
	 */
	public function __construct(
		private readonly ReadableAuditTrailInterface $trail,
		private readonly ReportAuditTrailScope $scope,
		private readonly IUserSession $userSession,
		private readonly ?ReferencedAuditTrailInterface $referenced=null,
		private readonly ?MagicRbacPredicateInterface $access=null,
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
	 * @throws NotAuthorizedException When nobody is signed in.
	 * @throws \RuntimeException When the named register or schema does not exist.
	 *
	 * @spec openspec/changes/report-audit-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-audit-trail
	 */
	public function data(ReportSectionRun $run): array {
		$metric = (new ReportRecordedMetric())->of(section: $run->section);
		$this->assertScopedPaths(run: $run);
		if ($metric !== null && $run->type() === 'series') {
			throw new InvalidArgumentException('An audit trail metric MUST be on a total or grouped section');
		}

		$counts = $this->counted(run: $run, key: $this->keyOf(run: $run), metric: $metric);
		if ($metric !== null && $run->type() === 'total') {
			return ['groups' => [['key' => (string)($run->section['title'] ?? 'Total'), 'value' => ($counts[''] ?? null)]]];
		}

		return ['groups' => $this->groups(run: $run, counts: $counts)];
	}//end data()

	/**
	 * The readable entries of the section's scope, counted per key.
	 *
	 * @param ReportSectionRun                         $run The section.
	 * @param callable(array<string, mixed>): string $key Names the group an entry counts in.
	 * @param string|null                            $metric The metric over a recorded number, null to count.
	 *
	 * @return array<int|string, int|float|null> Per key, the count or the metric's figure.
	 *
	 * @throws InvalidArgumentException When a filter is unknown or the trail is too long to count.
	 * @throws NotAuthorizedException When nobody is signed in.
	 */
	private function counted(ReportSectionRun $run, callable $key, ?string $metric=null): array {
		$counts = [];
		$values = [];
		$numbers = new ReportRecordedMetric();
		$field = (string)($run->section['field'] ?? '');
		try {
			$recorded = $this->recordedFilters(run: $run);
			foreach ($this->entries(run: $run) as $entry) {
				if ($recorded !== [] && (new ReportRecordedFields())->matches(entry: $entry, filters: $recorded) === false) {
					continue;
				}

				$value = $key($entry);
				$counts[$value] = (($counts[$value] ?? 0) + 1);
				$values[$value] ??= [];
				if ($metric !== null) {
					$values[$value] = $this->withNumber(list: $values[$value], number: $numbers->number(entry: $entry, field: $field));
				}
			}
		} catch (LengthException $e) {
			// The caller can fix this with a shorter period or a filter, so it is a 400, not a 500.
			throw new InvalidArgumentException($e->getMessage(), 0, $e);
		}

		if ($metric === null) {
			return $counts;
		}

		return array_map(static fn (array $list): ?float => $numbers->figure(metric: $metric, values: $list), $values);
	}//end counted()

	/**
	 * The entries a section counts: those whose own object the reader may read, or, for a source with a
	 * reference scope, those whose referenced object the reader may read.
	 *
	 * @param ReportSectionRun $run The section run.
	 *
	 * @return iterable<array<string, mixed>>
	 *
	 * @throws RuntimeException When the source has a reference scope and this install cannot check it.
	 */
	private function entries(ReportSectionRun $run): iterable {
		$reference = $run->source->reference;
		if ($reference === null) {
			return $this->trail->readable(userId: $this->userId(), filters: $this->filters(run: $run));
		}

		if ($this->referenced === null || $this->access === null) {
			throw new RuntimeException('A reference scope cannot be checked here.');
		}

		$this->userId();
		$ids    = $this->scope->referenceIds(source: $run->source);
		$access = $this->access;

		return (new ReportReferenceScope())->keep(
			entries: $this->referenced->referenced(filters: $this->filters(run: $run)),
			field: $reference['field'],
			readable: static fn (array $uuids): ?array => $access->readableUuidsOrNull(registerId: $ids['register'], schemaId: $ids['schema'], uuids: $uuids)
		);
	}//end entries()

	/**
	 * The list with the number added, or unchanged when the entry recorded none.
	 *
	 * @param array<int, float> $list   The numbers so far.
	 * @param float|null        $number The entry's number.
	 *
	 * @return array<int, float>
	 */
	private function withNumber(array $list, ?float $number): array {
		if ($number !== null) {
			$list[] = $number;
		}

		return $list;
	}//end withNumber()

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
		$recorded = new ReportRecordedFields();
		$known = in_array(needle: $field, haystack: self::GROUP_FIELDS, strict: true) === true || $recorded->names(field: $field) === true;
		if ($run->type() !== 'grouped' || $known === false) {
			throw new InvalidArgumentException(
				sprintf(
					'An audit trail section MUST be total, series or grouped by one of: %s, or by a recorded field changed.<path>',
					implode(', ', self::GROUP_FIELDS)
				)
			);
		}

		if ($recorded->names(field: $field) === true) {
			return static fn (array $entry): string => self::label(value: $recorded->value(entry: $entry, field: $field));
		}

		return static fn (array $entry): string => (string)($entry[$field] ?? '');
	}//end groupKey()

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
	 * A grouped section's rows: largest first, then by key, with the listed rows kept.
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

		return (new ReportSectionRows())->withListedRows(groups: $groups, rows: ($run->section['rows'] ?? []));
	}//end ranked()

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
		$columns = $this->columnFilters(run: $run);
		$unknown = array_diff(array_keys($columns), self::FILTER_FIELDS);
		if ($unknown !== []) {
			throw new InvalidArgumentException(
				sprintf(
					'An audit trail source can filter on %s or on a recorded field changed.<path>, not on: %s',
					implode(', ', self::FILTER_FIELDS),
					implode(', ', $unknown)
				)
			);
		}

		$filters = array_merge($columns, $this->scope->ids(source: $run->source));
		$filters['created'] = ['gte' => $run->period->from . ' 00:00:00', 'lt' => $run->period->exclusiveEnd() . ' 00:00:00'];

		return $filters;
	}//end filters()

	/**
	 * The source's filters on the trail's own columns: every filter that does not name a recorded field.
	 *
	 * @param ReportSectionRun $run The section.
	 *
	 * @return array<string, mixed>
	 */
	private function columnFilters(ReportSectionRun $run): array {
		$recorded = new ReportRecordedFields();

		return array_filter(
			$run->source->filter,
			static fn (string $field): bool => $recorded->names(field: $field) === false,
			ARRAY_FILTER_USE_KEY
		);
	}//end columnFilters()

	/**
	 * A section with a reference scope reads only the recorded paths the scope allows.
	 *
	 * @param ReportSectionRun $run The section run.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the section reads another recorded path.
	 */
	private function assertScopedPaths(ReportSectionRun $run): void {
		$reference = $run->source->reference;
		if ($reference === null) {
			return;
		}

		$recorded = new ReportRecordedFields();
		$named    = array_merge(
			array_keys($this->recordedFilters(run: $run)),
			[(string)($run->section['groupBy'] ?? ''), (string)($run->section['field'] ?? '')]
		);
		(new ReportReferenceScope())->assertReadable(
			paths: array_values(array_filter($named, static fn (string $name): bool => $recorded->names(field: $name))),
			scopeField: $reference['field']
		);
	}//end assertScopedPaths()

	/**
	 * The source's filters on recorded fields, applied to each entry after the walk.
	 *
	 * @param ReportSectionRun $run The section.
	 *
	 * @return array<string, mixed>
	 */
	private function recordedFilters(ReportSectionRun $run): array {
		return array_diff_key($run->source->filter, $this->columnFilters(run: $run));
	}//end recordedFilters()

	/**
	 * The group label of a recorded value: a scalar as text, nothing as an empty key.
	 *
	 * @param mixed $value The recorded value.
	 *
	 * @return string
	 */
	private static function label(mixed $value): string {
		if ($value === true) {
			return 'true';
		}

		if ($value === false) {
			return 'false';
		}

		if (is_scalar($value) === true) {
			return (string)$value;
		}

		return '';
	}//end label()

	/**
	 * The signed-in user's id.
	 *
	 * @return string
	 *
	 * @throws NotAuthorizedException When nobody is signed in.
	 */
	private function userId(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new NotAuthorizedException(message: 'You may not render this report template.');
		}

		return $user->getUID();
	}//end userId()
}//end class
