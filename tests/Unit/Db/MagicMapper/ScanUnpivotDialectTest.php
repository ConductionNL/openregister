<?php

/**
 * Tests of the unpivot scan: one unpivot run on PostgreSQL and MariaDB when their DSNs are set.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-D.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumnHealer;
use OCA\OpenRegister\Db\MagicMapper\Plan\Scan;
use OCA\OpenRegister\Db\MagicMapper\Plan\ScanTarget;
use OCA\OpenRegister\Db\MagicMapper\ResolvedScan;
use OCA\OpenRegister\Db\MagicMapper\ScanAccess;
use OCA\OpenRegister\Db\MagicMapper\ScanColumns;
use OCA\OpenRegister\Db\MagicMapper\ScanCompiler;
use OCA\OpenRegister\Db\MagicMapper\ScanListLenses;
use OCA\OpenRegister\Db\MagicMapper\ScanRules;
use OCA\OpenRegister\Db\MagicMapper\ScanSubject;
use OCA\OpenRegister\Db\MagicMapper\ScanTable;
use OCA\OpenRegister\Db\MagicMapper\ScanUnpivot;
use OCA\OpenRegister\Db\Schema;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * An unpivot scan gives the same triples on PostgreSQL and MariaDB as on SQLite.
 *
 * Each case needs a database: set OR_TEST_PGSQL_DSN (for example
 * `pgsql:host=127.0.0.1;port=5432;dbname=t`) or OR_TEST_MARIADB_DSN, with OR_TEST_DB_USER and
 * OR_TEST_DB_PASSWORD when the server asks for them. Without the variable the case is skipped.
 */
final class ScanUnpivotDialectTest extends TestCase {

	private const METADATA = ['_uuid', '_organisation', '_deleted', '_archived', '_status', '_owner'];

	private function connect(string $variable): PDO {
		$dsn = getenv($variable);
		if (is_string($dsn) === false || $dsn === '') {
			$this->markTestSkipped($variable.' is not set');
		}

		$user     = getenv('OR_TEST_DB_USER');
		$password = getenv('OR_TEST_DB_PASSWORD');
		if (is_string($user) === false) {
			$user = null;
		}

		if (is_string($password) === false) {
			$password = null;
		}

		return new PDO($dsn, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
	}

	/**
	 * Compile an unpivot scan of a schema on a dialect and run it over the rows.
	 *
	 * @param PDO          $pdo      The connection.
	 * @param string       $platform The dialect, `mysql` or `postgres`.
	 * @param Schema       $schema   The scanned schema.
	 * @param list<string> $readable The property columns of the table the caller may read.
	 * @param string       $flag     The SQL type of the boolean column.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function scanRows(PDO $pdo, string $platform, Schema $schema, array $readable, string $flag): array {
		$table = 'or_unpivot_dialect';
		$pdo->exec('DROP TABLE IF EXISTS '.$table);
		$json = 'VARCHAR(50)';
		$on   = '1';
		$off  = '0';
		if ($platform === 'postgres') {
			$json = 'JSONB';
			$on   = 'TRUE';
			$off  = 'FALSE';
		}

		$pdo->exec(
			'CREATE TABLE '.$table.' (_uuid VARCHAR(20), _organisation VARCHAR(20), _deleted '.$json.', _archived '.$json
			.', _status VARCHAR(20), _owner VARCHAR(20), actief '.$flag.', straat VARCHAR(40), taxatie INTEGER)'
		);
		$pdo->exec(
			"INSERT INTO ".$table." VALUES ('p1', 'A', NULL, NULL, NULL, 'piet', ".$on.", 'Dorpsstraat', 5), "
			."('p2', 'A', NULL, NULL, NULL, 'piet', ".$off.", NULL, NULL)"
		);

		$columns = new ScanColumns(
			tableColumns: static fn (string $name): array => [...self::METADATA, 'actief', 'straat'],
			mayRead: static fn (Schema $schema, string $property): bool => in_array($property, $readable, true)
		);
		$healer  = $this->createMock(MagicMetadataColumnHealer::class);
		$healer->method('missingFor')->willReturn([]);
		$compiler = new ScanCompiler(
			rules: new ScanRules(lenses: new ScanListLenses(healer: $healer, owner: 'jan')),
			columns: $columns,
			unpivot: new ScanUnpivot(columns: $columns, dialect: new ScanTable(name: '', platform: $platform))
		);
		$compiled = $compiler->compile(
			scan: Scan::unpivot(target: new ScanTarget(register: 'bag', schema: 'pand'), alias: 't'),
			resolved: new ResolvedScan(
				subject: new ScanSubject(schema: $schema, table: new ScanTable(name: $table, platform: $platform)),
				access: new ScanAccess(organisationScope: ['mode' => 'all', 'uuids' => []])
			)
		);

		$statement = $pdo->prepare('SELECT t.* FROM '.str_replace('*PREFIX*', '', $compiled->sql).' ORDER BY t.subject, t.predicate');
		if ($statement === false) {
			$this->fail('the unpivot SQL did not prepare on '.$platform);
		}

		$statement->execute($compiled->bindings);
		$rows = $statement->fetchAll(PDO::FETCH_ASSOC);
		$pdo->exec('DROP TABLE '.$table);

		return $rows;
	}

	private static function schema(): Schema {
		$schema = new Schema();
		$schema->setProperties(['actief' => ['type' => 'boolean'], 'straat' => ['type' => 'string'], 'taxatie' => ['type' => 'integer']]);

		return $schema;
	}

	/**
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function dialects(): array {
		return [
			'PostgreSQL' => ['OR_TEST_PGSQL_DSN', 'postgres', 'BOOLEAN'],
			'MariaDB'    => ['OR_TEST_MARIADB_DSN', 'mysql', 'TINYINT(1)'],
		];
	}

	/**
	 * A boolean property's object reads `true` or `false`, whatever the column stores.
	 *
	 * @param string $variable The environment variable holding the DSN.
	 * @param string $platform The dialect.
	 * @param string $flag     The SQL type of the boolean column.
	 *
	 * @return void
	 */
	#[DataProvider('dialects')]
	public function testABooleanObjectIsTrueOrFalseOnEveryDatabase(string $variable, string $platform, string $flag): void {
		$rows = $this->scanRows($this->connect($variable), $platform, self::schema(), ['actief', 'straat'], $flag);

		$this->assertSame(
			[
				['p1', 'actief', 'true'],
				['p1', 'straat', 'Dorpsstraat'],
				['p2', 'actief', 'false'],
			],
			array_map(static fn (array $row): array => [$row['subject'], $row['predicate'], $row['object']], $rows)
		);
	}

	/**
	 * An empty triple set runs on the dialect, without a syntax error.
	 *
	 * @param string $variable The environment variable holding the DSN.
	 * @param string $platform The dialect.
	 * @param string $flag     The SQL type of the boolean column.
	 *
	 * @return void
	 */
	#[DataProvider('dialects')]
	public function testAScanWithNoReadablePropertyReturnsNoTriplesWithoutASyntaxError(string $variable, string $platform, string $flag): void {
		$this->assertSame([], $this->scanRows($this->connect($variable), $platform, self::schema(), [], $flag));
	}
}//end class
