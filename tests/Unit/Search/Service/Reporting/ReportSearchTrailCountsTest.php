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
use OCP\IL10N;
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
		$trail = $this->createMock(type: CountableSearchTrailInterface::class);
		$trail->method('count')->willReturnCallback(function (SearchTrailWindow $window) use ($count): int {
			$this->asked[] = (object) ['filters' => $window->filters, 'from' => $window->created->from, 'to' => $window->created->to, 'limit' => null];
			return $count;
		});
		$trail->expects($this->never())->method('rows');
		$trail->method('countPerValue')->willReturnCallback(function (SearchTrailWindow $window, string $column) use ($entries): array {
			$this->asked[] = (object) ['filters' => $window->filters, 'from' => $window->created->from, 'to' => $window->created->to, 'limit' => null, 'column' => $column];
			return array_count_values(array_map(static fn (SearchTrail $entry): string => (string)($entry->jsonSerialize()[$column] ?? ''), $entries));
		});

		$user = $this->createMock(type: IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(type: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(type: IGroupManager::class);
		$groups->method('isAdmin')->with('admin')->willReturn($admin);

		$l10n = $this->createMock(type: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'nl:' . $text);

		return new ReportSearchTrailCounts(trail: $trail, guard: new ReportAdministratorGuard(userSession: $session, groups: $groups), l10n: $l10n);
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
		$source = new ReportSectionSource(template: ['dataSource' => ['type' => 'searchTrail', 'filters' => $filter]], section: $section);
		return new ReportSectionRun(source: $source, section: $section, period: new ReportPeriod(from: '2026-03-01', to: '2026-03-31'));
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
		$data = $this->counter(count: 42)->data($this->sectionRun(section: ['type' => 'total', 'title' => 'Searches']));

		$this->assertSame(expected: ['groups' => [['key' => 'Searches', 'value' => 42]]], actual: $data);
		$this->assertSame(expected: '2026-03-01 00:00:00', actual: $this->asked[0]->from->format('Y-m-d H:i:s'));
		$this->assertSame(expected: '2026-03-31 23:59:59', actual: $this->asked[0]->to->format('Y-m-d H:i:s'));
	}

	public function testAFilterOnTheExpiryReachesTheTrail(): void {
		$this->counter(count: 3)->data($this->sectionRun(section: ['type' => 'total'], filter: ['expires' => 'IS NULL']));

		$this->assertSame(expected: ['expires' => 'IS NULL'], actual: $this->asked[0]->filters);
	}

	public function testExpiredReadsAsAnExpiryBeforeTheDatabaseClock(): void {
		$this->counter(count: 2)->data($this->sectionRun(section: ['type' => 'total'], filter: ['expired' => true]));

		$filters = $this->asked[0]->filters;
		$this->assertArrayNotHasKey(key: 'expired', array: $filters);
		$this->assertSame(expected: ['expires' => ['beforeNow' => true]], actual: $filters);
	}

	public function testASectionCannotSetBeforeNowItself(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage(message: '`beforeNow` is not a search trail filter');
		$this->counter()->data($this->sectionRun(section: ['type' => 'total'], filter: ['expires' => ['beforeNow' => true]]));
	}

	public function testExpiredFalseAddsNoExpiryFilter(): void {
		$this->counter(count: 2)->data($this->sectionRun(section: ['type' => 'total'], filter: ['expired' => false]));

		$this->assertSame(expected: [], actual: $this->asked[0]->filters);
	}

	public function testAGroupedSectionCountsPerRegisterLargestFirst(): void {
		$entries = [$this->entry(register: 1, schema: 10, user: 'ada'), $this->entry(register: 2, schema: 20, user: 'bob'), $this->entry(register: 2, schema: 21, user: 'ada'), $this->entry(register: 3, schema: 30, user: 'ada')];

		$data = $this->counter(entries: $entries)->data($this->sectionRun(section: ['type' => 'grouped', 'groupBy' => 'register']));

		$this->assertSame(expected: [['key' => '2', 'value' => 2], ['key' => '1', 'value' => 1], ['key' => '3', 'value' => 1]], actual: $data['groups']);
	}

	public function testAGroupedSectionCountsPerUser(): void {
		$entries = [$this->entry(register: 1, schema: 10, user: 'ada'), $this->entry(register: 2, schema: 20, user: 'bob'), $this->entry(register: 2, schema: 21, user: 'ada')];

		$data = $this->counter(entries: $entries)->data($this->sectionRun(section: ['type' => 'grouped', 'groupBy' => 'user']));

		$this->assertSame(expected: [['key' => 'ada', 'value' => 2], ['key' => 'bob', 'value' => 1]], actual: $data['groups']);
	}

	public function testAnUnknownGroupFieldIsRefused(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'A search trail section MUST be total or grouped by one of: register, schema, user');
		$this->counter()->data($this->sectionRun(section: ['type' => 'grouped', 'groupBy' => 'searchTerm']));
	}

	public function testAnUnknownFilterIsRefused(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'not on: searchTerm');
		$this->counter()->data($this->sectionRun(section: ['type' => 'total'], filter: ['searchTerm' => 'x']));
	}

	public function testBeforeIsRefusedOnAColumnOtherThanExpires(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'The `before` filter is accepted on `expires` only, not on `user`.');
		$this->counter()->data($this->sectionRun(section: ['type' => 'total'], filter: ['user' => ['before' => '2026-03-15 00:00:00']]));
	}

	public function testBeforeIsAcceptedOnExpires(): void {
		$this->counter(count: 1)->data($this->sectionRun(section: ['type' => 'total'], filter: ['expires' => ['before' => '2026-03-15 00:00:00']]));

		$this->assertSame(expected: ['expires' => ['before' => '2026-03-15 00:00:00']], actual: $this->asked[0]->filters);
	}

	public function testAnExpiresFilterTogetherWithExpiredIsRefused(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'cannot set both an `expires` filter and `expired: true`');
		$this->counter()->data($this->sectionRun(section: ['type' => 'total'], filter: ['expires' => 'IS NULL', 'expired' => true]));
	}

	public function testExpiresTogetherWithExpiredFalseIsAccepted(): void {
		$this->counter(count: 1)->data($this->sectionRun(section: ['type' => 'total'], filter: ['expires' => 'IS NULL', 'expired' => false]));

		$this->assertSame(expected: ['expires' => 'IS NULL'], actual: $this->asked[0]->filters);
	}

	public function testTheGroupWithoutAValueIsCaptionedAndKeepsAnEmptyKey(): void {
		$entries = [$this->entry(register: 1, schema: 10, user: 'ada'), $this->entry(register: 1, schema: 10, user: ''), $this->entry(register: 1, schema: 10, user: '')];

		$data = $this->counter(entries: $entries)->data($this->sectionRun(section: ['type' => 'grouped', 'groupBy' => 'user']));

		$this->assertSame(expected: [['key' => '', 'value' => 2, 'label' => 'nl:(no value)'], ['key' => 'ada', 'value' => 1]], actual: $data['groups']);
	}

	public function testAGroupedSectionIsCountedByTheTrailNotReadIntoPhp(): void {
		$entries = array_fill(0, 50001, $this->entry(register: 1, schema: 1, user: 'ada'));

		$data = $this->counter(entries: $entries)->data($this->sectionRun(section: ['type' => 'grouped', 'groupBy' => 'register']));

		$this->assertSame(expected: [['key' => '1', 'value' => 50001]], actual: $data['groups']);
		$this->assertSame(expected: 'register', actual: $this->asked[0]->column);
	}

	public function testOnlyAnAdministratorReadsTheTrail(): void {
		$this->expectException(exception: NotAuthorizedException::class);
		$this->counter(count: 1, admin: false)->data($this->sectionRun(section: ['type' => 'total']));
	}
}
