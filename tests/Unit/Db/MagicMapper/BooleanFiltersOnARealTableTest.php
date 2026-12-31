<?php

/**
 * The boolean-filter scenarios run as the raw-SQL condition against a real sqlite table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Doctrine\DBAL\Platforms\MySQLPlatform;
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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * Four objects: two drafts that are false, one true and one without the property.
 *
 * The SQL the cross-table path emits for a PHP boolean runs against an
 * in-memory table, and the test asserts the rows that come back rather than
 * the SQL text.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ConditionSqlRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicReadTable::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SchemaTypeConverter::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchCore::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\ComparableFilterValue::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchColumns::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchSettings::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchTables::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\NestedPathFilter::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\NullFilter::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\OrganisationBoundaryRules::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\RawObjectFieldFilter::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\TypedColumnRef::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Search\SearchGrammar::class)]
final class BooleanFiltersOnARealTableTest extends TestCase {

	/**
	 * The schema's declared properties.
	 */
	private const PROPERTIES = [
		'isDraft' => ['type' => 'boolean'],
		'titel'   => ['type' => 'string'],
	];

	/**
	 * The in-memory table.
	 *
	 * @var PDO
	 */
	private PDO $pdo;

	/**
	 * Fill the table: `false-1` and `false-2` hold false, `true` holds true, `unset` holds nothing.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		if (in_array('sqlite', PDO::getAvailableDrivers(), true) === false) {
			$this->markTestSkipped('pdo_sqlite is not available');
		}

		$this->pdo = new PDO('sqlite::memory:');
		$this->pdo->exec('CREATE TABLE besluiten (name TEXT, is_draft BOOLEAN, titel TEXT)');
		$insert = $this->pdo->prepare('INSERT INTO besluiten VALUES (?, ?, ?)');
		foreach ([['false-1', 0], ['false-2', 0], ['true', 1], ['unset', null]] as [$name, $draft]) {
			$insert->execute([$name, $draft, 'Besluit '.$name]);
		}
	}//end setUp()

	/**
	 * The names of the rows a filter bag returns.
	 *
	 * @param array<string, mixed> $query The search query.
	 *
	 * @return string[]
	 */
	private function rows(array $query): array {
		$schema = new Schema();
		$schema->setProperties(self::PROPERTIES);
		$pdo        = $this->pdo;
		$connection = $this->createMock(IDBConnection::class);
		$connection->method('quote')->willReturnCallback(static fn ($value): string => $pdo->quote((string)$value));

		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn(new MySQLPlatform());
		$handler = new MagicSearchHandler(
			core: new MagicSearchCore(
				db: $db,
				logger: $this->createMock(LoggerInterface::class),
				schemaTypeConverter: new SchemaTypeConverter(),
				dateTimeNormalizer: $this->createMock(DateTimeNormalizer::class)
			),
			access: new MagicSearchAccess(
				rbacHandler: $this->createMock(MagicRbacHandler::class),
				organizationHandler: $this->createMock(MagicOrganizationHandler::class),
				relatedRows: $this->createMock(RelatedRowQueryApplier::class)
			)
		);

		$run        = new ConditionSqlRun(query: $query, table: new MagicReadTable(schema: $schema), connection: $connection, isPostgres: false);
		$conditions = (new ReflectionMethod(MagicSearchHandler::class, 'buildObjectFilterConditionsSql'))->invoke($handler, $run);
		$where      = '1=1';
		if ($conditions !== []) {
			$where = implode(' AND ', $conditions);
		}

		return $this->pdo->query('SELECT name FROM besluiten WHERE '.$where.' ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
	}//end rows()

	/**
	 * `['isDraft' => true]` returns the one object holding true, and neither false nor unset.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-a-php-true-filter-returns-the-rows-that-hold-true
	 *
	 * @return void
	 */
	public function testAPhpTrueFilterReturnsOnlyTheRowHoldingTrue(): void {
		$this->assertSame(['true'], $this->rows(['isDraft' => true]));
		$this->assertSame(['true'], $this->rows(['isDraft' => 'true']));
	}//end testAPhpTrueFilterReturnsOnlyTheRowHoldingTrue()

	/**
	 * `['isDraft' => false]` returns the two false rows, as a boolean and as a string, never the unset one.
	 *
	 * @return void
	 */
	public function testAPhpFalseFilterReturnsTheTwoFalseRows(): void {
		$this->assertSame(['false-1', 'false-2'], $this->rows(['isDraft' => false]));
		$this->assertSame(['false-1', 'false-2'], $this->rows(['isDraft' => 'false']));
	}//end testAPhpFalseFilterReturnsTheTwoFalseRows()

	/**
	 * `ne true` and `in [false]` both return the two false rows, and the unset one is not widened in.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-a-boolean-in-an-operator-bag
	 *
	 * @return void
	 */
	public function testABooleanInAnOperatorBagReturnsTheTwoFalseRows(): void {
		$this->assertSame(['false-1', 'false-2'], $this->rows(['isDraft' => ['ne' => true]]));
		$this->assertSame(['false-1', 'false-2'], $this->rows(['isDraft' => ['in' => [false]]]));
	}//end testABooleanInAnOperatorBagReturnsTheTwoFalseRows()
}//end class
