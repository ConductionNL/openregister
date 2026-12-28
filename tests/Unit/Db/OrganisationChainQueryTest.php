<?php

/**
 * Unit tests for OrganisationChainQuery: one hierarchy query against the prefixed organisations table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\OrganisationChainQuery;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The query runs on the configured prefix's table, binds the organisation and reads the uuids in order.
 */
#[CoversClass(OrganisationChainQuery::class)]
final class OrganisationChainQueryTest extends TestCase {

	/**
	 * The template's table is the prefixed organisations table, the uuid is bound, and the rows come back in order.
	 *
	 * @return void
	 */
	public function testTheQueryRunsOnThePrefixedTableAndReadsTheUuidsInOrder(): void {
		$result = $this->createMock(IResult::class);
		$result->method('fetch')->willReturnOnConsecutiveCalls(['uuid' => 'p1'], ['uuid' => 'p2'], false);
		$stmt = $this->createMock(IPreparedStatement::class);
		$stmt->expects($this->once())->method('bindValue')->with(':org_uuid', 'o1');
		$stmt->method('execute')->willReturn($result);
		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->once())->method('prepare')->with('SELECT uuid FROM nc_openregister_organisations WHERE x')->willReturn($stmt);

		$query = new OrganisationChainQuery($db, $this->config(prefix: 'nc_'), 'openregister_organisations');

		$this->assertSame(['p1', 'p2'], $query->uuids(sqlTemplate: 'SELECT uuid FROM {table} WHERE x', organisationUuid: 'o1'));
	}//end testTheQueryRunsOnThePrefixedTableAndReadsTheUuidsInOrder()

	/**
	 * A query without rows gives an empty chain.
	 *
	 * @return void
	 */
	public function testAQueryWithoutRowsGivesAnEmptyChain(): void {
		$result = $this->createMock(IResult::class);
		$result->method('fetch')->willReturn(false);
		$stmt = $this->createMock(IPreparedStatement::class);
		$stmt->method('execute')->willReturn($result);
		$db = $this->createMock(IDBConnection::class);
		$db->method('prepare')->with('{oc_openregister_organisations}')->willReturn($stmt);

		$query = new OrganisationChainQuery($db, $this->config(prefix: 'oc_'), 'openregister_organisations');

		$this->assertSame([], $query->uuids(sqlTemplate: '{{table}}', organisationUuid: 'o1'));
	}//end testAQueryWithoutRowsGivesAnEmptyChain()

	/**
	 * The system config with a table prefix.
	 *
	 * @param string $prefix The table prefix.
	 *
	 * @return IConfig
	 */
	private function config(string $prefix): IConfig {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->with('dbtableprefix', 'oc_')->willReturn($prefix);
		return $config;
	}//end config()
}//end class
