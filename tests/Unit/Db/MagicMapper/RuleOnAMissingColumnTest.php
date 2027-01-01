<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport;
use OCA\OpenRegister\Db\MagicMapper\RbacAccessCall;
use OCA\OpenRegister\Db\MagicMapper\RbacFilterCall;
use OCA\OpenRegister\Db\MagicMapper\RbacResolvers;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\Rbac\DenyEnforcementMode;
use OCA\OpenRegister\Service\Rbac\DenyEntryMatcher;
use OCA\OpenRegister\Service\Rbac\DenyResolver;
use OCP\DB\QueryBuilder\ICompositeExpression;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IParameter;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * A rule on a column the queried table lacks grants nothing and denies on the deny path.
 *
 * Registers that share a schema can have magic tables that diverged, so one
 * table lacks a property's column. A match rule on it must not reach SQL there
 * (openregister#11364): an allow grants nothing, a deny empties the list, on
 * the raw-SQL and the QueryBuilder paths alike. A table whose columns could not
 * be read is judged by the schema alone.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler::class)]
#[CoversClass(\OCA\OpenRegister\Service\Rbac\RuleColumns::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacResolvers::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyEnforcementMode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyEntryMatcher::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftStatusPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectScopeResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ReadRuleTenancy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RecordMetadataConditions::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacFilterCall::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\AliasedRows::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacAccessCall::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacMatchSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacOperatorTerm::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacQueryMatch::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacSqlDialect::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AuthorizationColumn::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyQuestion::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyRowTest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\GrantedRows::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\McpScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RbacCollaborators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RbacFallbacks::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValueRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\LinkedTypesRule::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Authorization\AuthorizationBlock::class)]
#[UsesClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityReadGate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationListTerm::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationClearances::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClearanceResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantNarrower::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\UndecidablePosture::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacMatchValue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\NarrowedAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\NestedMatchPath::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\DenyRowSql::class)]
class RuleOnAMissingColumnTest extends TestCase {

	/**
	 * A handler for a signed-in non-admin in `editors`.
	 *
	 * @param string $denyMode The deny enforcement mode.
	 * @param ContainerInterface|null $container The container the platform is read from.
	 * @param \Closure|null $tableColumns A table's columns by table name; defaults to a table without `depublication_date`.
	 *
	 * @return MagicRbacHandler The handler.
	 */
	private function handler(string $denyMode = DenyEnforcementMode::MODE_STAGING, ?ContainerInterface $container = null, ?\Closure $tableColumns = null): MagicRbacHandler {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->willReturn(['editors']);
		$matcher = $this->createMock(ConditionMatcher::class);
		$matcher->method('resolveDynamicValue')->willReturnArgument(0);
		$matcher->method('namesUnknownMetadata')->willReturn(false);
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueBool')->willReturnCallback(static fn (string $app, string $key, bool $default = false): bool => $default);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $key === DenyEnforcementMode::CONFIG_KEY ? $denyMode : $default
		);

		return new MagicRbacHandler(
			identity: new MagicMapperIdentity(
				userSession: $session,
				groupManager: $groups,
				userManager: $this->createMock(IUserManager::class)
			),
			settings: new MagicRbacSettings(
				appConfig: $config,
				denyEnforcementMode: new DenyEnforcementMode($config, new NullLogger()),
				tableColumns: ($tableColumns ?? $this->diverged(...))
			),
			support: new MagicRbacSupport(
				conditionMatcher: $matcher,
				container: ($container ?? $this->createMock(ContainerInterface::class)),
				logger: new NullLogger()
			),
			resolvers: new RbacResolvers(objectScopeResolver: null, objectGrantResolver: null, denyResolver: new DenyResolver(new DenyEntryMatcher()))
		);
	}//end handler()

	/**
	 * A schema declaring `status`, `order`, `depublication_date` and whatever else is asked.
	 *
	 * @param array $authorization The block.
	 * @param array<string, mixed> $properties Further properties.
	 *
	 * @return Schema The schema.
	 */
	private function schema(array $authorization, array $properties = []): Schema {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setProperties(
			['status' => ['type' => 'string'], 'order' => ['type' => 'string'], 'depublication_date' => ['type' => 'string', 'format' => 'date-time'], 'meta' => ['type' => 'object']] + $properties
		);
		$schema->setAuthorization($authorization);

		return $schema;
	}//end schema()

	/**
	 * An allow rule on this clause.
	 *
	 * @param array $match The clause.
	 *
	 * @return array The block.
	 */
	private function allow(array $match): array {
		return ['read' => [['group' => 'editors', 'match' => $match]]];
	}//end allow()

	/**
	 * A grant with a conditional deny on this clause.
	 *
	 * @param array $match The clause.
	 *
	 * @return array The block.
	 */
	private function deny(array $match): array {
		return ['read' => ['editors'], 'deny' => ['read' => [['group' => 'editors', 'match' => $match]]]];
	}//end deny()

	/**
	 * A query builder whose expressions read back as text.
	 *
	 * @param array<int, string> $wheres Receives what the code passes to andWhere.
	 *
	 * @return IQueryBuilder The builder.
	 */
	private function queryBuilder(array &$wheres = []): IQueryBuilder {
		$text = static fn (string $sql): ICompositeExpression => new class($sql) implements ICompositeExpression {
			public function __construct(
				private readonly string $sql,
			) {
			}

			public function addMultiple(array $parts = []): ICompositeExpression {
				return $this;
			}

			public function add($part): ICompositeExpression {
				return $this;
			}

			public function count(): int {
				return 1;
			}

			public function getType(): string {
				return 'X';
			}

			public function __toString(): string {
				return $this->sql;
			}
		};

		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(static fn ($left, $right): string => 'eq(' . $left . ',' . $right . ')');
		$expr->method('andX')->willReturnCallback(static fn (...$parts): ICompositeExpression => $text('and(' . implode(',', array_map('strval', $parts)) . ')'));
		$expr->method('orX')->willReturnCallback(static fn (...$parts): ICompositeExpression => $text('or(' . implode(',', array_map('strval', $parts)) . ')'));

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnCallback(
			static fn ($value): IParameter => new class((string)json_encode($value)) implements IParameter {
				public function __construct(
					private readonly string $sql,
				) {
				}

				public function __toString(): string {
					return $this->sql;
				}
			}
		);
		$qb->method('createFunction')->willReturnCallback(
			static fn ($sql): IQueryFunction => new class((string)$sql) implements IQueryFunction {
				public function __construct(
					private readonly string $sql,
				) {
				}

				public function __toString(): string {
					return $this->sql;
				}
			}
		);
		$qb->method('andWhere')->willReturnCallback(
			static function (...$parts) use (&$wheres, $qb): IQueryBuilder {
				foreach ($parts as $part) {
					$wheres[] = (string)$part;
				}

				return $qb;
			}
		);

		return $qb;
	}//end queryBuilder()

	/**
	 * The diverged table: every column of the schema except `depublication_date` and `meta`.
	 *
	 * @param string $tableName The table.
	 *
	 * @return array<string, bool> The columns.
	 */
	private function diverged(string $tableName): array {
		$columns = ['_uuid' => true, '_owner' => true, '_organisation' => true, '_authorization' => true, '_status' => true, 'status' => true, 'order' => true];

		return $tableName === 'openregister_table_1_7' ? $columns : ($columns + ['depublication_date' => true, 'meta' => true]);
	}//end diverged()

	/**
	 * A call on one table.
	 *
	 * @param Schema $schema The schema.
	 * @param string $table The table.
	 *
	 * @return RbacAccessCall The call.
	 */
	private function on(Schema $schema, string $table = 'openregister_table_1_7'): RbacAccessCall {
		return (new RbacAccessCall(schema: $schema))->forAction('read')->onTable(tableName: $table);
	}//end on()

	/**
	 * Scenario: an allow on a column the table lacks compiles to `1 = 0`; on a table that has it, to the column.
	 *
	 * @return void
	 */
	public function testAnAllowOnAMissingColumnGrantsNothingWithoutAnError(): void {
		$handler = $this->handler();
		$schema = $this->schema($this->allow(['depublication_date' => ['$gt' => '2026-01-01']]));

		$lacking = implode(' OR ', $handler->buildRbacConditionsSql($this->on($schema))['conditions']);
		$this->assertStringContainsString('1 = 0', $lacking);
		$this->assertStringNotContainsString('depublication_date', $lacking);

		$having = implode(' OR ', $handler->buildRbacConditionsSql($this->on($schema, 'openregister_table_2_7'))['conditions']);
		$this->assertStringContainsString('depublication_date', $having);
	}//end testAnAllowOnAMissingColumnGrantsNothingWithoutAnError()

	/**
	 * A nested path whose JSON column the table lacks grants nothing either.
	 *
	 * @return void
	 */
	public function testANestedPathOnAMissingColumnGrantsNothing(): void {
		$lacking = implode(' OR ', $this->handler()->buildRbacConditionsSql($this->on($this->schema($this->allow(['meta.kind' => 'a']))))['conditions']);

		$this->assertStringContainsString('1 = 0', $lacking);
		$this->assertStringNotContainsString('meta', $lacking);
	}//end testANestedPathOnAMissingColumnGrantsNothing()

	/**
	 * Scenario: a deny on a column the table lacks empties the list, never `NOT (1 = 0)`.
	 *
	 * @return void
	 */
	public function testADenyOnAMissingColumnDenies(): void {
		$handler = $this->handler(denyMode: DenyEnforcementMode::MODE_ENFORCING);
		$schema = $this->schema($this->deny(['depublication_date' => ['$gt' => '2026-01-01']]));

		$this->assertSame([], $handler->buildRbacConditionsSql($this->on($schema))['conditions']);

		$control = implode(' OR ', $handler->buildRbacConditionsSql($this->on($schema, 'openregister_table_2_7'))['conditions']);
		$this->assertStringContainsString('NOT (', $control);
		$this->assertStringContainsString('depublication_date', $control);
	}//end testADenyOnAMissingColumnDenies()

	/**
	 * Scenario: the QueryBuilder search path closes the allow and empties the list on the deny alike.
	 *
	 * @return void
	 */
	public function testTheQueryBuilderPathBehavesTheSame(): void {
		$wheres = [];
		$this->handler()->applyRbacFilters(
			(new RbacFilterCall(qb: $this->queryBuilder($wheres), schema: $this->schema($this->allow(['depublication_date' => 'x']))))->onTable(tableName: 'openregister_table_1_7')
		);
		$this->assertCount(1, $wheres);
		$this->assertStringContainsString(',eq(1,0))', $wheres[0]);
		$this->assertStringNotContainsString('depublication_date', $wheres[0]);

		$wheres = [];
		$this->handler(denyMode: DenyEnforcementMode::MODE_ENFORCING)->applyRbacFilters(
			(new RbacFilterCall(qb: $this->queryBuilder($wheres), schema: $this->schema($this->deny(['depublication_date' => 'x']))))->onTable(tableName: 'openregister_table_1_7')
		);
		$this->assertSame(['eq(1,0)'], $wheres);

		$wheres = [];
		$this->handler()->applyRbacFilters(
			(new RbacFilterCall(qb: $this->queryBuilder($wheres), schema: $this->schema($this->allow(['depublication_date' => 'x']))))->onTable(tableName: 'openregister_table_2_7')
		);
		$this->assertStringContainsString('eq(t.depublication_date,"x")', $wheres[0]);
	}//end testTheQueryBuilderPathBehavesTheSame()

	/**
	 * Scenario: a table whose columns could not be read is judged by the schema, and is read again on the next query.
	 *
	 * @return void
	 */
	public function testAFailedColumnReadIsJudgedByTheSchemaAndReadAgain(): void {
		$reads = 0;
		$reader = function (string $tableName) use (&$reads): array {
			$reads++;
			return $reads === 1 ? [] : $this->diverged($tableName);
		};
		$handler = $this->handler(tableColumns: $reader);
		$schema = $this->schema($this->allow(['depublication_date' => 'x']));

		$first = implode(' OR ', $handler->buildRbacConditionsSql($this->on($schema))['conditions']);
		$this->assertStringContainsString('depublication_date', $first);

		$second = implode(' OR ', $handler->buildRbacConditionsSql($this->on($schema))['conditions']);
		$this->assertStringNotContainsString('depublication_date', $second);
		$this->assertSame(2, $reads);
	}//end testAFailedColumnReadIsJudgedByTheSchemaAndReadAgain()

	/**
	 * A call without a table, as for a single-object check, is judged by the schema alone.
	 *
	 * @return void
	 */
	public function testACallWithoutATableIsJudgedByTheSchema(): void {
		$schema = $this->schema($this->allow(['depublication_date' => 'x']));
		$sql = implode(' OR ', $this->handler()->buildRbacConditionsSql((new RbacAccessCall(schema: $schema))->forAction('read'))['conditions']);

		$this->assertStringContainsString('depublication_date', $sql);
	}//end testACallWithoutATableIsJudgedByTheSchema()

	/**
	 * On real tables, one without the column: the query runs on both, and only the table with the column grants.
	 *
	 * The columns are read from the database itself, so this is the read the
	 * mapper's column cache does, not a double of it.
	 *
	 * @return void
	 */
	#[RequiresPhpExtension('pdo_sqlite')]
	public function testRealTablesRunAndOnlyTheTableWithTheColumnGrants(): void {
		$pdo = new PDO('sqlite::memory:');
		$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$pdo->sqliteCreateFunction('JSON_UNQUOTE', static fn (?string $value): ?string => $value, 1);
		$pdo->exec('CREATE TABLE openregister_table_1_7 (k TEXT, _uuid TEXT, _owner TEXT, _organisation TEXT, _authorization TEXT, _status TEXT, status TEXT)');
		$pdo->exec('CREATE TABLE openregister_table_2_7 (k TEXT, _uuid TEXT, _owner TEXT, _organisation TEXT, _authorization TEXT, _status TEXT, status TEXT, depublication_date TEXT)');
		$pdo->exec("INSERT INTO openregister_table_1_7 VALUES ('a', 'u1', 'bob', NULL, NULL, NULL, 'open')");
		$pdo->exec("INSERT INTO openregister_table_2_7 VALUES ('b', 'u2', 'bob', NULL, NULL, NULL, 'open', 'x'), ('c', 'u3', 'bob', NULL, NULL, NULL, 'open', 'y')");

		$reader = static function (string $tableName) use ($pdo): array {
			$columns = [];
			foreach ($pdo->query('PRAGMA table_info(' . $tableName . ')')->fetchAll(PDO::FETCH_ASSOC) as $column) {
				$columns[strtolower($column['name'])] = true;
			}

			return $columns;
		};
		$handler = $this->handler(tableColumns: $reader);
		$schema = $this->schema($this->allow(['depublication_date' => 'x']));
		$rows = static function (string $table) use ($pdo, $handler, $schema): array {
			$conditions = $handler->buildRbacConditionsSql((new RbacAccessCall(schema: $schema))->forAction('read')->onTable(tableName: $table))['conditions'];
			$where = '(' . implode(') OR (', $conditions) . ')';

			return $pdo->query('SELECT k FROM ' . $table . ' WHERE ' . $where . ' ORDER BY k')->fetchAll(PDO::FETCH_COLUMN);
		};

		$this->assertSame([], $rows('openregister_table_1_7'));
		$this->assertSame(['b'], $rows('openregister_table_2_7'));
	}//end testRealTablesRunAndOnlyTheTableWithTheColumnGrants()
}//end class
