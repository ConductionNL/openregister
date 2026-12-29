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
use OCA\OpenRegister\Db\SearchTrail;
use OCA\OpenRegister\Db\SearchTrail\SearchTrailLogInterface;
use OCA\OpenRegister\Db\SearchTrailCriteria;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\IGroupManager;
use OCP\IUserSession;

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
	 * The most entries one grouped section reads; a longer walk is refused, never cut short.
	 */
	public const MAX_ENTRIES = 50000;

	/**
	 * Constructor.
	 *
	 * @param SearchTrailLogInterface $trail       Counts and lists the search trail.
	 * @param IUserSession            $userSession The signed-in reader.
	 * @param IGroupManager           $groups      Says whether the reader is an administrator.
	 */
	public function __construct(
		private readonly SearchTrailLogInterface $trail,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groups,
	) {
	}//end __construct()

	/**
	 * The section's data: its groups, each a key and a count.
	 *
	 * @param ReportSectionRun $run The section, its source and its period.
	 *
	 * @return array{groups: list<array{key: string, value: int}>}
	 *
	 * @throws NotAuthorizedException When the reader is not an administrator.
	 * @throws InvalidArgumentException When the section asks for something the search trail cannot answer.
	 *
	 * @spec openspec/changes/report-search-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-search-trail
	 */
	public function data(ReportSectionRun $run): array {
		$this->assertAdministrator();
		$criteria = $this->criteria(run: $run);
		if ($run->type() === 'total') {
			return ['groups' => [['key' => (string)($run->section['title'] ?? 'Total'), 'value' => $this->trail->count(criteria: $criteria)]]];
		}

		return ['groups' => $this->grouped(run: $run, criteria: $criteria)];
	}//end data()

	/**
	 * The counts per value of the section's group field, largest first and then by key.
	 *
	 * @param ReportSectionRun    $run      The section.
	 * @param SearchTrailCriteria $criteria The period and filters.
	 *
	 * @return list<array{key: string, value: int}>
	 *
	 * @throws InvalidArgumentException When the section is not grouped by a known field, or the trail is too long.
	 */
	private function grouped(ReportSectionRun $run, SearchTrailCriteria $criteria): array {
		$field = (string)($run->section['groupBy'] ?? '');
		if ($run->type() !== 'grouped' || in_array(needle: $field, haystack: self::GROUP_FIELDS, strict: true) === false) {
			throw new InvalidArgumentException(
				sprintf('A search trail section MUST be total or grouped by one of: %s', implode(', ', self::GROUP_FIELDS))
			);
		}

		$entries = $this->trail->findAll(query: new ListQuery(limit: (self::MAX_ENTRIES + 1)), criteria: $criteria);
		if (count($entries) > self::MAX_ENTRIES) {
			throw new InvalidArgumentException(
				sprintf('A search trail section reads at most %d entries; narrow the period or the filters.', self::MAX_ENTRIES)
			);
		}

		$counts = [];
		foreach ($entries as $entry) {
			$key = $this->valueOf(entry: $entry, field: $field);
			$counts[$key] = (($counts[$key] ?? 0) + 1);
		}

		$groups = [];
		foreach ($counts as $key => $value) {
			$groups[] = ['key' => (string)$key, 'value' => $value];
		}

		usort(
			$groups,
			static fn (array $left, array $right): int => [$right['value'], $left['key']] <=> [$left['value'], $right['key']]
		);

		return $groups;
	}//end grouped()

	/**
	 * One entry's value of a group field, as text.
	 *
	 * @param SearchTrail $entry The entry.
	 * @param string      $field One of GROUP_FIELDS.
	 *
	 * @return string
	 */
	private function valueOf(SearchTrail $entry, string $field): string {
		return (string)($entry->jsonSerialize()[$field] ?? '');
	}//end valueOf()

	/**
	 * The period and the section's filters as search trail criteria.
	 *
	 * @param ReportSectionRun $run The section.
	 *
	 * @return SearchTrailCriteria
	 *
	 * @throws InvalidArgumentException When a filter names a column the search trail cannot filter on.
	 */
	private function criteria(ReportSectionRun $run): SearchTrailCriteria {
		$unknown = array_diff(array_keys($run->source->filter), self::FILTER_FIELDS);
		if ($unknown !== []) {
			throw new InvalidArgumentException(
				sprintf('A search trail source can filter on %s, not on: %s', implode(', ', self::FILTER_FIELDS), implode(', ', $unknown))
			);
		}

		return new SearchTrailCriteria(
			filters: $this->withExpiry(filters: $run->source->filter),
			from: new DateTime($run->period->from . ' 00:00:00'),
			to: new DateTime($run->period->to . ' 23:59:59'),
		);
	}//end criteria()

	/**
	 * The filters with `expired: true` read as an expiry before the render moment.
	 *
	 * @param array<string, mixed> $filters The section's filters.
	 *
	 * @return array<string, mixed>
	 */
	private function withExpiry(array $filters): array {
		$expired = ($filters['expired'] ?? false);
		unset($filters['expired']);
		if ($expired === true) {
			$filters['expires'] = ['before' => (new DateTime())->format('Y-m-d H:i:s')];
		}

		return $filters;
	}//end withExpiry()

	/**
	 * Refuse a reader who is not an administrator.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When nobody is signed in, or the reader is not an administrator.
	 */
	private function assertAdministrator(): void {
		$user = $this->userSession->getUser();
		if ($user === null || $this->groups->isAdmin($user->getUID()) === false) {
			throw new NotAuthorizedException(message: 'Only administrators may read the search trail in a report.');
		}
	}//end assertAdministrator()
}//end class
