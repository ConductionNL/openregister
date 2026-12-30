<?php

/**
 * MagicMapper::createMissingIndexes: only an existing table is indexed.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit and reflection helpers use positional args.

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Tests\Unit\Db\MagicMapper\Support\MagicMapperFields;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Search\TextSearchConfiguration;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionProperty;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicColumnSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicPgTrgmProbe::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableIdentityIndex::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableIndexRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableIndexer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\SchemaDeclarationValidators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\UniqueConstraintEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class MagicMapperCreateMissingIndexesTest extends TestCase {

	/**
	 * The statements the indexer ran, in order.
	 *
	 * @var list<string>
	 */
	private array $sql = [];

	private function mapper(bool $tableExists): MagicMapper&MockObject {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn(new PostgreSQLPlatform());
		$db->method('executeStatement')->willReturnCallback(
			function (string $sql): int {
				$this->sql[] = $sql;
				return 0;
			}
		);
		$result = $this->createMock(IResult::class);
		$result->method('fetchOne')->willReturn(0);
		$statement = $this->createMock(IPreparedStatement::class);
		$statement->method('execute')->willReturn($result);
		$db->method('prepare')->willReturn($statement);
		$db->method('executeQuery')->willReturn($result);

		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->willReturn('oc_');

		$textSearch = $this->createMock(TextSearchConfiguration::class);
		$textSearch->method('active')->willReturn(null);

		$mapper = $this->getMockBuilder(MagicMapper::class)
			->disableOriginalConstructor()
			->onlyMethods(['existsTableForRegisterSchema', 'getTableNameForRegisterSchema'])
			->getMock();
		$mapper->method('existsTableForRegisterSchema')->willReturn($tableExists);
		if ($tableExists === true) {
			$mapper->expects($this->once())->method('getTableNameForRegisterSchema')->willReturn('openregister_table_4_9');
		} else {
			$mapper->expects($this->never())->method('getTableNameForRegisterSchema');
		}

		foreach (['db' => $db, 'logger' => new NullLogger(), 'config' => $config, 'textSearch' => $textSearch] as $name => $value) {
			MagicMapperFields::set($name, $mapper, $value);
		}

		return $mapper;
	}

	private function schema(): Schema {
		$schema = new Schema();
		$schema->setProperties(['titel' => ['type' => 'string']]);

		return $schema;
	}

	public function testAMissingTableIsNotIndexed(): void {
		$this->assertFalse($this->mapper(false)->createMissingIndexes(new Register(), $this->schema()));
		$this->assertSame([], $this->sql);
	}

	public function testAnExistingTableGetsItsIndexes(): void {
		$this->assertTrue($this->mapper(true)->createMissingIndexes(new Register(), $this->schema()));

		$this->assertNotSame([], $this->sql);
		foreach ($this->sql as $statement) {
			$this->assertStringContainsString('oc_openregister_table_4_9', $statement);
		}
	}
}
