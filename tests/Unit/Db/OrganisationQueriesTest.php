<?php

/**
 * Unit tests for OrganisationQueries.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationQueries;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The selects OrganisationMapper starts its finders from, and the UUID-keyed read.
 */
#[CoversClass(OrganisationQueries::class)]
class OrganisationQueriesTest extends TestCase {
	use RecordingQueryBuilderTrait;

	/**
	 * Queries on the organisations table, with a recording query builder.
	 *
	 * @param array<int, array<int, array<string, mixed>>> $rows Rows served per executed query.
	 *
	 * @return OrganisationQueries
	 */
	private function queries(array $rows = []): OrganisationQueries {
		$this->queryLog       = [];
		$this->builderCount   = 0;
		$this->parameterCount = 0;
		$this->queuedRows     = $rows;

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->recordingBuilder());

		return new OrganisationQueries(db: $db, table: 'openregister_organisations');
	}//end queries()

	/**
	 * One organisation is selected by its UUID on the given table.
	 *
	 * @return void
	 */
	public function testByUuidSelectsTheRowWithThatUuid(): void {
		$this->queries()->byUuid(uuid: 'org-1');

		$this->assertSame(
			[
				'#1 select(*)',
				'#1 from(openregister_organisations, NULL)',
				'#1 param :p1 = org-1, ' . IQueryBuilder::PARAM_STR,
				'#1 expr.eq(uuid, :p1, NULL)',
				'#1 where(eq(uuid, :p1, NULL))',
			],
			$this->queryLog
		);
	}//end testByUuidSelectsTheRowWithThatUuid()

	/**
	 * A page is ordered by name and limited and offset as the list query asks.
	 *
	 * @return void
	 */
	public function testOrderedPageOrdersByNameAndPages(): void {
		$this->queries()->orderedPage(query: new ListQuery(limit: 10, offset: 20));

		$this->assertSame(
			[
				'#1 select(*)',
				'#1 from(openregister_organisations, NULL)',
				'#1 orderBy(name, ASC)',
				'#1 setMaxResults(10)',
				'#1 setFirstResult(20)',
			],
			$this->queryLog
		);
	}//end testOrderedPageOrdersByNameAndPages()

	/**
	 * Without an offset the page starts at the first row.
	 *
	 * @return void
	 */
	public function testOrderedPageWithoutOffsetStartsAtZero(): void {
		$this->queries()->orderedPage(query: new ListQuery(limit: 5));

		$this->assertContains('#1 setFirstResult(0)', $this->queryLog);
	}//end testOrderedPageWithoutOffsetStartsAtZero()

	/**
	 * Every row of a result becomes an organisation under its UUID.
	 *
	 * @return void
	 */
	public function testKeyedByUuidReadsEveryRow(): void {
		$queries = $this->queries(rows: [[['id' => 1, 'uuid' => 'a', 'name' => 'Alpha'], ['id' => 2, 'uuid' => 'b', 'name' => 'Beta']]]);
		$result  = $this->recordingBuilder()->executeQuery();

		$organisations = $queries->keyedByUuid(result: $result);

		$this->assertSame(['a', 'b'], array_keys($organisations));
		$this->assertInstanceOf(Organisation::class, $organisations['b']);
		$this->assertSame('Beta', $organisations['b']->getName());
	}//end testKeyedByUuidReadsEveryRow()
}//end class
