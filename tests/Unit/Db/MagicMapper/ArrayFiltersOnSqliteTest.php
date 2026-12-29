<?php

/**
 * Array-property filters on SQLite through the search handler: the rows each one returns.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Doctrine\DBAL\Platforms\SqlitePlatform;
use OCA\OpenRegister\Db\MagicMapper\ConditionSqlRun;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicReadTable;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchCore;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCA\OpenRegister\Service\Query\RelatedRowQueryApplier;
use OCP\IDBConnection;
use PDO;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * Array-property filters through the search handler on a real SQLite table, with SQLite as the platform.
 *
 * SQLite has no JSON_CONTAINS, so these filters only work when the handler tells
 * JsonArrayContainment the platform is SQLite (openregister#21465). No stand-in
 * JSON_CONTAINS function is registered here, unlike PropertyFiltersOnARealTableTest.
 */
#[\PHPUnit\Framework\Attributes\CoversClass(MagicSearchHandler::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\JsonArrayContainment::class)]
final class ArrayFiltersOnSqliteTest extends TestCase {

	/**
	 * The schema's properties.
	 */
	private const PROPERTIES = [
		'endpoints'   => ['type' => 'array'],
		'identifiers' => ['type' => 'array'],
	];

	/**
	 * The in-memory database.
	 *
	 * @var PDO
	 */
	private PDO $pdo;

	/**
	 * A table of four products whose lists hold endpoints and identifiers.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		if (in_array('sqlite', PDO::getAvailableDrivers(), true) === false) {
			$this->markTestSkipped('pdo_sqlite is not available');
		}

		$this->pdo = new PDO('sqlite::memory:');
		$this->pdo->exec('CREATE TABLE products (name TEXT, endpoints TEXT, identifiers TEXT, _register INTEGER, _schema INTEGER, _owner TEXT)');
		$rows = [
			['a', '["e-1","e-2"]', '[{"system":"decos","identifier":"Z-1"}]', 1, 2, 'admin'],
			['b', '["e-3"]', '[{"system":"decos","identifier":"Z-2"}]', 1, 2, 'admin'],
			['c', null, null, 1, 2, 'admin'],
			['d', '[]', '[{"system":"kvk","identifier":"Z-1"}]', 1, 2, 'admin'],
		];
		$insert = $this->pdo->prepare('INSERT INTO products VALUES (?, ?, ?, ?, ?, ?)');
		foreach ($rows as $row) {
			$insert->execute($row);
		}
	}//end setUp()

	/**
	 * A search handler on a connection whose platform is SQLite.
	 *
	 * @return MagicSearchHandler
	 */
	private function handler(): MagicSearchHandler {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn(new SqlitePlatform());
		$related = $this->createMock(RelatedRowQueryApplier::class);
		$related->method('mayReadProperty')->willReturn(true);

		return new MagicSearchHandler(
			core: new MagicSearchCore(
				db: $db,
				logger: $this->createMock(LoggerInterface::class),
				schemaTypeConverter: new SchemaTypeConverter(),
				dateTimeNormalizer: $this->createMock(DateTimeNormalizer::class)
			),
			access: new MagicSearchAccess(
				rbacHandler: $this->createMock(MagicRbacHandler::class),
				organizationHandler: $this->createMock(MagicOrganizationHandler::class),
				relatedRows: $related
			)
		);
	}//end handler()

	/**
	 * The names of the rows the handler's object-filter conditions select.
	 *
	 * @param array $query The filters.
	 *
	 * @return array<int, string>
	 */
	private function rows(array $query): array {
		$schema = new Schema();
		$schema->setProperties(self::PROPERTIES);
		$pdo        = $this->pdo;
		$connection = $this->createMock(IDBConnection::class);
		$connection->method('quote')->willReturnCallback(static fn ($value): string => $pdo->quote((string)$value));
		$run = new ConditionSqlRun(query: $query, table: new MagicReadTable(schema: $schema), connection: $connection, isPostgres: false);

		$conditions = (new ReflectionMethod(MagicSearchHandler::class, 'buildObjectFilterConditionsSql'))->invoke($this->handler(), $run);
		$where      = ($conditions === []) ? '1=1' : implode(' AND ', $conditions);

		return $this->pdo->query('SELECT name FROM products WHERE '.$where.' ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
	}//end rows()

	/**
	 * `?endpoints=e-1` returns only the product whose list holds it, and writes no JSON_CONTAINS.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 *
	 * @return void
	 */
	public function testOneValueOnAListPropertyReturnsTheRowHoldingIt(): void {
		$this->assertSame(['a'], $this->rows(['endpoints' => 'e-1']));
	}//end testOneValueOnAListPropertyReturnsTheRowHoldingIt()

	/**
	 * Several values on a list property return the rows holding any of them.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 *
	 * @return void
	 */
	public function testSeveralValuesOnAListPropertyAreOred(): void {
		$this->assertSame(['a', 'b'], $this->rows(['endpoints' => ['e-2', 'e-3']]));
	}//end testSeveralValuesOnAListPropertyAreOred()

	/**
	 * The `contains` operator returns the row with one entry holding every given key and value.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 *
	 * @return void
	 */
	public function testContainsMatchesAnEntryHoldingEveryKeyAndValue(): void {
		$this->assertSame(['a'], $this->rows(['identifiers' => ['contains' => ['system' => 'decos', 'identifier' => 'Z-1']]]));
		$this->assertSame(['a', 'b'], $this->rows(['identifiers' => ['contains' => ['system' => 'decos']]]));
	}//end testContainsMatchesAnEntryHoldingEveryKeyAndValue()
}//end class
