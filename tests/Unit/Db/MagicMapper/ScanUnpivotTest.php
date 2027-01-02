<?php

/**
 * Tests of the unpivot scan: the properties the caller may read as triples, run on SQLite.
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

use OCA\OpenRegister\Db\MagicMapper\CompiledScan;
use OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumnHealer;
use OCA\OpenRegister\Db\MagicMapper\Plan\InvalidPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\QueryTooComplex;
use OCA\OpenRegister\Db\MagicMapper\Plan\Scan;
use OCA\OpenRegister\Db\MagicMapper\Plan\ScanMode;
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
use PHPUnit\Framework\TestCase;

/**
 * An unpivot scan yields one (subject, predicate, object, datatype, lang) row per non-null
 * property the caller may read, keeps the scan's row rules, and fails past the column cap.
 */
final class ScanUnpivotTest extends TestCase {

	private const METADATA = ['_uuid', '_organisation', '_deleted', '_archived', '_status', '_owner'];

	private static function schema(array $properties): Schema {
		$schema = new Schema();
		$schema->setProperties($properties);

		return $schema;
	}

	private static function pand(): Schema {
		return self::schema(['bouwjaar' => ['type' => 'integer'], 'straat' => ['type' => 'string'], 'taxatie' => ['type' => 'number']]);
	}

	private static function columns(array $properties, string $hidden): ScanColumns {
		return new ScanColumns(
			tableColumns: static fn (string $table): array => [...self::METADATA, ...$properties],
			mayRead: static fn (Schema $schema, string $property): bool => $property !== $hidden
		);
	}

	private function compiler(ScanColumns $columns, int $cap = ScanUnpivot::COLUMN_CAP): ScanCompiler {
		$healer = $this->createMock(MagicMetadataColumnHealer::class);
		$healer->method('missingFor')->willReturn([]);

		return new ScanCompiler(
			rules: new ScanRules(lenses: new ScanListLenses(healer: $healer, owner: 'jan')),
			columns: $columns,
			unpivot: new ScanUnpivot(columns: $columns, dialect: new ScanTable(name: '', platform: 'sqlite'), cap: $cap)
		);
	}

	private static function resolved(Schema $schema, string $table): ResolvedScan {
		return new ResolvedScan(
			subject: new ScanSubject(schema: $schema, table: new ScanTable(name: $table, platform: 'sqlite')),
			access: new ScanAccess(organisationScope: ['mode' => 'all', 'uuids' => []])
		);
	}

	private static function unpivot(string $alias = 't'): Scan {
		return Scan::unpivot(target: new ScanTarget(register: 'bag', schema: 'pand'), alias: $alias);
	}

	/**
	 * Run the compiled scan over a SQLite table and return its rows.
	 *
	 * @param CompiledScan             $compiled The compiled scan, aliased `t`.
	 * @param string                   $table    The table name.
	 * @param list<string>             $columns  The property columns of the table.
	 * @param list<array<int, mixed>>  $rows     The rows, metadata columns first.
	 * @param string                   $select   The select list over `t`, optionally followed by ` ORDER BY ...`.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function query(CompiledScan $compiled, string $table, array $columns, array $rows, string $select): array {
		$pdo = new PDO('sqlite::memory:');
		$pdo->exec('CREATE TABLE '.$table.' ('.implode(', ', array_map(static fn (string $c): string => $c.' TEXT', [...self::METADATA, ...$columns])).')');
		$insert = $pdo->prepare('INSERT INTO '.$table.' VALUES ('.implode(', ', array_fill(0, count(self::METADATA) + count($columns), '?')).')');
		foreach ($rows as $row) {
			$insert->execute($row);
		}

		[$list, $order] = array_pad(explode(' ORDER BY ', $select, 2), 2, null);
		$sql            = 'SELECT '.$list.' FROM '.str_replace('*PREFIX*', '', $compiled->sql);
		if ($order !== null) {
			$sql .= ' ORDER BY '.$order;
		}

		$statement = $pdo->prepare($sql);
		$statement->execute($compiled->bindings);

		return $statement->fetchAll(PDO::FETCH_ASSOC);
	}

	private static function pandRows(): array {
		return [
			['p1', 'A', null, null, null, 'piet', '1932', 'Dorpsstraat', '250000'],
			['p2', 'A', null, null, null, 'piet', null, 'Kerkweg', '310000'],
			['p-deleted', 'A', '{"at":"2026"}', null, null, 'piet', '1990', 'Weg', '1'],
		];
	}

	public function testUnboundPredicateBindsOnlyTheVisibleProperties(): void {
		$compiled = $this->compiler(columns: self::columns(['bouwjaar', 'straat', 'taxatie'], hidden: 'taxatie'))
			->compile(scan: self::unpivot(), resolved: self::resolved(self::pand(), 'pand_table'));

		$rows = self::query($compiled, 'pand_table', ['bouwjaar', 'straat', 'taxatie'], self::pandRows(), 'DISTINCT t.predicate ORDER BY t.predicate');

		$this->assertSame(['bouwjaar', 'straat'], array_column($rows, 'predicate'));
	}

	public function testPredicateEnumerationOmitsTheHiddenSalary(): void {
		$schema   = self::schema(['naam' => ['type' => 'string'], 'salaris' => ['type' => 'number']]);
		$compiled = $this->compiler(columns: self::columns(['naam', 'salaris'], hidden: 'salaris'))
			->compile(scan: self::unpivot(), resolved: self::resolved($schema, 'medewerker_table'));

		$jan  = [['m1', 'A', null, null, null, 'jan', 'Jan', '5000']];
		$rows = self::query($compiled, 'medewerker_table', ['naam', 'salaris'], $jan, 'DISTINCT t.predicate');

		$this->assertSame(['naam'], array_column($rows, 'predicate'));
	}

	public function testEachTripleCarriesSubjectObjectAndDatatypeAndANullValueYieldsNone(): void {
		$compiled = $this->compiler(columns: self::columns(['bouwjaar', 'straat', 'taxatie'], hidden: 'taxatie'))
			->compile(scan: self::unpivot(), resolved: self::resolved(self::pand(), 'pand_table'));

		$rows = self::query($compiled, 'pand_table', ['bouwjaar', 'straat', 'taxatie'], self::pandRows(), 't.* ORDER BY t.subject, t.predicate');

		$xsd = 'http://www.w3.org/2001/XMLSchema#';
		$this->assertSame(
			[
				['subject' => 'p1', 'predicate' => 'bouwjaar', 'object' => '1932', 'datatype' => $xsd.'integer', 'lang' => null],
				['subject' => 'p1', 'predicate' => 'straat', 'object' => 'Dorpsstraat', 'datatype' => $xsd.'string', 'lang' => null],
				['subject' => 'p2', 'predicate' => 'straat', 'object' => 'Kerkweg', 'datatype' => $xsd.'string', 'lang' => null],
			],
			$rows
		);
	}

	public function testAPropertyWhoseTypeIsAListGetsNoDatatypeInsteadOfFailing(): void {
		$schema   = self::schema(['bouwjaar' => ['type' => 'integer'], 'straat' => ['type' => ['string', 'null']], 'taxatie' => ['type' => 'number']]);
		$compiled = $this->compiler(columns: self::columns(['bouwjaar', 'straat', 'taxatie'], hidden: 'taxatie'))
			->compile(scan: self::unpivot(), resolved: self::resolved($schema, 'pand_table'));

		$rows = self::query($compiled, 'pand_table', ['bouwjaar', 'straat', 'taxatie'], self::pandRows(), "t.* ORDER BY t.subject, t.predicate");
		$street = array_values(array_filter($rows, static fn (array $row): bool => $row['predicate'] === 'straat'));

		$this->assertSame('Dorpsstraat', $street[0]['object']);
		$this->assertNull($street[0]['datatype']);
	}

	public function testAScanWithNoReadablePropertyYieldsNoTriples(): void {
		$schema   = self::schema(['taxatie' => ['type' => 'number']]);
		$compiled = $this->compiler(columns: self::columns(['taxatie'], hidden: 'taxatie'))
			->compile(scan: self::unpivot(), resolved: self::resolved($schema, 'pand_table'));

		$this->assertSame([], self::query($compiled, 'pand_table', ['taxatie'], [['p1', 'A', null, null, null, 'piet', '1']], 't.*'));
	}

	public function testABooleanObjectIsTrueOrFalseNotAnInteger(): void {
		$schema   = self::schema(['actief' => ['type' => 'boolean']]);
		$compiled = $this->compiler(columns: self::columns(['actief'], hidden: 'none'))
			->compile(scan: self::unpivot(), resolved: self::resolved($schema, 'pand_table'));

		$rows = self::query($compiled, 'pand_table', ['actief'], [['p1', 'A', null, null, null, 'piet', '1'], ['p2', 'A', null, null, null, 'piet', '0']], 't.* ORDER BY t.subject');

		$this->assertSame(['true', 'false'], array_column($rows, 'object'));
		$this->assertSame('http://www.w3.org/2001/XMLSchema#boolean', $rows[0]['datatype']);
	}

	public function testTwoPropertiesSharingAColumnGiveEachTripleOnce(): void {
		$schema   = self::schema(['straat' => ['type' => 'string'], 'Straat' => ['type' => 'string']]);
		$compiled = $this->compiler(columns: self::columns(['straat'], hidden: 'none'))
			->compile(scan: self::unpivot(), resolved: self::resolved($schema, 'pand_table'));

		$rows = self::query($compiled, 'pand_table', ['straat'], [['p1', 'A', null, null, null, 'piet', 'Dorpsstraat']], 't.*');

		$this->assertCount(1, $rows);
	}

	public function testTheEmptyTripleSetHasAFromClauseEveryDialectAccepts(): void {
		$schema   = self::schema(['taxatie' => ['type' => 'number']]);
		$compiled = $this->compiler(columns: self::columns(['taxatie'], hidden: 'taxatie'))
			->compile(scan: self::unpivot(), resolved: self::resolved($schema, 'pand_table'));

		$this->assertStringContainsString(' FROM (SELECT 1 AS ', $compiled->sql);
	}

	public function testThePropertyNameIsBoundNotWrittenIntoTheSql(): void {
		$compiled = $this->compiler(columns: self::columns(['bouwjaar', 'straat', 'taxatie'], hidden: 'taxatie'))
			->compile(scan: self::unpivot(), resolved: self::resolved(self::pand(), 'pand_table'));

		$this->assertStringNotContainsString("'bouwjaar'", $compiled->sql);
		$this->assertSame(1, substr_count($compiled->sql, ' UNION ALL '));
		$this->assertContains('bouwjaar', $compiled->bindings);
	}

	public function testTheCapAllowsExactlyItsNumberOfColumns(): void {
		$compiled = $this->compiler(columns: self::columns(['bouwjaar', 'straat', 'taxatie'], hidden: 'taxatie'), cap: 2)
			->compile(scan: self::unpivot(), resolved: self::resolved(self::pand(), 'pand_table'));

		$this->assertNotNull($compiled);
	}

	public function testMoreColumnsThanTheCapFailWithQueryTooComplex(): void {
		$properties = array_map(static fn (int $i): string => 'p'.$i, range(1, ScanUnpivot::COLUMN_CAP + 1));
		$schema     = self::schema(array_fill_keys($properties, ['type' => 'string']));

		$this->expectException(QueryTooComplex::class);
		$this->expectExceptionMessageMatches('/^query_too_complex: /');
		$this->compiler(columns: self::columns($properties, hidden: ''))
			->compile(scan: self::unpivot(), resolved: self::resolved($schema, 'wide_table'));
	}

	public function testTheCapCountsEveryUnpivotScanOfThePlan(): void {
		$compiler = $this->compiler(columns: self::columns(['bouwjaar', 'straat', 'taxatie'], hidden: 'taxatie'), cap: 3);
		$compiler->compile(scan: self::unpivot(alias: 'a'), resolved: self::resolved(self::pand(), 'pand_table'));

		$this->expectException(QueryTooComplex::class);
		$compiler->compile(scan: self::unpivot(alias: 'b'), resolved: self::resolved(self::pand(), 'pand_table'));
	}

	public function testAnUnpivotScanSaysSoAndAPlainScanReadsRows(): void {
		$this->assertSame(ScanMode::UNPIVOT, self::unpivot()->mode());
		$this->assertSame(ScanMode::ROWS, (new Scan(target: new ScanTarget(register: 'bag', schema: 'pand'), alias: 't'))->mode());
	}

	public function testACompilerWithoutAnUnpivotRefusesAnUnpivotScan(): void {
		$healer   = $this->createMock(MagicMetadataColumnHealer::class);
		$compiler = new ScanCompiler(
			rules: new ScanRules(lenses: new ScanListLenses(healer: $healer, owner: null)),
			columns: self::columns(['bouwjaar'], hidden: '')
		);

		$this->expectException(InvalidPlan::class);
		$compiler->compile(scan: self::unpivot(), resolved: self::resolved(self::pand(), 'pand_table'));
	}

	public function testVisiblePropertiesNamesOnlyReadablePropertiesWithAColumn(): void {
		$schema  = self::schema(['bouwjaar' => [], 'straat' => [], 'taxatie' => [], 'geenKolom' => []]);
		$subject = new ScanSubject(schema: $schema, table: new ScanTable(name: 'pand_table', platform: 'sqlite'));

		$this->assertSame(
			['bouwjaar' => 'bouwjaar', 'straat' => 'straat'],
			self::columns(['bouwjaar', 'straat', 'taxatie'], hidden: 'taxatie')->visibleProperties(subject: $subject)
		);
	}
}//end class
