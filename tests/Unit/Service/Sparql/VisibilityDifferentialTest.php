<?php

/**
 * Differential test: SPARQL type patterns and the list endpoint return the same rows per principal.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sparql
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sparql;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\CompiledScan;
use OCA\OpenRegister\Db\MagicMapper\Plan\Scan;
use OCA\OpenRegister\Db\MagicMapper\PlanComposer;
use OCA\OpenRegister\Db\MagicMapper\PredicateMap;
use OCA\OpenRegister\Db\MagicMapper\ScanTable;
use OCA\OpenRegister\Service\Sparql\IriResolver;
use OCA\OpenRegister\Service\Sparql\Parser\QueryParser;
use OCA\OpenRegister\Service\Sparql\Planner\PlannerDataset;
use OCA\OpenRegister\Service\Sparql\Planner\PlannerSchema;
use OCA\OpenRegister\Service\Sparql\Planner\SparqlPlanner;
use OCA\OpenRegister\Service\Sparql\SchemaRef;
use OCP\IURLGenerator;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Scenario "SPARQL and the list endpoint agree" (REQ-SPQ-002, REQ-SAC-001): for every principal
 * and every schema, the subjects of `SELECT ?s WHERE { ?s a <type> }` are the uuids the list
 * endpoint returns. The scans run on SQLite with a per-principal row rule standing in for the
 * engine's `rbacRowPredicateSql`, applied the same way to both sides: the planner adds no access
 * predicate of its own and drops none.
 *
 * @covers \OCA\OpenRegister\Service\Sparql\Planner\SparqlPlanner
 * @covers \OCA\OpenRegister\Service\Sparql\Planner\BgpPlanner
 */
final class VisibilityDifferentialTest extends TestCase {

	private const TABLES = [
		'bag_pand' => ['type' => 'http://ex/Pand', 'columns' => ['http://ex/bouwjaar' => 'bouwjaar']],
		'vergunningen_vergunning' => ['type' => 'http://ex/Vergunning', 'columns' => ['http://ex/betreftPand' => 'betreft_pand']],
	];

	/**
	 * Rows per table: uuid, value, and who may read the row.
	 */
	private const ROWS = [
		'bag_pand' => [['p1', '1900', 'jan,els'], ['p2', '1960', 'els'], ['p3', '1700', 'jan']],
		'vergunningen_vergunning' => [['v1', 'p1', 'jan,els'], ['v2', 'p2', 'jan'], ['v3', 'p3', 'jan,els']],
	];

	/**
	 * An in-memory database with the two tables.
	 *
	 * @return PDO
	 */
	private static function database(): PDO {
		$pdo = new PDO('sqlite::memory:');
		foreach (self::TABLES as $table => $definition) {
			$column = array_values($definition['columns'])[0];
			$pdo->exec('CREATE TABLE '.$table.' (_uuid TEXT, '.$column.' TEXT, readers TEXT)');
			foreach (self::ROWS[$table] as $row) {
				$pdo->prepare('INSERT INTO '.$table.' VALUES (?, ?, ?)')->execute($row);
			}
		}

		return $pdo;
	}//end database()

	/**
	 * The rows a SPARQL query returns for a principal, through the real plan composer.
	 *
	 * @param PDO    $pdo       The database.
	 * @param string $query     The SPARQL text.
	 * @param string $principal The caller.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function sparql(PDO $pdo, string $query, string $principal): array {
		$schemas = [];
		foreach (self::TABLES as $table => $definition) {
			[$register, $schema] = explode('_', $table);
			$schemas[]           = new PlannerSchema(
				table: new SchemaRef(register: $register, schema: $schema),
				predicates: new PredicateMap(typeIri: $definition['type'], columns: $definition['columns'])
			);
		}

		return $this->planAndRun(pdo: $pdo, query: $query, principal: $principal, schemas: $schemas);
	}//end sparql()

	/**
	 * Plan a query over the given schemas and run it through the real plan composer.
	 *
	 * @param PDO                 $pdo       The database.
	 * @param string              $query     The SPARQL text.
	 * @param string              $principal The caller.
	 * @param list<PlannerSchema> $schemas   The dataset; table name is `<register>_<schema>`.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function planAndRun(PDO $pdo, string $query, string $principal, array $schemas): array {
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRouteAbsolute')->willReturn('https://or.example/api/objects/m/m/m');
		$planned  = (new SparqlPlanner(iris: new IriResolver(urlGenerator: $urls)))->plan(
			query: (new QueryParser())->parse(text: 'PREFIX ex: <http://ex/> '.$query),
			dataset: new PlannerDataset(schemas: $schemas)
		);
		$composer = new PlanComposer(
			compileScan: static fn (Scan $scan): ?CompiledScan => new CompiledScan(
				sql: '(SELECT * FROM "'.$scan->register.'_'.$scan->schema.'" WHERE \',\' || "readers" || \',\' LIKE ?) AS "'.$scan->alias.'"',
				bindings: ['%,'.$principal.',%']
			),
			dialect: new ScanTable(name: 'bag_pand', platform: 'sqlite')
		);
		$statement = $composer->compose($planned->plan->root);
		$run       = $pdo->prepare($statement->sql);
		$run->execute($statement->bindings);

		return $run->fetchAll(PDO::FETCH_ASSOC);
	}//end planAndRun()

	/**
	 * The uuids the list endpoint returns for a principal: the same row rule, no planner.
	 *
	 * @param PDO    $pdo       The database.
	 * @param string $table     The table.
	 * @param string $principal The caller.
	 *
	 * @return list<string>
	 */
	private static function listed(PDO $pdo, string $table, string $principal): array {
		$run = $pdo->prepare('SELECT _uuid FROM '.$table." WHERE ',' || readers || ',' LIKE ?");
		$run->execute(['%,'.$principal.',%']);

		return self::sorted(values: $run->fetchAll(PDO::FETCH_COLUMN));
	}//end listed()

	/**
	 * Values sorted, for comparing sets.
	 *
	 * @param list<mixed> $values The values.
	 *
	 * @return list<string>
	 */
	private static function sorted(array $values): array {
		$values = array_map('strval', $values);
		sort($values);

		return $values;
	}//end sorted()

	/**
	 * Every principal, every schema: the SPARQL subjects equal the listed uuids.
	 *
	 * @return void
	 */
	public function testTypePatternsAndTheListEndpointAgreeForEveryPrincipal(): void {
		$pdo = self::database();
		foreach (['jan', 'els', 'anonymous'] as $principal) {
			foreach (self::TABLES as $table => $definition) {
				$rows = $this->sparql(pdo: $pdo, query: 'SELECT ?s WHERE { ?s a <'.$definition['type'].'> }', principal: $principal);
				$this->assertSame(
					self::listed(pdo: $pdo, table: $table, principal: $principal),
					self::sorted(values: array_column($rows, '_uuid')),
					$principal.' on '.$table
				);
			}
		}
	}//end testTypePatternsAndTheListEndpointAgreeForEveryPrincipal()

	/**
	 * A join never reaches a row its principal may not read on either side.
	 *
	 * @return void
	 */
	public function testAJoinOnlyPairsRowsThePrincipalMayRead(): void {
		$pdo   = self::database();
		$query = 'SELECT ?b WHERE { ?v a ex:Vergunning ; ex:betreftPand ?p . ?p a ex:Pand ; ex:bouwjaar ?b }';

		$this->assertSame(['1700', '1900'], self::sorted(values: array_column($this->sparql(pdo: $pdo, query: $query, principal: 'jan'), 'bouwjaar')));
		$this->assertSame(['1900'], self::sorted(values: array_column($this->sparql(pdo: $pdo, query: $query, principal: 'els'), 'bouwjaar')));
	}//end testAJoinOnlyPairsRowsThePrincipalMayRead()

	/**
	 * A bound predicate without a type runs over every schema that maps it, each to its own column
	 * (`naam`, `titel`, `label`); the union's output is named after the first schema's column, and a
	 * FILTER on its variable applies to the whole union. Each side keeps its own row rule.
	 *
	 * @return void
	 */
	public function testABoundPredicateUnionRunsOverEverySchemaThatMapsIt(): void {
		$pdo     = new PDO('sqlite::memory:');
		$schemas = [];
		$tables  = [
			'a_x' => ['naam', ['1', 'n1', 'jan']],
			'b_y' => ['titel', ['2', 'n2', 'jan']],
			'c_z' => ['label', ['3', 'n3', 'els']],
		];
		foreach ($tables as $table => [$column, $row]) {
			$pdo->exec('CREATE TABLE '.$table.' (_uuid TEXT, '.$column.' TEXT, readers TEXT)');
			$pdo->prepare('INSERT INTO '.$table.' VALUES (?, ?, ?)')->execute($row);
			[$register, $schema] = explode('_', $table);
			$schemas[]           = new PlannerSchema(
				table: new SchemaRef(register: $register, schema: $schema),
				predicates: new PredicateMap(typeIri: 'http://ex/'.$schema, columns: ['http://ex/naam' => $column])
			);
		}

		$all  = $this->planAndRun(pdo: $pdo, query: 'SELECT ?s ?n WHERE { ?s ex:naam ?n }', principal: 'jan', schemas: $schemas);
		$some = $this->planAndRun(pdo: $pdo, query: 'SELECT ?s ?n WHERE { ?s ex:naam ?n FILTER(?n != "n2") }', principal: 'jan', schemas: $schemas);

		$this->assertSame(['n1', 'n2'], self::sorted(values: array_column($all, 'naam')));
		$this->assertSame(['1', '2'], self::sorted(values: array_column($all, '_uuid')));
		$this->assertSame(['n1'], self::sorted(values: array_column($some, 'naam')));
	}//end testABoundPredicateUnionRunsOverEverySchemaThatMapsIt()

	/**
	 * A SELECT of only unbound variables returns one solution per matching row.
	 *
	 * @return void
	 */
	public function testSelectingAnUnboundVariableKeepsOneRowPerSolution(): void {
		$rows = $this->sparql(pdo: self::database(), query: 'SELECT ?z WHERE { ?s a ex:Pand }', principal: 'jan');

		$this->assertCount(2, $rows);
	}//end testSelectingAnUnboundVariableKeepsOneRowPerSolution()

	/**
	 * A FILTER comparison runs as a condition on its column.
	 *
	 * @return void
	 */
	public function testAFilterComparisonRunsOnItsColumn(): void {
		$pdo  = self::database();
		$rows = $this->sparql(pdo: $pdo, query: 'SELECT ?s WHERE { ?s a ex:Pand ; ex:bouwjaar ?b FILTER(?b < 1950) }', principal: 'els');

		$this->assertSame(['p1'], self::sorted(values: array_column($rows, '_uuid')));
	}//end testAFilterComparisonRunsOnItsColumn()
	/**
	 * A union over schemas that map one predicate to different columns returns each side's own
	 * values under the first side's column name, and a FILTER on the variable reads each side's
	 * own column.
	 *
	 * @return void
	 */
	public function testAUnionOverDifferentColumnsReturnsEverySidesValues(): void {
		$pdo     = new PDO('sqlite::memory:');
		$schemas = [];
		foreach (['a_x' => ['naam', ['1', 'n1', 'jan']], 'b_y' => ['volledige_naam', ['2', 'n2', 'jan']]] as $table => [$column, $row]) {
			$pdo->exec('CREATE TABLE '.$table.' (_uuid TEXT, '.$column.' TEXT, readers TEXT)');
			$pdo->prepare('INSERT INTO '.$table.' VALUES (?, ?, ?)')->execute($row);
			[$register, $schema] = explode('_', $table);
			$schemas[]           = new PlannerSchema(
				table: new SchemaRef(register: $register, schema: $schema),
				predicates: new PredicateMap(typeIri: 'http://ex/'.$schema, columns: ['http://ex/naam' => $column])
			);
		}

		$all  = $this->planAndRun(pdo: $pdo, query: 'SELECT ?s ?n WHERE { ?s ex:naam ?n }', principal: 'jan', schemas: $schemas);
		$some = $this->planAndRun(pdo: $pdo, query: 'SELECT ?s ?n WHERE { ?s ex:naam ?n FILTER(?n != "n1") }', principal: 'jan', schemas: $schemas);

		$this->assertSame(['n1', 'n2'], self::sorted(values: array_column($all, 'naam')));
		$this->assertSame(['n2'], self::sorted(values: array_column($some, 'naam')));
	}//end testAUnionOverDifferentColumnsReturnsEverySidesValues()

	/**
	 * Selecting only a variable the pattern does not bind runs, one row per visible match, and
	 * DISTINCT leaves one.
	 *
	 * @return void
	 */
	public function testSelectingOnlyUnboundVariablesRunsOneRowPerMatch(): void {
		$pdo      = self::database();
		$rows     = $this->sparql(pdo: $pdo, query: 'SELECT ?z WHERE { ?s a ex:Pand }', principal: 'els');
		$distinct = $this->sparql(pdo: $pdo, query: 'SELECT DISTINCT ?z WHERE { ?s a ex:Pand }', principal: 'els');

		$this->assertCount(count(self::listed(pdo: $pdo, table: 'bag_pand', principal: 'els')), $rows);
		$this->assertCount(1, $distinct);
	}//end testSelectingOnlyUnboundVariablesRunsOneRowPerMatch()
}//end class
