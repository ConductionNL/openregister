<?php

/**
 * RBAC rules on nested paths compile to SQL that SQLite runs.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.openregister.app
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Doctrine\DBAL\Platforms\SqlitePlatform;
use OCA\OpenRegister\Db\MagicMapper\RbacMatchSql;
use OCA\OpenRegister\Db\MagicMapper\RbacSqlDialect;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCP\IDBConnection;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Runs the compiled nested-path predicates on an in-memory SQLite database.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\RbacNestedPathSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacMatchSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacSqlDialect::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\NestedMatchPath::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RuleColumns::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RecordMetadataConditions::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacMatchValue::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacOperatorTerm::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\NestedColumnRef::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class RbacNestedPathSqliteTest extends TestCase {

	/**
	 * The database the predicates run on.
	 *
	 * @var PDO
	 */
	private PDO $pdo;

	/**
	 * Create a table whose `permissions` column holds the JSON the rules read.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		if (in_array('sqlite', PDO::getAvailableDrivers(), true) === false) {
			$this->markTestSkipped('pdo_sqlite is not available.');
		}

		$this->pdo = new PDO('sqlite::memory:');
		$this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$this->pdo->exec('CREATE TABLE objects (name TEXT, permissions TEXT)');
		$rows = [
			'owned by alice' => '{"viewers": "alice"}',
			'owned by bob'   => '{"viewers": "bob"}',
			'editors list'   => '{"viewers": ["editors", "guests"]}',
			'guests list'    => '{"viewers": ["guests"]}',
			'number'         => '{"viewers": 5}',
			'no viewers'     => '{}',
		];
		$insert = $this->pdo->prepare('INSERT INTO objects (name, permissions) VALUES (?, ?)');
		foreach ($rows as $name => $permissions) {
			$insert->execute([$name, $permissions]);
		}
	}//end setUp()

	/**
	 * A compiler for SQLite; `$user.groups` resolves to a list with a null in it.
	 *
	 * @return RbacMatchSql
	 */
	private function compiler(): RbacMatchSql {
		$matcher = $this->createMock(ConditionMatcher::class);
		$matcher->method('namesUnknownMetadata')->willReturn(false);
		$matcher->method('resolveDynamicValue')->willReturnCallback(
			static fn (mixed $value): mixed => match ($value) {
				'$user.groups' => ['editors', null, 'admins'],
				default => $value,
			}
		);

		$connection = $this->createMock(IDBConnection::class);
		$connection->method('getDatabasePlatform')->willReturn($this->createMock(SqlitePlatform::class));
		$connection->method('getDatabaseProvider')->willReturn(IDBConnection::PLATFORM_SQLITE);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($connection);

		return new RbacMatchSql($matcher, new RbacSqlDialect($container, $this->createMock(LoggerInterface::class)));
	}//end compiler()

	/**
	 * The names of the rows a condition admits.
	 *
	 * @param array<string, mixed> $conditions The rule's conditions.
	 *
	 * @return list<string>
	 */
	private function admitted(array $conditions): array {
		$predicate = $this->compiler()->matchConditions($conditions);
		$names     = $this->pdo->query("SELECT name FROM objects WHERE {$predicate} ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
		return array_values(array_map('strval', $names));
	}//end admitted()

	/**
	 * Scenario "a string condition on a nested path runs on SQLite".
	 *
	 * @return void
	 */
	public function testAStringConditionRunsOnSqlite(): void {
		$this->assertSame(['owned by alice'], $this->admitted(['permissions.viewers' => 'alice']));
	}//end testAStringConditionRunsOnSqlite()

	/**
	 * A list of strings (`$in`) admits each listed string and nothing else.
	 *
	 * @return void
	 */
	public function testAListConditionRunsOnSqlite(): void {
		$this->assertSame(
			['owned by alice', 'owned by bob'],
			$this->admitted(['permissions.viewers' => ['$in' => ['alice', 'bob']]])
		);
	}//end testAListConditionRunsOnSqlite()

	/**
	 * Scenario "`$contains` on a nested path runs on SQLite".
	 *
	 * @return void
	 */
	public function testContainsRunsOnSqlite(): void {
		$this->assertSame(['editors list'], $this->admitted(['permissions.viewers' => ['$contains' => '$user.groups']]));
	}//end testContainsRunsOnSqlite()

	/**
	 * `$exists` tells a present value from an absent one.
	 *
	 * @return void
	 */
	public function testExistsRunsOnSqlite(): void {
		$this->assertSame(['no viewers'], $this->admitted(['permissions.viewers' => ['$exists' => false]]));
	}//end testExistsRunsOnSqlite()
}//end class
