<?php

/**
 * A `_related` filter on a property row's value, run against a real database.
 *
 * The case list finds a case by the value its `caseProperty` row holds for one
 * property definition. The clause renders a guarded numeric comparison, so a
 * row of 80 must not pass `gte 100` the way the text '80' >= '100' would. A
 * caller without read access on the related schema gets no case and no error.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Query
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-the-object-query-filters-on-rows-of-a-related-schema
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit and DBAL helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Query;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicTableHandler;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Query\RelatedRowAccess;
use OCA\OpenRegister\Service\Query\RelatedRowFilterTarget;
use OCA\OpenRegister\Service\Query\RelatedRowLookups;
use OCA\OpenRegister\Service\Query\RelatedRowQueryApplier;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Service\Query\RelatedRowQueryApplier::class)]
#[CoversClass(\OCA\OpenRegister\Service\Query\RelatedRowExistsClause::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowAccess::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowFilterTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowLookups::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\AliasedRows::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\PropertyReadGuard::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowApplyRun::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowBlockField::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowBoundCondition::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowColumnSql::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowField::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowFilter::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowFilterApplication::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowFilterParser::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowFilterReading::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowFilterRequest::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowInnerRow::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowNames::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowNarrowing::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowParts::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowReadRefusal::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowReferenceFollowing::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowReferenceJoins::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowSource::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowSqlParts::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowSqlTarget::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowSubqueries::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowSubquery::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealRules::class)]
class RelatedRowPropertyValueDatabaseTest extends TestCase {

	/**
	 * The in-memory database the rendered SQL runs on.
	 *
	 * @var Connection
	 */
	private Connection $db;

	protected function setUp(): void {
		$this->db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
		// MariaDB syntax runs on SQLite once REGEXP exists: SQLite calls regexp(pattern, value).
		$this->db->getNativeConnection()->sqliteCreateFunction(
			'regexp',
			static fn (string $pattern, ?string $value): int => (int) ($value !== null && preg_match('/'.$pattern.'/', $value) === 1),
			2
		);

		// The case table (outer, schema 3) and the caseProperty table (related, schema 2).
		$this->db->executeStatement('CREATE TABLE openregister_table_1_3 (_uuid TEXT, _deleted TEXT)');
		$this->db->executeStatement(
			'CREATE TABLE openregister_table_1_2 (_uuid TEXT, _deleted TEXT, _owner TEXT, "case" TEXT, "property_definition" TEXT, "value" TEXT)'
		);
		$this->db->executeStatement("INSERT INTO openregister_table_1_3 (_uuid) VALUES ('case-120'), ('case-80')");
		$this->db->executeStatement(
			"INSERT INTO openregister_table_1_2 (_uuid, _owner, \"case\", \"property_definition\", \"value\") VALUES "
			."('row-1', 'alice', 'case-120', 'pd-P', '120'), ('row-2', 'alice', 'case-80', 'pd-P', '80')"
		);
	}

	private function caseUuidsMatching(array $query, string $readPredicate='TRUE'): array {
		$schema = new Schema();
		$schema->setId(2);
		$schema->setProperties(
			[
				'case'               => ['type' => 'string'],
				'propertyDefinition' => ['type' => 'string'],
				'value'              => ['type' => 'string'],
			]
		);
		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('findBySlug')->willReturn([$schema]);

		$tableHandler = $this->createMock(MagicTableHandler::class);
		$tableHandler->method('getTableNameForRegisterSchema')->willReturn('openregister_table_1_2');
		$tableHandler->method('existsTableForRegisterSchema')->willReturn(true);

		$rbac = $this->createMock(MagicRbacHandler::class);
		$rbac->method('buildRbacPredicateForAlias')->willReturn($readPredicate);

		$where = [];
		$parameters = [];
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('createFunction')->willReturnArgument(0);
		$qb->method('andWhere')->willReturnCallback(function (string $sql) use (&$where, $qb) {
			$where[] = $sql;
			return $qb;
		});
		$qb->method('setParameter')->willReturnCallback(function (string $name, mixed $value) use (&$parameters, $qb) {
			$parameters[$name] = $value;
			return $qb;
		});

		$register = new Register();
		$register->setId(1);

		(new RelatedRowQueryApplier(
			lookups: new RelatedRowLookups(schemaMapper: $schemaMapper, tableHandler: $tableHandler),
			db: $this->createMock(IDBConnection::class),
			logger: new NullLogger(),
			access: new RelatedRowAccess(rbac: $rbac, logger: new NullLogger())
		))->apply(
			target: new RelatedRowFilterTarget(
				qb: $qb,
				register: $register,
				organisationScopeFor: static fn (): array => ['mode' => MagicOrganizationHandler::SCOPE_ALL, 'uuids' => []]
			),
			query: $query
		);

		$sql = 'SELECT t._uuid FROM openregister_table_1_3 t WHERE '.implode(' AND ', $where).' ORDER BY t._uuid';

		return $this->db->fetchFirstColumn(str_replace('*PREFIX*', '', $sql), $parameters);
	}

	private static function valueAtLeast(string $bound): array {
		return ['_related' => ['caseProperty' => ['case' => ['propertyDefinition' => 'pd-P', 'value' => ['gte' => $bound]]]]];
	}

	public function testACaseIsFoundByThePropertyRowValueAndNotByTextOrder(): void {
		$this->assertSame(['case-120'], $this->caseUuidsMatching(self::valueAtLeast('100')));
	}

	public function testABoundBelowBothValuesFindsBothCases(): void {
		$this->assertSame(['case-120', 'case-80'], $this->caseUuidsMatching(self::valueAtLeast('50')));
	}

	public function testAnUnreadableRelatedRowFindsNoCaseAndRaisesNothing(): void {
		$this->assertSame([], $this->caseUuidsMatching(self::valueAtLeast('100'), 'FALSE'));
		$this->assertSame([], $this->caseUuidsMatching(self::valueAtLeast('50'), 'FALSE'));
	}
}//end class
