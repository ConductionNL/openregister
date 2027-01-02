<?php

/**
 * The search trail mapper against its migrated table.
 *
 * SearchTrailMapper was only reached through mocked query builders (golden
 * tests). These tests run its writes and list queries as SQL on
 * `openregister_search_trails`: a search recorded with its parameters, request
 * and user; trails filtered by column (single value, comma list, any-of list,
 * IS NULL / IS NOT NULL), unknown and underscore filters ignored, searched in
 * term, uri and user agent, narrowed to a created window, sorted, paged and
 * counted.
 *
 * It needs a Nextcloud server's classes for the migrated table, like the other
 * MigratedSqliteDatabase tests, so it runs in CI and not in a bare clone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\SearchTrail;
use OCA\OpenRegister\Db\SearchTrailCriteria;
use OCA\OpenRegister\Db\SearchTrailMapper;
use OCA\OpenRegister\Db\SearchTrailOutcome;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\AppFramework\Db\DoesNotExistException;
use OCA\OpenRegister\Service\AuditSessionDigest;
use OCP\IConfig;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Db\SearchTrailMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\SearchTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\SearchTrailCriteria::class)]
#[UsesClass(\OCA\OpenRegister\Db\SearchTrailOutcome::class)]
#[UsesClass(\OCA\OpenRegister\Db\SearchTrail\SearchTrailPage::class)]
#[UsesClass(\OCA\OpenRegister\Db\SearchTrail\SearchTrailFilterRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\SearchTrail\SearchTrailStatistics::class)]
#[UsesClass(\OCA\OpenRegister\Db\SearchTrail\CreatedRange::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\TypedFieldsJson::class)]
#[UsesClass(\OCA\OpenRegister\Service\AuditSessionDigest::class)]
class SearchTrailMapperMigratedTest extends TestCase {

	private MigratedSqliteDatabase $database;

	/**
	 * Headers the fake request answers.
	 *
	 * @var array<string, string>
	 */
	private array $headers = [];

	private ?IUser $user = null;

	private int $stored = 0;

	protected function setUp(): void {
		$this->database = new MigratedSqliteDatabase($this, ['openregister_search_trails']);
	}//end setUp()

	/**
	 * A mapper whose request and session answer from this test's fields.
	 *
	 * @return SearchTrailMapper
	 */
	private function mapper(): SearchTrailMapper {
		$request = $this->createMock(IRequest::class);
		$request->method('getRemoteAddress')->willReturn('10.0.0.1');
		$request->method('getHeader')->willReturnCallback(fn (string $name): string => ($this->headers[$name] ?? ''));
		$request->method('getRequestUri')->willReturn('/api/objects/zaken');
		$request->method('getMethod')->willReturn('GET');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturnCallback(fn (): ?IUser => $this->user);
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->willReturn('instance-secret');
		return new SearchTrailMapper(
			db: $this->database->idbConnection(),
			request: $request,
			userSession: $session,
			logger: new NullLogger(),
			sessionDigest: new AuditSessionDigest($config)
		);
	}//end mapper()

	/**
	 * Store a trail directly, with the given columns.
	 *
	 * @param array $row The columns.
	 *
	 * @return void
	 */
	private function trail(array $row): void {
		$n = ++$this->stored;
		$this->database->connection()->insert('openregister_search_trails', ($row + ['uuid' => "uuid-$n", 'created' => '2026-01-0'.$n.' 10:00:00']));
	}//end trail()

	/**
	 * A recorded search keeps its parameters, the request and the signed-in user.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-save-a-search-trail-entry
	 *
	 * @return void
	 */
	public function testCreateSearchTrailRecordsQueryRequestAndUser(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$user->method('getDisplayName')->willReturn('Alice');
		$this->user    = $user;
		$this->headers = ['User-Agent' => 'Firefox', 'X-Session-ID' => 'sess-1'];
		$mapper        = $this->mapper();

		$trail = $mapper->createSearchTrail(
			searchQuery: ['_search' => 'vergunning', '_limit' => 20, '_page' => 2, '_facets' => 'x', '_facetable' => true, '_order' => 'title', 'status' => 'open', '@self' => ['register' => '5', 'schema' => 'zaak']],
			outcome: new SearchTrailOutcome(resultCount: 3, totalResults: 40, responseTime: 12, executionType: 'sync')
		);

		$stored = $mapper->find(id: (int) $trail->getId());
		self::assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', (string) $stored->getUuid());
		self::assertSame('vergunning', $stored->getSearchTerm());
		self::assertSame(20, $stored->getLimit());
		self::assertSame(2, $stored->getPage());
		self::assertTrue($stored->getFacetsRequested());
		self::assertTrue($stored->getFacetableRequested());
		self::assertSame(['title'], $stored->getSortParameters());
		self::assertSame(['status' => 'open'], $stored->getFilters());
		self::assertSame(['status' => 'open', '@self' => ['register' => '5', 'schema' => 'zaak']], $stored->getQueryParameters());
		self::assertSame(5, $stored->getRegister());
		self::assertSame('5', $stored->getRegisterUuid());
		self::assertNull($stored->getSchema());
		self::assertSame('zaak', $stored->getSchemaUuid());
		self::assertSame(3, $stored->getResultCount());
		self::assertSame(40, $stored->getTotalResults());
		self::assertSame('sync', $stored->getExecutionType());
		self::assertSame('10.0.0.1', $stored->getIpAddress());
		self::assertSame('Firefox', $stored->getUserAgent());
		self::assertSame('/api/objects/zaken', $stored->getRequestUri());
		self::assertSame('GET', $stored->getHttpMethod());
		self::assertSame('alice', $stored->getUser());
		self::assertSame('Alice', $stored->getUserName());
		self::assertNotSame('sess-1', $stored->getSession(), 'the raw session id is never stored');
		self::assertTrue(AuditSessionDigest::isHashed($stored->getSession()));
		self::assertGreaterThanOrEqual(14, $stored->getSize());

		$this->user = null;
		$anonymous  = $this->mapper()->createSearchTrail(searchQuery: ['_facetable' => 'yes'], outcome: new SearchTrailOutcome(0, 0, 1, 'sync'));
		self::assertNull($mapper->find(id: (int) $anonymous->getId())->getUser());
		self::assertSame([], $mapper->find(id: (int) $anonymous->getId())->getSortParameters());
		self::assertFalse($mapper->find(id: (int) $anonymous->getId())->getFacetableRequested());
		self::assertFalse($mapper->find(id: (int) $anonymous->getId())->getFacetsRequested());

		$this->expectException(DoesNotExistException::class);
		$mapper->find(id: 9999);
	}//end testCreateSearchTrailRecordsQueryRequestAndUser()

	/**
	 * Column filters take a value, a comma list, an any-of list and null markers; unknown and underscore keys are ignored.
	 *
	 * @return void
	 */
	public function testFiltersSearchWindowSortPageAndCount(): void {
		$this->trail(['search_term' => 'alpha', 'user' => 'alice', 'execution_type' => 'sync', 'user_agent' => 'Firefox']);
		$this->trail(['search_term' => 'beta', 'user' => 'bob', 'execution_type' => 'async', 'request_uri' => '/api/alpha']);
		$this->trail(['search_term' => 'gamma', 'user' => null, 'execution_type' => 'sync']);
		$this->trail(['search_term' => 'delta', 'user' => 'carol', 'execution_type' => 'async']);
		$mapper = $this->mapper();
		$all    = ListQuery::unbounded();

		$terms = static fn (array $rows): array => array_map(static fn (SearchTrail $row): string => (string) $row->getSearchTerm(), $rows);
		$find  = static fn (array $filters=[], ?string $search=null, ?DateTime $from=null, ?DateTime $to=null): array => $terms($mapper->findAll(query: $all, criteria: new SearchTrailCriteria(filters: $filters, search: $search, from: $from, to: $to)));

		self::assertSame(['delta', 'gamma', 'beta', 'alpha'], $terms($mapper->findAll(query: $all)));
		self::assertSame(['beta'], $find(['user' => 'bob']));
		self::assertSame(['delta', 'beta'], $find(['user' => 'bob, carol']));
		self::assertSame(['gamma', 'alpha'], $find(['user' => ['alice', 'IS NULL']]));
		self::assertSame(['gamma'], $find(['user' => 'IS NULL']));
		self::assertSame(['delta', 'beta', 'alpha'], $find(['user' => 'IS NOT NULL']));
		self::assertSame(['delta', 'beta', 'alpha'], $find(['user' => ['IS NOT NULL']]));
		self::assertSame(['delta', 'gamma', 'beta', 'alpha'], $find(['user' => []]));
		self::assertSame(['delta', 'gamma', 'beta', 'alpha'], $find(['nope' => 'x', '_user' => 'bob']));
		self::assertSame(['gamma'], $find(['user' => 'IS NULL', 'execution_type' => 'sync']));

		self::assertSame(['beta', 'alpha'], $find([], 'alph'));
		self::assertSame(['alpha'], $find([], 'irefo'));
		self::assertSame(['gamma', 'beta'], $find([], null, new DateTime('2026-01-02 00:00:00'), new DateTime('2026-01-03 23:00:00')));

		self::assertSame(['alpha', 'beta', 'delta', 'gamma'], $terms($mapper->findAll(query: new ListQuery(limit: 10, sort: ['search_term' => 'asc']))));
		self::assertSame(['beta', 'alpha'], $terms($mapper->findAll(query: new ListQuery(limit: 2, offset: 2))));

		self::assertSame(4, $mapper->count());
		self::assertSame(2, $mapper->count(criteria: new SearchTrailCriteria(filters: ['execution_type' => 'async'])));
		self::assertSame(1, $mapper->count(criteria: new SearchTrailCriteria(filters: ['execution_type' => 'async'], search: 'delt')));
	}//end testFiltersSearchWindowSortPageAndCount()

	/**
	 * A grouped count answers the counts per value in one query, largest first, within the filters and the window.
	 *
	 * @spec openspec/changes/report-search-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-search-trail
	 *
	 * @return void
	 */
	public function testCountGroupedCountsPerValueLargestFirst(): void {
		$this->trail(['user' => 'alice', 'execution_type' => 'sync']);
		$this->trail(['user' => 'bob', 'execution_type' => 'async']);
		$this->trail(['user' => 'alice', 'execution_type' => 'sync']);
		$this->trail(['user' => null, 'execution_type' => 'sync']);
		$this->trail(['user' => 'bob', 'execution_type' => 'sync']);
		$this->trail(['user' => 'alice', 'execution_type' => 'async']);
		$mapper = $this->mapper();

		self::assertSame(['alice' => 3, 'bob' => 2, '' => 1], $mapper->countGrouped(column: 'user'));
		// Equal counts tie, and where an empty value sorts among them depends on the database; the report ranks ties itself.
		self::assertEquals(['alice' => 2, 'bob' => 1, '' => 1], $mapper->countGrouped(column: 'user', criteria: new SearchTrailCriteria(filters: ['execution_type' => 'sync'])));
		self::assertEquals(['bob' => 1, 'alice' => 1, '' => 1], $mapper->countGrouped(column: 'user', criteria: new SearchTrailCriteria(from: new DateTime('2026-01-02 00:00:00'), to: new DateTime('2026-01-04 23:00:00'))));
	}//end testCountGroupedCountsPerValueLargestFirst()

	/**
	 * A grouped count refuses a column a search trail count may not group by.
	 *
	 * @return void
	 */
	public function testCountGroupedRefusesAColumnItMayNotGroupBy(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('A search trail count groups by one of: register, schema, user');
		$this->mapper()->countGrouped(column: 'search_term');
	}//end testCountGroupedRefusesAColumnItMayNotGroupBy()

	/**
	 * A NULL group and an empty-string group both count under the no-value key, added together.
	 *
	 * @spec openspec/changes/report-search-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-search-trail
	 *
	 * @return void
	 */
	public function testCountGroupedAddsTheNullAndEmptyGroupsTogether(): void {
		$this->trail(['user' => null]);
		$this->trail(['user' => null]);
		$this->trail(['user' => '']);
		$this->trail(['user' => 'alice']);

		self::assertSame(['' => 3, 'alice' => 1], $this->mapper()->countGrouped(column: 'user'));
	}//end testCountGroupedAddsTheNullAndEmptyGroupsTogether()

	/**
	 * A `beforeNow` bound on `expires` counts only the passed entries on SQLite, without an SQL error.
	 *
	 * @return void
	 */
	public function testAnExpiredBoundCountsOnlyPassedEntriesOnSqlite(): void {
		$this->trail(['expires' => '2000-01-01 00:00:00']);
		$this->trail(['expires' => '2000-06-01 00:00:00']);
		$this->trail(['expires' => '2999-01-01 00:00:00']);
		$this->trail(['expires' => null]);

		self::assertSame(2, $this->mapper()->count(new SearchTrailCriteria(filters: ['expires' => ['beforeNow' => true]])));
	}//end testAnExpiredBoundCountsOnlyPassedEntriesOnSqlite()

	/**
	 * Clearing the logs deletes only the entries whose expiry has passed, on SQLite.
	 *
	 * @return void
	 */
	public function testClearLogsDeletesOnlyPassedEntriesOnSqlite(): void {
		$this->trail(['expires' => '2000-01-01 00:00:00']);
		$this->trail(['expires' => '2999-01-01 00:00:00']);
		$this->trail(['expires' => null]);
		$mapper = $this->mapper();

		self::assertTrue($mapper->clearLogs());
		self::assertSame(2, $mapper->count(new SearchTrailCriteria()));
		self::assertSame(0, $mapper->count(new SearchTrailCriteria(filters: ['expires' => ['beforeNow' => true]])));
	}//end testClearLogsDeletesOnlyPassedEntriesOnSqlite()
}//end class
