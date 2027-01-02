<?php

/**
 * MagicColumnDefaultsTest: a property column's DEFAULT follows its schema on a table-structure update.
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

use Doctrine\DBAL\Platforms\MySQLPlatform;
use OCA\OpenRegister\Db\MagicMapper\MagicColumnDefaults;
use OCA\OpenRegister\Db\MagicMapper\MagicColumnDrift;
use OCA\OpenRegister\Db\MagicMapper\MagicDdlRunner;
use OCA\OpenRegister\Db\MagicMapper\MagicTablePlatform;
use OCA\OpenRegister\Db\MagicMapper\TableStructureSync;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @spec openspec/specs/magic-table-columns/spec.md#requirement-a-property-columns-default-follows-its-schema-req-mtc-004
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicColumnDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicColumnAdder::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicColumnDrift::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicColumnSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicDdlFailure::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicDdlRunner::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\TableStructureSync::class)]
class MagicColumnDefaultsTest extends TestCase {

	/**
	 * Statements the connection ran.
	 *
	 * @var list<string>
	 */
	private array $statements = [];

	/**
	 * Whether every statement fails.
	 *
	 * @var bool
	 */
	private bool $refuse = false;

	/**
	 * The defaults step on a recording connection.
	 *
	 * @return MagicColumnDefaults
	 */
	private function defaults(): MagicColumnDefaults {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn(new MySQLPlatform());
		$db->method('executeStatement')->willReturnCallback(
			function (string $sql): int {
				if ($this->refuse === true) {
					throw new RuntimeException('refused');
				}

				$this->statements[] = $sql;
				return 0;
			}
		);
		$logger = $this->createMock(LoggerInterface::class);

		return new MagicColumnDefaults($db, new MagicDdlRunner($db, $logger), $logger);
	}//end defaults()

	/**
	 * A sync of the given live and required columns.
	 *
	 * @param array $current    Live columns.
	 * @param array $required   Required columns.
	 * @param bool  $isPostgres The platform.
	 *
	 * @return TableStructureSync
	 */
	private function sync(array $current, array $required, bool $isPostgres=true): TableStructureSync {
		return new TableStructureSync('openregister_table_1_2', 'oc_openregister_table_1_2', new MagicColumnDrift($current, $required), new MagicTablePlatform($isPostgres));
	}//end sync()

	/**
	 * A property that lost its `default: false` loses the column default, so the role decides (shillinq REQ-MA-003).
	 *
	 * @return void
	 */
	public function testADroppedSchemaDefaultDropsTheColumnDefault(): void {
		$changed = $this->defaults()->apply(
			$this->sync(
				['may_post_journal_entries' => ['type' => 'boolean', 'nullable' => true, 'default' => 'false']],
				['mayPostJournalEntries' => ['name' => 'may_post_journal_entries', 'type' => 'boolean', 'nullable' => true, 'default' => null]]
			)
		);

		$this->assertSame(['may_post_journal_entries'], $changed);
		$this->assertSame(['ALTER TABLE "oc_openregister_table_1_2" ALTER COLUMN "may_post_journal_entries" DROP DEFAULT'], $this->statements);
	}//end testADroppedSchemaDefaultDropsTheColumnDefault()

	/**
	 * A changed or new schema default is set, quoted by the platform.
	 *
	 * @return void
	 */
	public function testAChangedOrNewDefaultIsSet(): void {
		$changed = $this->defaults()->apply(
			$this->sync(
				[
					'status' => ['type' => 'character varying', 'default' => "'open'::character varying"],
					'flag' => ['type' => 'boolean', 'default' => null],
					'count' => ['type' => 'integer', 'default' => '0'],
				],
				[
					'status' => ['name' => 'status', 'type' => 'string', 'default' => "it's closed"],
					'flag' => ['name' => 'flag', 'type' => 'boolean', 'default' => true],
					'count' => ['name' => 'count', 'type' => 'integer', 'default' => 3],
				]
			)
		);

		$this->assertSame(['status', 'flag', 'count'], $changed);
		$this->assertSame(
			[
				'ALTER TABLE "oc_openregister_table_1_2" ALTER COLUMN "status" SET DEFAULT \'it\'\'s closed\'',
				'ALTER TABLE "oc_openregister_table_1_2" ALTER COLUMN "flag" SET DEFAULT TRUE',
				'ALTER TABLE "oc_openregister_table_1_2" ALTER COLUMN "count" SET DEFAULT 3',
			],
			$this->statements
		);
	}//end testAChangedOrNewDefaultIsSet()

	/**
	 * Defaults that already match, in each platform's spelling, run no statement.
	 *
	 * @return void
	 */
	public function testMatchingDefaultsInEveryPlatformSpellingAreLeftAlone(): void {
		$required = [
			'flag' => ['name' => 'flag', 'type' => 'boolean', 'default' => false],
			'on' => ['name' => 'on', 'type' => 'boolean', 'default' => true],
			'status' => ['name' => 'status', 'type' => 'string', 'default' => "it's open"],
			'amount' => ['name' => 'amount', 'type' => 'decimal', 'default' => 5],
			'note' => ['name' => 'note', 'type' => 'string'],
		];
		$postgres = [
			'flag' => ['type' => 'boolean', 'default' => 'false'],
			'on' => ['type' => 'boolean', 'default' => 'true'],
			'status' => ['type' => 'character varying', 'default' => "'it''s open'::character varying"],
			'amount' => ['type' => 'numeric', 'default' => '5'],
			'note' => ['type' => 'character varying', 'default' => null],
		];
		$mysql = [
			'flag' => ['type' => 'tinyint', 'default' => '0'],
			'on' => ['type' => 'tinyint', 'default' => '1'],
			'status' => ['type' => 'varchar', 'default' => "it's open"],
			'amount' => ['type' => 'decimal', 'default' => '5.000000'],
			'note' => ['type' => 'varchar', 'default' => null],
		];
		$mariadb = [
			'flag' => ['type' => 'tinyint', 'default' => '0'],
			'on' => ['type' => 'tinyint', 'default' => '1'],
			'status' => ['type' => 'varchar', 'default' => "'it''s open'"],
			'amount' => ['type' => 'decimal', 'default' => '5.000000'],
			'note' => ['type' => 'varchar', 'default' => 'NULL'],
		];

		$this->assertSame([], $this->defaults()->apply($this->sync($postgres, $required)));
		$this->assertSame([], $this->defaults()->apply($this->sync($mysql, $required, false)));
		$this->assertSame([], $this->defaults()->apply($this->sync($mariadb, $required, false)));
		$this->assertSame([], $this->statements);
	}//end testMatchingDefaultsInEveryPlatformSpellingAreLeftAlone()

	/**
	 * Metadata, autoincrement, non-scalar and MySQL TEXT/JSON columns are not touched.
	 *
	 * @return void
	 */
	public function testColumnsOutsideItsRemitAreLeftAlone(): void {
		$changed = $this->defaults()->apply(
			$this->sync(
				[
					'_id' => ['type' => 'bigint', 'default' => 'nextval(\'seq\'::regclass)'],
					'_archived' => ['type' => 'tinyint', 'default' => '0'],
					'tags' => ['type' => 'json', 'default' => null],
					'body' => ['type' => 'longtext', 'default' => null],
				],
				[
					'_id' => ['name' => '_id', 'type' => 'bigint', 'autoincrement' => true],
					'_archived' => ['name' => '_archived', 'type' => 'boolean'],
					'tags' => ['name' => 'tags', 'type' => 'json', 'default' => ['a']],
					'body' => ['name' => 'body', 'type' => 'text', 'default' => 'x'],
				],
				false
			)
		);

		$this->assertSame([], $changed);
		$this->assertSame([], $this->statements);
	}//end testColumnsOutsideItsRemitAreLeftAlone()

	/**
	 * A refused statement is tolerated and not reported as changed.
	 *
	 * @return void
	 */
	public function testARefusedStatementIsNotReportedAsChanged(): void {
		$this->refuse = true;

		$changed = $this->defaults()->apply(
			$this->sync(['flag' => ['type' => 'tinyint', 'default' => '0']], ['flag' => ['name' => 'flag', 'type' => 'boolean']], false)
		);

		$this->assertSame([], $changed);
	}//end testARefusedStatementIsNotReportedAsChanged()
}//end class
