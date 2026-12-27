<?php

/**
 * The magic-table catalog query names sqlite_master on SQLite.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SqlitePlatform;
use OCA\OpenRegister\Db\MagicMapper\MagicTableCatalogQuery;
use OCA\OpenRegister\Db\MagicMapper\MagicTableSql;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * SQLite has no information_schema: without its own branch every caller on SQLite
 * (the scheduled-notification sweep among them) found no magic table at all.
 */
class MagicStatisticsHandlerSqliteCatalogTest extends TestCase {

	/**
	 * The catalog query for a platform.
	 *
	 * @param string   $platform The Doctrine platform class.
	 * @param int|null $schemaId Only the tables of this schema.
	 *
	 * @return string The SQL.
	 */
	private function sqlFor(string $platform, ?int $schemaId): string {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn($this->createMock($platform));
		$logger = $this->createMock(LoggerInterface::class);

		return (new MagicTableCatalogQuery(sql: new MagicTableSql(db: $db, config: $this->createMock(IConfig::class), logger: $logger)))->listSql(schemaId: $schemaId);
	}

	public function testSqliteReadsSqliteMasterWithAnEscapeCharacter(): void {
		$sql = $this->sqlFor(platform: SqlitePlatform::class, schemaId: 55);

		$this->assertStringContainsString('FROM sqlite_master', $sql);
		$this->assertStringNotContainsString('information_schema', $sql);
		$this->assertStringContainsString("LIKE '*PREFIX*openregister_table_%\\_55' ESCAPE '\\'", $sql);
	}

	public function testPostgresAndMysqlStillReadInformationSchema(): void {
		$this->assertStringContainsString('current_schema()', $this->sqlFor(platform: PostgreSQLPlatform::class, schemaId: null));
		$this->assertStringContainsString('DATABASE()', $this->sqlFor(platform: MySQLPlatform::class, schemaId: null));
	}
}
