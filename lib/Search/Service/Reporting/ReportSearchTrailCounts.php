<?php

/**
 * OpenRegister report counts over the search trail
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
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use DateTime;
use InvalidArgumentException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\CountableSearchTrailInterface;
use OCA\OpenRegister\Kernel\Contracts\DateSpan;
use OCA\OpenRegister\Kernel\Contracts\SearchTrailWindow;
use OCP\IL10N;

/**
 * The data of a report section whose template reads the data source `searchTrail`.
 *
 * It counts the search trail entries of the period, in total or grouped by
 * register, schema or user. Only administrators read the search trail, as its
 * own API allows.
 *
 * @spec openspec/changes/report-search-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-search-trail
 */
final class ReportSearchTrailCounts {
	/**
	 * The entry columns a section may filter on. A value is a column value, a list of them, `IS NULL` or `IS NOT NULL`;
	 * `expired: true` keeps the entries whose expiry has passed at the render moment.
	 */
	public const FILTER_FIELDS = ['register', 'schema', 'user', 'expires', 'expired'];

	/**
	 * The entry fields a grouped section may group by.
	 */
	public const GROUP_FIELDS = ['register', 'schema', 'user'];

	/**
	 * Constructor.
	 *
	 * @param CountableSearchTrailInterface $trail Counts and lists the search trail.
	 * @param ReportAdministratorGuard      $guard Refuses a reader who is not an administrator.
	 * @param IL10N                         $l10n  Translates the caption of the group without a value.
	 */
	public function __construct(
		private readonly CountableSearchTrailInterface $trail,
		private readonly ReportAdministratorGuard $guard,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The section's data: its groups, each a key and a count.
	 *
	 * @param ReportSectionRun $run The section, its source and its period.
	 *
	 * @return array{groups: list<array{key: string, value: int, label?: string}>}
	 *
	 * @throws NotAuthorizedException When the reader is not an administrator.
	 * @throws InvalidArgumentException When the section asks for something the search trail cannot answer.
	 *
	 * @spec openspec/changes/report-search-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-search-trail
	 */
	public function data(ReportSectionRun $run): array {
		$this->guard->assertAdministrator(message: 'Only administrators may read the search trail in a report.');
		$window = $this->window(run: $run);
		if ($run->type() === 'total') {
			$count = $this->trail->count(window: $window);
			return ['groups' => [['key' => (string)($run->section['title'] ?? 'Total'), 'value' => $count]]];
		}

		$field = $this->groupField(run: $run);
		$groups = (new ReportRankedGroups())->fromCounts(counts: $this->trail->countPerValue(window: $window, column: $field));
		return ['groups' => $this->captioned(groups: $groups)];
	}//end data()

	/**
	 * The groups with the one for entries without a value captioned, as the roll-up section captions it.
	 *
	 * The key stays empty, so the group still means "no value"; only its label is translated.
	 *
	 * @param list<array{key: string, value: int}> $groups The ranked groups.
	 *
	 * @return list<array{key: string, value: int, label?: string}>
	 */
	private function captioned(array $groups): array {
		foreach ($groups as $at => $group) {
			if ($group['key'] === '') {
				$groups[$at]['label'] = $this->l10n->t('(no value)');
			}
		}

		return $groups;
	}//end captioned()

	/**
	 * The section's group field, refused unless the section is grouped by a known field.
	 *
	 * @param ReportSectionRun $run The section.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When the section is not grouped by one of GROUP_FIELDS.
	 */
	private function groupField(ReportSectionRun $run): string {
		$field = (string)($run->section['groupBy'] ?? '');
		if ($run->type() !== 'grouped' || in_array(needle: $field, haystack: self::GROUP_FIELDS, strict: true) === false) {
			throw new InvalidArgumentException(
				sprintf('A search trail section MUST be total or grouped by one of: %s', implode(', ', self::GROUP_FIELDS))
			);
		}

		return $field;
	}//end groupField()

	/**
	 * The period and the section's filters as a search trail window.
	 *
	 * @param ReportSectionRun $run The section.
	 *
	 * @return SearchTrailWindow
	 *
	 * @throws InvalidArgumentException When a filter names a column the search trail cannot filter on.
	 */
	private function window(ReportSectionRun $run): SearchTrailWindow {
		$unknown = array_diff(array_keys($run->source->filter), self::FILTER_FIELDS);
		if ($unknown !== []) {
			throw new InvalidArgumentException(
				sprintf('A search trail source can filter on %s, not on: %s', implode(', ', self::FILTER_FIELDS), implode(', ', $unknown))
			);
		}

		$this->assertFiltersSpecified(filters: $run->source->filter);

		return new SearchTrailWindow(
			filters: $this->withExpiry(filters: $run->source->filter),
			created: new DateSpan(from: new DateTime($run->period->from . ' 00:00:00'), to: new DateTime($run->period->to . ' 23:59:59')),
		);
	}//end window()

	/**
	 * Refuse the filter shapes the search trail does not specify.
	 *
	 * `before` is specified for `expires` only, and `expires` with `expired: true` would let
	 * `expired` replace the filter without a word.
	 *
	 * @param array<string, mixed> $filters The section's filters.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a filter is not one the search trail specifies.
	 */
	private function assertFiltersSpecified(array $filters): void {
		if (array_key_exists(key: 'expires', array: $filters) === true && ($filters['expired'] ?? false) === true) {
			throw new InvalidArgumentException('A search trail section cannot set both an `expires` filter and `expired: true`; use one of them.');
		}

		foreach ($filters as $column => $value) {
			if (is_array($value) === true) {
				$this->assertBoundSpecified(column: (string)$column, value: $value);
			}
		}
	}//end assertFiltersSpecified()

	/**
	 * Refuse a moment bound a section may not set: `beforeNow` anywhere, `before` outside `expires`.
	 *
	 * @param string       $column The filtered column.
	 * @param array<mixed> $value  Its array filter value.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the bound is not one the search trail specifies for the column.
	 */
	private function assertBoundSpecified(string $column, array $value): void {
		if (array_key_exists(key: 'beforeNow', array: $value) === true) {
			throw new InvalidArgumentException(sprintf('`beforeNow` is not a search trail filter; use `expired: true` instead of it on `%s`.', $column));
		}

		if ($column !== 'expires' && array_key_exists(key: 'before', array: $value) === true) {
			throw new InvalidArgumentException(sprintf('The `before` filter is accepted on `expires` only, not on `%s`.', $column));
		}
	}//end assertBoundSpecified()

	/**
	 * The filters with `expired: true` read as an expiry before the render moment, taken from the
	 * database clock because `expires` is compared with that clock where it is cleared.
	 *
	 * @param array<string, mixed> $filters The section's filters.
	 *
	 * @return array<string, mixed>
	 */
	private function withExpiry(array $filters): array {
		$expired = ($filters['expired'] ?? false);
		unset($filters['expired']);
		if ($expired === true) {
			$filters['expires'] = ['beforeNow' => true];
		}

		return $filters;
	}//end withExpiry()
}//end class
