<?php

/**
 * A condition group narrows a facet exactly as it narrows the list and its count.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-the-count-and-a-facet-agree-with-the-list
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Doctrine\DBAL\Platforms\SqlitePlatform;
use OCA\OpenRegister\Db\MagicMapper\MagicFacetHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicReadTable;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchCore;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Db\MagicMapper\WhereClauseRequest;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCA\OpenRegister\Service\Query\RelatedRowQueryApplier;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PDO;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionMethod;

/**
 * The facet's union path takes its conditions from MagicSearchHandler::buildWhereClause()
 * with the query minus `_facets`. These tests run that path on a real SQLite table.
 */
class MagicFacetConditionGroupAgreementTest extends TestCase {

	/**
	 * The spec's tree: AND(place eq Zuiddrecht, OR(industry eq horeca, industry eq detailhandel)).
	 */
	private const TREE = [
		'type'     => 'AND',
		'children' => [
			['field' => 'place', 'operator' => 'eq', 'value' => 'Zuiddrecht'],
			[
				'type'     => 'OR',
				'children' => [
					['field' => 'industry', 'operator' => 'eq', 'value' => 'horeca'],
					['field' => 'industry', 'operator' => 'eq', 'value' => 'detailhandel'],
				],
			],
		],
	];

	private PDO $pdo;

	protected function setUp(): void {
		if (in_array('sqlite', PDO::getAvailableDrivers(), true) === false) {
			$this->markTestSkipped('pdo_sqlite is not available');
		}

		// Zuiddrecht: 4 horeca, 3 detailhandel, 5 bouw; Noordrecht: 6 horeca. One deleted Zuiddrecht horeca row.
		$this->pdo = new PDO('sqlite::memory:');
		$this->pdo->exec('CREATE TABLE clients (place TEXT, industry TEXT, _deleted TEXT, _archived TEXT, _status TEXT, _organisation TEXT)');
		$rows = [['Zuiddrecht', 'horeca', 4], ['Zuiddrecht', 'detailhandel', 3], ['Zuiddrecht', 'bouw', 5], ['Noordrecht', 'horeca', 6]];
		foreach ($rows as [$place, $industry, $count]) {
			for ($i = 0; $i < $count; $i++) {
				$this->pdo->exec("INSERT INTO clients (place, industry) VALUES ('{$place}', '{$industry}')");
			}
		}

		$this->pdo->exec("INSERT INTO clients (place, industry, _deleted) VALUES ('Zuiddrecht', 'horeca', '2026-12-01')");
	}

	/**
	 * A search handler on SQLite whose caller sees every organisation and passes RBAC.
	 */
	private function searchHandler(): MagicSearchHandler {
		$pdo        = $this->pdo;
		$connection = $this->createMock(IDBConnection::class);
		$connection->method('quote')->willReturnCallback(static fn ($value): string => $pdo->quote((string)$value));
		$queryBuilder = $this->createMock(IQueryBuilder::class);
		$queryBuilder->method('getConnection')->willReturn($connection);
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($queryBuilder);
		$db->method('getDatabasePlatform')->willReturn(new SqlitePlatform());

		$rbac = $this->createMock(MagicRbacHandler::class);
		$rbac->method('buildRbacConditionsSql')->willReturn(['bypass' => true, 'conditions' => []]);
		$organisations = $this->createMock(MagicOrganizationHandler::class);
		$organisations->method('resolveOrganizationScope')->willReturn(['mode' => MagicOrganizationHandler::SCOPE_ALL, 'uuids' => []]);

		return new MagicSearchHandler(
			core: new MagicSearchCore(
				db: $db,
				logger: $this->createMock(LoggerInterface::class),
				schemaTypeConverter: new SchemaTypeConverter(),
				dateTimeNormalizer: $this->createMock(DateTimeNormalizer::class)
			),
			access: new MagicSearchAccess(
				rbacHandler: $rbac,
				organizationHandler: $organisations,
				relatedRows: $this->createMock(RelatedRowQueryApplier::class)
			)
		);
	}

	/**
	 * The query a facet request hands to the union path, as MagicFacetHandler builds it.
	 *
	 * @param array<string, mixed> $query The request query.
	 *
	 * @return array<string, mixed>
	 */
	private function facetBaseQuery(array $query): array {
		$handler = (new ReflectionClass(MagicFacetHandler::class))->newInstanceWithoutConstructor();

		return (new ReflectionMethod(MagicFacetHandler::class, 'withoutFacets'))->invoke($handler, $query);
	}

	/**
	 * The WHERE text the union path puts on the table for a query.
	 *
	 * @param array<string, mixed> $query The query.
	 */
	private function where(array $query): string {
		$schema = new Schema();
		$schema->setProperties(['place' => ['type' => 'string'], 'industry' => ['type' => 'string']]);
		$table = new MagicReadTable(schema: $schema, registerId: 1, tableName: 'clients');

		$conditions = $this->searchHandler()->buildWhereClause(request: new WhereClauseRequest(query: $query, table: $table));

		return implode(' AND ', $conditions);
	}

	public function testTheFacetKeepsTheConditionGroupOfTheList(): void {
		$base = $this->facetBaseQuery(['_where' => self::TREE, '_facets' => ['industry' => ['type' => 'terms']]]);

		$this->assertSame(['_where' => self::TREE], $base);
	}

	public function testTheCountAndTheIndustryFacetAgreeWithTheList(): void {
		$query = ['_where' => self::TREE, '_facets' => ['industry' => ['type' => 'terms']]];
		$where = $this->where($this->facetBaseQuery($query));

		$list  = $this->pdo->query('SELECT industry FROM clients WHERE '.$where)->fetchAll(PDO::FETCH_COLUMN);
		$count = (int)$this->pdo->query('SELECT COUNT(*) FROM clients WHERE '.$where)->fetchColumn();
		$facet = $this->pdo->query('SELECT industry, COUNT(*) FROM clients WHERE '.$where.' GROUP BY industry ORDER BY industry')->fetchAll(PDO::FETCH_KEY_PAIR);

		$this->assertCount(7, $list);
		$this->assertSame(7, $count);
		$this->assertSame(['detailhandel' => 3, 'horeca' => 4], array_map('intval', $facet));
		$listed = array_count_values($list);
		ksort($listed);
		$this->assertSame($listed, array_map('intval', $facet));
	}
}
