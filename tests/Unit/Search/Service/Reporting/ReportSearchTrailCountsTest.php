<?php

/**
 * Tests for the report counts over the search trail.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Db\SearchTrail;
use DateTime;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\CountableSearchTrailInterface;
use OCA\OpenRegister\Kernel\Contracts\SearchTrailWindow;
use OCA\OpenRegister\Search\Service\Reporting\ReportAdministratorGuard;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSearchTrailCounts;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionRun;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/report-search-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-search-trail
 */
final class ReportSearchTrailCountsTest extends TestCase {
	/** @var list<object{filters: array<string, mixed>, from: DateTime, to: DateTime, limit: ?int}> */
	private array $asked = [];

	/**
	 * A counter over a trail that answers the given count and entries, for an administrator or not.
	 *
	 * @param int               $count   What count() answers.
	 * @param list<SearchTrail> $entries What rows() answers, as entries.
	 * @param bool              $admin   Whether the reader is an administrator.
	 *
	 * @return ReportSearchTrailCounts
	 */
	private function counter(int $count = 0, array $entries = [], bool $admin = true): ReportSearchTrailCounts {
		$trail = $this->createMock(CountableSearchTrailInterface::class);
		$trail->method('count')->willReturnCallback(function (SearchTrailWindow $window) use ($count): int {
			$this->asked[] = (object) ['filters' => $window->filters, 'from' => $window->created->from, 'to' => $window->created->to, 'limit' => null];
			return $count;
		});
		$trail->method('rows')->willReturnCallback(function (SearchTrailWindow $window, int $limit) use ($entries): array {
			$this->asked[] = (object) ['filters' => $window->filters, 'from' => $window->created->from, 'to' => $window->created->to, 'limit' => $limit];
			return array_map(static fn (SearchTrail $entry): array => $entry->jsonSerialize(), $entries);
		});

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->with('admin')->willReturn($admin);

		return new ReportSearchTrailCounts($trail, new ReportAdministratorGuard($session, $groups));
	}

	/**
	 * A section run over March 2026.
	 *
	 * @param array<string,mixed> $section The section.
	 * @param array<string,mixed> $filter  The data source's filter.
	 *
	 * @return ReportSectionRun
	 */
	private function sectionRun(array $section, array $filter = []): ReportSectionRun {
		$source = new ReportSectionSource(['dataSource' => ['type' => 'searchTrail', 'filters' => $filter]], $section);
		return new ReportSectionRun($source, $section, new ReportPeriod('2026-03-01', '2026-03-31'));
	}

	/**
	 * A search trail entry for a register, schema and user.
	 */
	private function entry(int $register, int $schema, string $user): SearchTrail {
		$entry = new SearchTrail();
		$entry->setRegister($register);
		$entry->setSchema($schema);
		$entry->setUser($user);
		return $entry;
	}

	public function testATotalSectionCountsTheEntriesOfThePeriod(): void {
		$data = $this->counter(count: 42)->data($this->sectionRun(['type' => 'total', 'title' => 'Searches']));

		$this->assertSame(['groups' => [['key' => 'Searches', 'value' => 42]]], $data);
		$this->assertSame('2026-03-01 00:00:00', $this->asked[0]->from->format('Y-m-d H:i:s'));
		$this->assertSame('2026-03-31 23:59:59', $this->asked[0]->to->format('Y-m-d H:i:s'));
	}

	public function testAFilterOnTheExpiryReachesTheTrail(): void {
		$this->counter(count: 3)->data($this->sectionRun(['type' => 'total'], ['expires' => 'IS NULL']));

		$this->assertSame(['expires' => 'IS NULL'], $this->asked[0]->filters);
	}

	public function testExpiredReadsAsAnExpiryBeforeTheRenderMoment(): void {
		$before = date('Y-m-d H:i:s');
		$this->counter(count: 2)->data($this->sectionRun(['type' => 'total'], ['expired' => true]));

		$filters = $this->asked[0]->filters;
		$this->assertArrayNotHasKey('expired', $filters);
		$this->assertGreaterThanOrEqual($before, $filters['expires']['before']);
		$this->assertLessThanOrEqual(date('Y-m-d H:i:s'), $filters['expires']['before']);
	}

	public function testExpiredFalseAddsNoExpiryFilter(): void {
		$this->counter(count: 2)->data($this->sectionRun(['type' => 'total'], ['expired' => false]));

		$this->assertSame([], $this->asked[0]->filters);
	}

	public function testAGroupedSectionCountsPerRegisterLargestFirst(): void {
		$entries = [$this->entry(1, 10, 'ada'), $this->entry(2, 20, 'bob'), $this->entry(2, 21, 'ada'), $this->entry(3, 30, 'ada')];

		$data = $this->counter(entries: $entries)->data($this->sectionRun(['type' => 'grouped', 'groupBy' => 'register']));

		$this->assertSame([['key' => '2', 'value' => 2], ['key' => '1', 'value' => 1], ['key' => '3', 'value' => 1]], $data['groups']);
	}

	public function testAGroupedSectionCountsPerUser(): void {
		$entries = [$this->entry(1, 10, 'ada'), $this->entry(2, 20, 'bob'), $this->entry(2, 21, 'ada')];

		$data = $this->counter(entries: $entries)->data($this->sectionRun(['type' => 'grouped', 'groupBy' => 'user']));

		$this->assertSame([['key' => 'ada', 'value' => 2], ['key' => 'bob', 'value' => 1]], $data['groups']);
	}

	public function testAnUnknownGroupFieldIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('A search trail section MUST be total or grouped by one of: register, schema, user');
		$this->counter()->data($this->sectionRun(['type' => 'grouped', 'groupBy' => 'searchTerm']));
	}

	public function testAnUnknownFilterIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('not on: searchTerm');
		$this->counter()->data($this->sectionRun(['type' => 'total'], ['searchTerm' => 'x']));
	}

	public function testATrailLongerThanTheLimitIsRefusedNotCut(): void {
		$entries = array_fill(0, ReportSearchTrailCounts::MAX_ENTRIES + 1, $this->entry(1, 1, 'ada'));

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('narrow the period or the filters');
		$this->counter(entries: $entries)->data($this->sectionRun(['type' => 'grouped', 'groupBy' => 'register']));
	}

	public function testOnlyAnAdministratorReadsTheTrail(): void {
		$this->expectException(NotAuthorizedException::class);
		$this->counter(count: 1, admin: false)->data($this->sectionRun(['type' => 'total']));
	}
}
