<?php

/**
 * A required scalar property gets an equality index on its column by default.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Db\MagicMapper\MagicPgTrgmProbe;
use OCA\OpenRegister\Db\MagicMapper\MagicPostgresIndexes;
use OCA\OpenRegister\Db\MagicMapper\MagicTableIndexer;
use OCA\OpenRegister\Db\MagicMapper\MagicTableIndexRun;
use OCA\OpenRegister\Db\Schema;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The equality index: which properties get it, how each platform builds it, and when a sync drops it.
 */
final class MagicTableIndexerEqualityIndexTest extends TestCase {

	/**
	 * Every statement the connection was asked to run, in order.
	 *
	 * @var array<int, string>
	 */
	private array $statements = [];

	/**
	 * An indexer over a connection that records its statements.
	 *
	 * @param AbstractPlatform $platform The platform.
	 *
	 * @return MagicTableIndexer
	 */
	private function indexer(AbstractPlatform $platform): MagicTableIndexer {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn($platform);
		$db->method('executeStatement')->willReturnCallback(
			function (string $sql): int {
				$this->statements[] = $sql;
				return 0;
			}
		);
		$result = $this->createMock(IResult::class);
		$result->method('fetchOne')->willReturn(0);
		$prepared = $this->createMock(IPreparedStatement::class);
		$prepared->method('execute')->willReturn($result);
		$db->method('prepare')->willReturn($prepared);

		$logger = $this->createMock(LoggerInterface::class);

		return new MagicTableIndexer(new MagicPostgresIndexes($db, $logger, new MagicPgTrgmProbe($db, $logger)));
	}//end indexer()

	/**
	 * The benchmark's schema: name required, the rest not.
	 *
	 * @param array<string, array<string, mixed>> $extra Properties added or replaced.
	 *
	 * @return Schema
	 */
	private static function schema(array $extra = []): Schema {
		$schema = new Schema();
		$schema->setProperties(
			$extra + [
				'name' => ['type' => 'string'],
				'number' => ['type' => 'integer'],
				'category' => ['type' => 'string'],
			]
		);
		$schema->setRequired(['name']);

		return $schema;
	}//end schema()

	/**
	 * The equality index statements that ran.
	 *
	 * @return array<int, string>
	 */
	private function equalityStatements(): array {
		return array_values(array_filter($this->statements, static fn (string $sql): bool => str_contains($sql, '_eq_idx')));
	}//end equalityStatements()

	/**
	 * On PostgreSQL a required text property gets a hash index, and only that property.
	 *
	 * @return void
	 */
	public function testARequiredTextPropertyGetsAHashIndexOnPostgres(): void {
		$this->indexer(platform: new PostgreSQLPlatform())->create(
			run: new MagicTableIndexRun(tableName: 'openregister_table_1_2', fullTableName: 'oc_openregister_table_1_2'),
			schema: self::schema()
		);

		$this->assertSame(
			['CREATE INDEX IF NOT EXISTS openregister_table_1_2_name_eq_idx ON oc_openregister_table_1_2 USING HASH ("name")'],
			$this->equalityStatements()
		);
	}//end testARequiredTextPropertyGetsAHashIndexOnPostgres()

	/**
	 * On MySQL a required text property is indexed by its leading characters; a number gets a plain index.
	 *
	 * @return void
	 */
	public function testMySqlIndexesATextColumnByItsPrefix(): void {
		$schema = self::schema();
		$schema->setRequired(['name', 'number']);
		$this->indexer(platform: new MySQLPlatform())->create(
			run: new MagicTableIndexRun(tableName: 'openregister_table_1_2', fullTableName: 'oc_openregister_table_1_2'),
			schema: $schema
		);

		$this->assertSame(
			[
				'CREATE INDEX openregister_table_1_2_name_eq_idx ON oc_openregister_table_1_2 (`name`(191))',
				'CREATE INDEX openregister_table_1_2_number_eq_idx ON oc_openregister_table_1_2 (`number`)',
			],
			$this->equalityStatements()
		);
	}//end testMySqlIndexesATextColumnByItsPrefix()

	/**
	 * A property that sets `indexed` (either way), is a facet, or is not scalar gets no equality index.
	 *
	 * @return void
	 */
	public function testAnExplicitIndexChoiceOrANonScalarTypeGetsNone(): void {
		$schema = self::schema();
		$schema->setRequired(['name', 'number', 'category', 'tags']);
		$schema->setProperties(
			[
				'name' => ['type' => 'string', 'indexed' => false],
				'number' => ['type' => 'integer', 'indexed' => true],
				'category' => ['type' => 'string', 'facetable' => true],
				'tags' => ['type' => 'array', 'items' => ['type' => 'string']],
			]
		);

		$this->indexer(platform: new PostgreSQLPlatform())->create(
			run: new MagicTableIndexRun(tableName: 'openregister_table_1_2', fullTableName: 'oc_openregister_table_1_2'),
			schema: $schema
		);

		$this->assertSame([], $this->equalityStatements());
	}//end testAnExplicitIndexChoiceOrANonScalarTypeGetsNone()

	/**
	 * A sync keeps the equality index of a required property and drops it once the property is optional.
	 *
	 * @return void
	 */
	public function testASyncDropsTheEqualityIndexOfAPropertyNoLongerRequired(): void {
		$existing = ['openregister_table_1_2_name_eq_idx'];
		$run      = new MagicTableIndexRun(tableName: 'openregister_table_1_2', fullTableName: 'oc_openregister_table_1_2');

		$this->assertSame([], $this->indexer(platform: new PostgreSQLPlatform())->dropUnasked(run: $run, schema: self::schema(), existing: $existing));

		$optional = self::schema();
		$optional->setRequired([]);
		$this->assertSame(
			['openregister_table_1_2_name_eq_idx'],
			$this->indexer(platform: new PostgreSQLPlatform())->dropUnasked(run: $run, schema: $optional, existing: $existing)
		);
	}//end testASyncDropsTheEqualityIndexOfAPropertyNoLongerRequired()

	/**
	 * The index list names the equality index and the flag that asked for it.
	 *
	 * @return void
	 */
	public function testTheIndexListNamesTheEqualityIndex(): void {
		$described = $this->indexer(platform: new PostgreSQLPlatform())->describe(
			run: new MagicTableIndexRun(tableName: 'openregister_table_1_2', fullTableName: 'oc_openregister_table_1_2'),
			schema: self::schema(),
			existing: ['openregister_table_1_2_name_eq_idx']
		);

		$this->assertSame(
			[['name' => 'openregister_table_1_2_name_eq_idx', 'property' => 'name', 'column' => 'name', 'kind' => 'equality', 'flag' => 'required']],
			$described
		);
	}//end testTheIndexListNamesTheEqualityIndex()

	/**
	 * An equality index the database refuses (MySQL has no IF NOT EXISTS) is skipped with a debug line,
	 * and the next required property still gets its own.
	 *
	 * @return void
	 */
	public function testARefusedEqualityIndexIsSkippedAndTheNextOneIsStillCreated(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn(new MySQLPlatform());
		$db->method('executeStatement')->willReturnCallback(
			function (string $sql): int {
				$this->statements[] = $sql;
				if (str_contains($sql, '_name_eq_idx') === true) {
					throw new \Exception('Duplicate key name');
				}

				return 0;
			}
		);
		$result = $this->createMock(IResult::class);
		$result->method('fetchOne')->willReturn(0);
		$prepared = $this->createMock(IPreparedStatement::class);
		$prepared->method('execute')->willReturn($result);
		$db->method('prepare')->willReturn($prepared);

		$debug  = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('debug')->willReturnCallback(
			static function (string $message, array $context = []) use (&$debug): void {
				$debug[] = [$message, $context];
			}
		);

		$schema = self::schema();
		$schema->setRequired(['name', 'number']);
		(new MagicTableIndexer(new MagicPostgresIndexes($db, $logger, new MagicPgTrgmProbe($db, $logger))))->create(
			run: new MagicTableIndexRun(tableName: 'openregister_table_1_2', fullTableName: 'oc_openregister_table_1_2'),
			schema: $schema
		);

		$this->assertSame(
			[
				'CREATE INDEX openregister_table_1_2_name_eq_idx ON oc_openregister_table_1_2 (`name`(191))',
				'CREATE INDEX openregister_table_1_2_number_eq_idx ON oc_openregister_table_1_2 (`number`)',
			],
			$this->equalityStatements()
		);
		$skipped = array_values(array_filter($debug, static fn (array $line): bool => $line[0] === '[MagicMapper] Skipped the equality index of a required property'));
		$this->assertSame(
			[['tableName' => 'openregister_table_1_2', 'column' => 'name', 'error' => 'Duplicate key name']],
			array_column($skipped, 1)
		);
	}//end testARefusedEqualityIndexIsSkippedAndTheNextOneIsStillCreated()
}//end class
