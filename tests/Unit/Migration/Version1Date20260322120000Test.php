<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Migration;

use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SqlitePlatform;
use OCA\OpenRegister\Migration\Version1Date20260322120000;
use OCP\DB\IResult;
use OCP\DB\ISchemaWrapper;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The retention JSON indexes: a GIN index on PostgreSQL, virtual columns with indexes on MySQL and MariaDB,
 * nothing on any other platform, and nothing twice.
 */
class Version1Date20260322120000Test extends TestCase {

	private IDBConnection&MockObject $connection;

	private IOutput&MockObject $output;

	protected function setUp(): void {
		parent::setUp();
		$this->connection = $this->createMock(IDBConnection::class);
		$this->output     = $this->createMock(IOutput::class);
	}//end setUp()

	public function testPostgreSqlGetsTheGinIndexOnThePrefixedTable(): void {
		$this->onPlatform(platform: PostgreSQLPlatform::class);
		$this->connection->expects($this->once())->method('executeQuery')
			->with('SELECT 1 FROM pg_indexes WHERE indexname = :idx', ['idx' => 'idx_or_objects_retention_gin'])
			->willReturn($this->queryResult(found: false));
		$this->connection->expects($this->once())->method('executeStatement')
			->with('CREATE INDEX idx_or_objects_retention_gin ON oc_openregister_objects USING gin ((retention::jsonb) jsonb_path_ops)');

		$this->migrate(hasTable: true);
	}//end testPostgreSqlGetsTheGinIndexOnThePrefixedTable()

	public function testAnExistingGinIndexIsLeftAlone(): void {
		$this->onPlatform(platform: PostgreSQLPlatform::class);
		$this->connection->method('executeQuery')->willReturn($this->queryResult(found: true));
		$this->connection->expects($this->never())->method('executeStatement');
		$this->output->expects($this->once())->method('info')->with('GIN index idx_or_objects_retention_gin already exists');

		$this->migrate(hasTable: true);
	}//end testAnExistingGinIndexIsLeftAlone()

	public function testMySqlGetsAVirtualColumnAndIndexPerRetentionField(): void {
		$this->onPlatform(platform: MySQLPlatform::class);
		$this->connection->expects($this->exactly(3))->method('executeQuery')->willReturn($this->queryResult(found: false));
		$statements = [];
		$this->connection->method('executeStatement')->willReturnCallback(
			static function (string $sql) use (&$statements): int {
				$statements[] = $sql;
				return 0;
			}
		);

		$this->migrate(hasTable: true);

		$this->assertCount(6, $statements);
		$this->assertStringStartsWith('ALTER TABLE oc_openregister_objects ADD COLUMN retention_nominatie VARCHAR(255) GENERATED ALWAYS AS', $statements[0]);
		$this->assertSame('CREATE INDEX idx_or_obj_retention_nominatie ON oc_openregister_objects (retention_nominatie)', $statements[1]);
		$this->assertSame('CREATE INDEX idx_or_obj_retention_status ON oc_openregister_objects (retention_status)', $statements[3]);
		$this->assertSame('CREATE INDEX idx_or_obj_retention_datum ON oc_openregister_objects (retention_datum)', $statements[5]);
	}//end testMySqlGetsAVirtualColumnAndIndexPerRetentionField()

	public function testAnExistingVirtualColumnIsSkipped(): void {
		$this->onPlatform(platform: MySQLPlatform::class);
		$this->connection->method('executeQuery')->willReturnOnConsecutiveCalls(
			$this->queryResult(found: true),
			$this->queryResult(found: false),
			$this->queryResult(found: true)
		);
		$this->connection->expects($this->exactly(2))->method('executeStatement');

		$this->migrate(hasTable: true);
	}//end testAnExistingVirtualColumnIsSkipped()

	public function testAnotherPlatformIsSkipped(): void {
		$this->onPlatform(platform: SqlitePlatform::class);
		$this->connection->expects($this->never())->method('executeQuery');
		$this->output->expects($this->once())->method('info')->with('Skipping retention JSON index: unsupported database platform');

		$this->migrate(hasTable: true);
	}//end testAnotherPlatformIsSkipped()

	public function testWithoutTheObjectsTableNothingHappens(): void {
		$this->connection->expects($this->never())->method('getDatabasePlatform');
		$this->connection->expects($this->never())->method('executeQuery');

		$this->migrate(hasTable: false);
	}//end testWithoutTheObjectsTableNothingHappens()

	/**
	 * Let the connection answer a platform of the given class.
	 *
	 * @param class-string $platform The platform class.
	 *
	 * @return void
	 */
	private function onPlatform(string $platform): void {
		$this->connection->method('getDatabasePlatform')->willReturn($this->createMock($platform));
	}//end onPlatform()

	/**
	 * A query result whose first value is found or not.
	 *
	 * @param bool $found Whether the row exists.
	 *
	 * @return IResult
	 */
	private function queryResult(bool $found): IResult {
		$result = $this->createMock(IResult::class);
		$result->method('fetchOne')->willReturn($found === true ? 1 : false);

		return $result;
	}//end queryResult()

	/**
	 * Run the migration's post-schema step over a schema with or without the objects table.
	 *
	 * @param bool $hasTable Whether the objects table exists.
	 *
	 * @return void
	 */
	private function migrate(bool $hasTable): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_objects')->willReturn($hasTable);
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->with('dbtableprefix', 'oc_')->willReturn('oc_');

		(new Version1Date20260322120000(connection: $this->connection, config: $config))
			->postSchemaChange(output: $this->output, schemaClosure: static fn () => $schema, options: []);
	}//end migrate()
}//end class
