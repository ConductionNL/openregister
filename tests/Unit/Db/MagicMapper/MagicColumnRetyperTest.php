<?php

/**
 * MagicColumnRetyperTest: the PostgreSQL-only column retypes of a magic table sync.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit mock helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicColumnDrift;
use OCA\OpenRegister\Db\MagicMapper\MagicColumnRetyper;
use OCA\OpenRegister\Db\MagicMapper\MagicDdlRunner;
use OCA\OpenRegister\Db\MagicMapper\TableStructureSync;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicColumnRetyper::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicColumnDrift::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicColumnSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicDdlFailure::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicDdlRunner::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\TableStructureSync::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class MagicColumnRetyperTest extends TestCase {

	/**
	 * Statements the connection ran.
	 *
	 * @var list<string>
	 */
	private array $statements = [];

	/**
	 * Log lines, as `level message context`.
	 *
	 * @var list<string>
	 */
	private array $log = [];

	/**
	 * A retyper whose connection refuses statements naming a column in $refuse.
	 *
	 * @param list<string> $refuse Column names whose ALTER fails.
	 *
	 * @return MagicColumnRetyper
	 */
	private function retyper(array $refuse = []): MagicColumnRetyper {
		$db = $this->createMock(IDBConnection::class);
		$db->method('executeStatement')->willReturnCallback(
			function (string $sql) use ($refuse): int {
				foreach ($refuse as $column) {
					if (str_contains($sql, '"' . $column . '"') === true) {
						throw new RuntimeException('cannot cast');
					}
				}

				$this->statements[] = $sql;
				return 0;
			}
		);
		$logger = $this->createMock(LoggerInterface::class);
		foreach (['debug', 'info', 'warning'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string|\Stringable $message, array $context = []) use ($level): void {
					$this->log[] = $level . ' ' . $message . ' ' . json_encode($context);
				}
			);
		}

		return new MagicColumnRetyper(new MagicDdlRunner($db, $logger), $logger);
	}//end retyper()

	/**
	 * A sync whose live and required columns disagree on type.
	 *
	 * @param bool $isPostgres The platform.
	 *
	 * @return TableStructureSync
	 */
	private function sync(bool $isPostgres): TableStructureSync {
		$current = [
			'meta' => ['type' => 'JSONB'],
			'extra' => ['type' => 'json'],
			'owner' => ['type' => 'jsonb'],
			'link' => ['type' => 'json'],
			'name' => ['type' => 'varchar'],
		];
		$required = [
			'meta' => ['type' => 'json_ordered'],
			'extra' => ['type' => 'json_ordered'],
			'owner' => ['type' => 'string'],
			'link' => ['type' => 'string'],
			'name' => ['type' => 'string'],
			'absent' => ['type' => 'json_ordered'],
		];

		return new TableStructureSync('openregister_table_1_2', 'oc_openregister_table_1_2', new MagicColumnDrift($current, $required), $isPostgres);
	}//end sync()

	public function testOrderedJsonDoesNothingOutsidePostgres(): void {
		$this->assertSame([], $this->retyper()->orderedJson($this->sync(false)));
		$this->assertSame([], $this->statements);
	}//end testOrderedJsonDoesNothingOutsidePostgres()

	public function testOrderedJsonMovesOnlyJsonbColumnsToJson(): void {
		$retyped = $this->retyper()->orderedJson($this->sync(true));

		$this->assertSame(['meta'], $retyped);
		$this->assertSame(['ALTER TABLE "oc_openregister_table_1_2" ALTER COLUMN "meta" TYPE JSON USING "meta"::text::json'], $this->statements);
		$this->assertSame(['debug [MagicMapper] Migrated object-typed column from JSONB to JSON for key-order preservation {"columnName":"meta"}'], $this->log);
	}//end testOrderedJsonMovesOnlyJsonbColumnsToJson()

	public function testAFailedJsonRetypeIsLoggedAndNotReported(): void {
		$retyped = $this->retyper(['meta'])->orderedJson($this->sync(true));

		$this->assertSame([], $retyped);
		$this->assertSame(['warning [MagicMapper] Failed to migrate column from JSONB to JSON {"columnName":"meta","error":"cannot cast"}'], $this->log);
	}//end testAFailedJsonRetypeIsLoggedAndNotReported()

	/**
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	public function testOrderedJsonMovesMysqlJsonColumnsToCheckedText(): void {
		$current = [
			'meta' => ['type' => 'json', 'nullable' => true],
			'rows' => ['type' => 'json', 'nullable' => false],
			'done' => ['type' => 'mediumtext', 'nullable' => true],
			'link' => ['type' => 'json', 'nullable' => true],
		];
		$required = [
			'meta' => ['type' => 'json_ordered'],
			'rows' => ['type' => 'json_ordered'],
			'done' => ['type' => 'json_ordered'],
			'link' => ['type' => 'json'],
		];
		$sync = new TableStructureSync('t', 'oc_t', new MagicColumnDrift($current, $required), false, false, true);

		$retyped = $this->retyper()->orderedJson($sync);

		$this->assertSame(['meta', 'rows'], $retyped);
		$text = 'MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin';
		$this->assertSame(
			[
				'ALTER TABLE `oc_t` MODIFY `meta` ' . $text . ' NULL CHECK (json_valid(`meta`))',
				'ALTER TABLE `oc_t` MODIFY `rows` ' . $text . ' NOT NULL CHECK (json_valid(`rows`))',
			],
			$this->statements
		);
		$this->assertSame('debug [MagicMapper] Migrated object-typed column from JSON to checked text for key-order preservation {"columnName":"meta"}', $this->log[0]);
	}//end testOrderedJsonMovesMysqlJsonColumnsToCheckedText()

	/**
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	public function testAFailedMysqlTextRetypeIsLoggedAndNotReported(): void {
		$sync = new TableStructureSync('t', 'oc_t', new MagicColumnDrift(['meta' => ['type' => 'json']], ['meta' => ['type' => 'json_ordered']]), false, false, true);
		$db = $this->createMock(IDBConnection::class);
		$db->method('executeStatement')->willThrowException(new RuntimeException('no'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('[MagicMapper] Failed to migrate column from JSON to checked text');

		$this->assertSame([], (new MagicColumnRetyper(new MagicDdlRunner($db, $logger), $logger))->orderedJson($sync));
	}//end testAFailedMysqlTextRetypeIsLoggedAndNotReported()

	/**
	 * A text column whose property is now untyped (declared JSON) becomes JSON on
	 * PostgreSQL, each old value turned into a JSON string; other platforms are left alone.
	 *
	 * @return void
	 */
	public function testAnUntypedTextColumnBecomesJsonKeepingItsValues(): void {
		$drift = new MagicColumnDrift(
			['lts' => ['type' => 'text'], 'code' => ['type' => 'varchar'], 'tags' => ['type' => 'text'], 'done' => ['type' => 'json'], 'name' => ['type' => 'text']],
			[
				'lts' => ['type' => 'json', 'untyped' => true],
				'code' => ['type' => 'json', 'untyped' => true],
				// An array property whose column still holds its JSON documents as text is left alone.
				'tags' => ['type' => 'json'],
				'done' => ['type' => 'json', 'untyped' => true],
				'name' => ['type' => 'text'],
			]
		);

		$this->assertSame([], $this->retyper()->untypedJson(new TableStructureSync('t', 'oc_t', $drift, false)));
		$this->assertSame(['lts', 'code'], $this->retyper()->untypedJson(new TableStructureSync('t', 'oc_t', $drift, true)));
		$this->assertSame(
			[
				'ALTER TABLE "oc_t" ALTER COLUMN "lts" TYPE JSON USING to_json("lts")',
				'ALTER TABLE "oc_t" ALTER COLUMN "code" TYPE JSON USING to_json("code")',
			],
			$this->statements
		);
	}//end testAnUntypedTextColumnBecomesJsonKeepingItsValues()

	public function testRelationsDoesNothingOutsidePostgres(): void {
		$this->assertSame([], $this->retyper()->relations($this->sync(false)));
		$this->assertSame([], $this->statements);
	}//end testRelationsDoesNothingOutsidePostgres()

	public function testRelationsRetypeJsonStringColumnsToVarchar(): void {
		$retyped = $this->retyper()->relations($this->sync(true));

		$this->assertSame(['owner', 'link'], $retyped);
		$this->assertSame(
			[
				'ALTER TABLE "oc_openregister_table_1_2" ALTER COLUMN "owner" TYPE VARCHAR(255) USING "owner" #>> \'{}\'',
				'ALTER TABLE "oc_openregister_table_1_2" ALTER COLUMN "link" TYPE VARCHAR(255) USING "link" #>> \'{}\'',
			],
			$this->statements
		);
		$this->assertStringContainsString('{"tableName":"openregister_table_1_2","columnName":"owner"}', $this->log[0]);
	}//end testRelationsRetypeJsonStringColumnsToVarchar()

	public function testARefusedRelationRetypeKeepsTheOthers(): void {
		$retyped = $this->retyper(['owner'])->relations($this->sync(true));

		$this->assertSame(['link'], $retyped);
		$this->assertStringStartsWith('warning [MagicMapper] Could not retype relation column to VARCHAR; it still holds data that is not a UUID reference.', $this->log[0]);
		$this->assertStringEndsWith('{"tableName":"openregister_table_1_2","columnName":"owner","error":"cannot cast"}', $this->log[0]);
	}//end testARefusedRelationRetypeKeepsTheOthers()

	/**
	 * A table whose encrypted and plain string properties need TEXT while some columns are still VARCHAR.
	 *
	 * @param bool $isPostgres Whether the platform is PostgreSQL.
	 *
	 * @return TableStructureSync The sync.
	 */
	private function textSync(bool $isPostgres): TableStructureSync {
		$varchar = 'varchar';
		if ($isPostgres === true) {
			$varchar = 'character varying';
		}

		$current = [
			'secret' => ['type' => $varchar, 'nullable' => true],
			'code' => ['type' => 'varchar', 'nullable' => false],
			'notes' => ['type' => 'text', 'nullable' => true],
			'name' => ['type' => 'varchar', 'nullable' => true],
		];
		$required = [
			'secret' => ['type' => 'text'],
			'code' => ['type' => 'text'],
			'notes' => ['type' => 'text'],
			'name' => ['type' => 'string'],
		];

		return new TableStructureSync('openregister_table_1_2', 'oc_openregister_table_1_2', new MagicColumnDrift($current, $required), $isPostgres);
	}//end textSync()

	public function testTextWidensVarcharColumnsOnPostgres(): void {
		$retyped = $this->retyper()->text($this->textSync(true));

		$this->assertSame(['secret', 'code'], $retyped);
		$this->assertSame(
			[
				'ALTER TABLE "oc_openregister_table_1_2" ALTER COLUMN "secret" TYPE TEXT',
				'ALTER TABLE "oc_openregister_table_1_2" ALTER COLUMN "code" TYPE TEXT',
			],
			$this->statements
		);
		$this->assertSame(
			'info [MagicMapper] Widened a VARCHAR column to TEXT, as its property now requires {"tableName":"openregister_table_1_2","columnName":"secret"}',
			$this->log[0]
		);
	}//end testTextWidensVarcharColumnsOnPostgres()

	public function testTextWidensVarcharColumnsOnMySqlKeepingNullability(): void {
		$retyped = $this->retyper()->text($this->textSync(false));

		$this->assertSame(['secret', 'code'], $retyped);
		$this->assertSame(
			[
				'ALTER TABLE `oc_openregister_table_1_2` MODIFY `secret` TEXT NULL',
				'ALTER TABLE `oc_openregister_table_1_2` MODIFY `code` TEXT NOT NULL',
			],
			$this->statements
		);
	}//end testTextWidensVarcharColumnsOnMySqlKeepingNullability()

	public function testARefusedTextWideningIsLoggedAndNotReported(): void {
		$retyped = $this->retyper(['secret'])->text($this->textSync(true));

		$this->assertSame(['code'], $retyped);
		$this->assertStringStartsWith('warning [MagicMapper] Could not widen a VARCHAR column to TEXT', $this->log[0]);
	}//end testARefusedTextWideningIsLoggedAndNotReported()
}//end class
