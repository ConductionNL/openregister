<?php

/**
 * Direct tests of MagicUpsertChunkRun::quotedColumnList and selectByUuidSql.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicUpsertChunkRun;
use PHPUnit\Framework\TestCase;

/**
 * The chunk's SQL fragments quote identifiers in the dialect of the database.
 */
class MagicUpsertChunkRunSqlDirectTest extends TestCase {

	/**
	 * A run over two rows that carry different columns.
	 *
	 * @param bool $postgres Whether the database is PostgreSQL.
	 *
	 * @return MagicUpsertChunkRun The run, its columns and uuids collected.
	 */
	private function chunkRun(bool $postgres): MagicUpsertChunkRun {
		$run = new MagicUpsertChunkRun(tableName: 'openregister_table_1_2', chunkNumber: 0);
		$run->fullTableName = 'oc_openregister_table_1_2';
		$run->isPostgres    = $postgres;
		$run->rows          = [
			['_uuid' => 'u-1', 'naam' => 'Een'],
			['_uuid' => 'u-2', 'status' => 'open', 'naam' => 'Twee'],
		];
		$run->collectColumnsAndUuids();

		return $run;
	}//end chunkRun()

	/**
	 * MySQL quotes every column in backticks, in first-seen order.
	 *
	 * @return void
	 */
	public function testMysqlQuotesColumnsInBackticks(): void {
		$this->assertSame('`_uuid`, `naam`, `status`', $this->chunkRun(postgres: false)->quotedColumnList());
	}//end testMysqlQuotesColumnsInBackticks()

	/**
	 * PostgreSQL quotes every column in double quotes, in first-seen order.
	 *
	 * @return void
	 */
	public function testPostgresQuotesColumnsInDoubleQuotes(): void {
		$this->assertSame('"_uuid", "naam", "status"', $this->chunkRun(postgres: true)->quotedColumnList());
	}//end testPostgresQuotesColumnsInDoubleQuotes()

	/**
	 * MySQL selects by uuid with one placeholder per uuid of the chunk.
	 *
	 * @return void
	 */
	public function testMysqlSelectsByUuidWithOnePlaceholderPerUuid(): void {
		$this->assertSame(
			'SELECT `_uuid`, `naam` FROM `oc_openregister_table_1_2` WHERE `_uuid` IN (?,?)',
			$this->chunkRun(postgres: false)->selectByUuidSql(columns: '`_uuid`, `naam`')
		);
	}//end testMysqlSelectsByUuidWithOnePlaceholderPerUuid()

	/**
	 * PostgreSQL selects by uuid with double-quoted identifiers.
	 *
	 * @return void
	 */
	public function testPostgresSelectsByUuidWithQuotedIdentifiers(): void {
		$this->assertSame(
			'SELECT * FROM "oc_openregister_table_1_2" WHERE "_uuid" IN (?,?)',
			$this->chunkRun(postgres: true)->selectByUuidSql(columns: '*')
		);
	}//end testPostgresSelectsByUuidWithQuotedIdentifiers()

	/**
	 * The placeholders follow the chunk's uuids, one each.
	 *
	 * @return void
	 */
	public function testThePlaceholdersFollowTheUuids(): void {
		$run = $this->chunkRun(postgres: false);
		$run->uuids = ['a', 'b', 'c'];

		$this->assertStringEndsWith('IN (?,?,?)', $run->selectByUuidSql(columns: '*'));

		$run->uuids = ['a'];
		$this->assertStringEndsWith('IN (?)', $run->selectByUuidSql(columns: '*'));
	}//end testThePlaceholdersFollowTheUuids()
}//end class
