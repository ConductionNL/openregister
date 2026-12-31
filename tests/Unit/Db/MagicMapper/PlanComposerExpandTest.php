<?php

/**
 * PlanComposer expand tests: an array column turned into one row per element.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\CompiledScan;
use OCA\OpenRegister\Db\MagicMapper\Plan\ColumnRef;
use OCA\OpenRegister\Db\MagicMapper\Plan\Expand;
use OCA\OpenRegister\Db\MagicMapper\Plan\ExpandElement;
use OCA\OpenRegister\Db\MagicMapper\Plan\ExpandTarget;
use OCA\OpenRegister\Db\MagicMapper\Plan\Filter;
use OCA\OpenRegister\Db\MagicMapper\Plan\InvalidPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\Project;
use OCA\OpenRegister\Db\MagicMapper\Plan\Scan;
use OCA\OpenRegister\Db\MagicMapper\Plan\ScanTarget;
use OCA\OpenRegister\Db\MagicMapper\PlanComposer;
use OCA\OpenRegister\Db\MagicMapper\ScanTable;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The scan keeps tenant A only; an expansion must not bring in an element of a tenant B row.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\PlanExpand::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Expand::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\CompiledScan::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\PlanComposer::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\ColumnRef::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\ExpandElement::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\ExpandTarget::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Filter::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Project::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Scan::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\ScanTarget::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ScanTable::class)]
class PlanComposerExpandTest extends TestCase {

	/**
	 * The composer over tenant-A scans, for one platform.
	 *
	 * @param string $platform The platform short name.
	 *
	 * @return PlanComposer The composer.
	 */
	private function composer(string $platform): PlanComposer {
		return new PlanComposer(
			compileScan: static fn (Scan $scan): ?CompiledScan => new CompiledScan(
				sql: '(SELECT * FROM "'.$scan->schema.'" WHERE "tenant" = ?) AS "'.$scan->alias.'"',
				bindings: ['A']
			),
			dialect: new ScanTable(name: 'zaak', platform: $platform)
		);
	}

	/**
	 * The plan that expands the contacts of each zaak.
	 *
	 * @return Expand The expand.
	 */
	private static function expand(): Expand {
		return new Expand(
			input: new Scan(target: new ScanTarget(register: 'zaken', schema: 'zaak'), alias: 'z'),
			target: new ExpandTarget(column: 'contacten', element: new ExpandElement(variable: 'c'))
		);
	}

	/**
	 * A contact row is one element of the array, with its position.
	 *
	 * @return void
	 */
	public function testEachArrayElementBecomesARowWithItsPosition(): void {
		$plan      = new Project(input: self::expand(), columns: [new ColumnRef('z', 'title'), new ColumnRef('z', 'c_index'), new ColumnRef('z', 'c')]);
		$statement = $this->composer('sqlite')->compose($plan);

		$pdo = new PDO('sqlite::memory:');
		$pdo->exec('CREATE TABLE zaak (title TEXT, contacten TEXT, tenant TEXT)');
		$insert = $pdo->prepare('INSERT INTO zaak VALUES (?, ?, ?)');
		foreach ([
			['z1', '[{"email":"a"},{"email":"b"}]', 'A'],
			['z2', null, 'A'],
			['z3', '{"not":"an array"}', 'A'],
			['z4', '[{"email":"secret"}]', 'B'],
		] as $row) {
			$insert->execute($row);
		}

		$query = $pdo->prepare($statement->sql);
		$query->execute($statement->bindings);
		$rows = $query->fetchAll(PDO::FETCH_NUM);

		$this->assertSame([['z1', 0, '{"email":"a"}'], ['z1', 1, '{"email":"b"}']], $rows);
	}

	/**
	 * A filter above the expansion narrows the element rows by what an element holds.
	 *
	 * @return void
	 */
	public function testAFilterAboveReadsTheElement(): void {
		$plan      = new Project(
			input: new Filter(input: self::expand(), condition: ['z.c' => '{"email":"b"}']),
			columns: [new ColumnRef('z', 'c')]
		);
		$statement = $this->composer('sqlite')->compose($plan);

		$pdo = new PDO('sqlite::memory:');
		$pdo->exec('CREATE TABLE zaak (title TEXT, contacten TEXT, tenant TEXT)');
		$pdo->exec('INSERT INTO zaak VALUES (\'z1\', \'[{"email":"a"},{"email":"b"}]\', \'A\')');
		$query = $pdo->prepare($statement->sql);
		$query->execute($statement->bindings);

		$this->assertSame([['{"email":"b"}']], $query->fetchAll(PDO::FETCH_NUM));
	}

	/**
	 * Each platform expands with its own function and keeps the scan's bindings.
	 *
	 * @return void
	 */
	public function testEachPlatformUsesItsOwnExpansion(): void {
		$expected = [
			'sqlite'   => 'json_each(',
			'mysql'    => 'JSON_TABLE(',
			'postgres' => 'jsonb_array_elements(',
		];
		foreach ($expected as $platform => $function) {
			$statement = $this->composer($platform)->compose(self::expand());

			$this->assertNotNull($statement);
			$this->assertStringContainsString($function, $statement->sql, $platform);
			$this->assertSame(['A'], $statement->bindings, $platform);
		}
	}

	/**
	 * The names of the column and variable must be plain identifiers.
	 *
	 * @return void
	 */
	public function testInjectionShapedNamesAreRefused(): void {
		$scan    = new Scan(target: new ScanTarget(register: 'zaken', schema: 'zaak'), alias: 'z');
		$refused = 0;
		foreach ([['contacten" --', 'c'], ['contacten', 'c" --'], ['', 'c']] as [$column, $variable]) {
			try {
				new Expand(input: $scan, target: new ExpandTarget(column: $column, element: new ExpandElement(variable: $variable)));
			} catch (InvalidPlan) {
				$refused++;
			}
		}

		$this->assertSame(3, $refused);
	}

	/**
	 * The acceptance scenario: a pattern into an array of contacts binds each email and each skolem subject.
	 *
	 * `SELECT ?e WHERE { <iri> ex:contacten ?c . ?c ex:email ?e }` compiles to an expand that reads
	 * `email` inside each element; ?c is the skolem subject built from the element's position.
	 *
	 * @return void
	 */
	public function testAPatternIntoAnArrayOfContactsBindsEachEmailAndSubject(): void {
		$expand    = new Expand(
			input: new Scan(target: new ScanTarget(register: 'zaken', schema: 'zaak'), alias: 'z'),
			target: new ExpandTarget(column: 'contacten', element: new ExpandElement(variable: 'c', fields: ['email']))
		);
		$plan      = new Project(input: $expand, columns: [new ColumnRef('z', 'c_index'), new ColumnRef('z', 'c_email')]);
		$statement = $this->composer('sqlite')->compose($plan);

		$pdo = $this->contacts();
		$query = $pdo->prepare($statement->sql);
		$query->execute($statement->bindings);

		$bound = [];
		foreach ($query->fetchAll(PDO::FETCH_NUM) as [$index, $email]) {
			$bound[] = [$expand->subject('https://example.org/zaken/z1', (int) $index), $email];
		}

		$this->assertSame(
			[
				['https://example.org/zaken/z1#this/contacten/0', 'a'],
				['https://example.org/zaken/z1#this/contacten/1', 'b'],
			],
			$bound
		);
	}

	/**
	 * A filter on a nested field is a plain filter on the field's column.
	 *
	 * @return void
	 */
	public function testAFilterOnANestedFieldKeepsOnlyMatchingElements(): void {
		$expand    = new Expand(
			input: new Scan(target: new ScanTarget(register: 'zaken', schema: 'zaak'), alias: 'z'),
			target: new ExpandTarget(column: 'contacten', element: new ExpandElement(variable: 'c', fields: ['email', 'role']))
		);
		$plan      = new Project(
			input: new Filter(input: $expand, condition: ['z.c_role' => 'owner']),
			columns: [new ColumnRef('z', 'title'), new ColumnRef('z', 'c_email')]
		);
		$statement = $this->composer('sqlite')->compose($plan);

		$query = $this->contacts()->prepare($statement->sql);
		$query->execute($statement->bindings);

		$this->assertSame([['z1', 'b']], $query->fetchAll(PDO::FETCH_NUM));
	}

	/**
	 * Each platform reads a nested field with its own JSON operator.
	 *
	 * @return void
	 */
	public function testEachPlatformReadsANestedFieldWithItsOwnOperator(): void {
		$expected = [
			'sqlite'   => "json_extract(\"expansion_elements\".value, '$.email') AS \"c_email\"",
			'mysql'    => "JSON_UNQUOTE(JSON_EXTRACT(",
			'postgres' => "->> 'email')",
		];
		$expand   = new Expand(
			input: new Scan(target: new ScanTarget(register: 'zaken', schema: 'zaak'), alias: 'z'),
			target: new ExpandTarget(column: 'contacten', element: new ExpandElement(variable: 'c', fields: ['email']))
		);
		foreach ($expected as $platform => $fragment) {
			$statement = $this->composer($platform)->compose($expand);

			$this->assertNotNull($statement);
			$this->assertStringContainsString($fragment, $statement->sql, $platform);
		}
	}

	/**
	 * A field name must be a plain identifier, as it sits inside a JSON path literal.
	 *
	 * @return void
	 */
	public function testAnInjectionShapedFieldIsRefused(): void {
		$this->expectException(InvalidPlan::class);

		new Expand(
			input: new Scan(target: new ScanTarget(register: 'zaken', schema: 'zaak'), alias: 'z'),
			target: new ExpandTarget(column: 'contacten', element: new ExpandElement(variable: 'c', fields: ["email') --"]))
		);
	}

	/**
	 * A zaak table with contacts for tenant A and a secret one for tenant B.
	 *
	 * @return PDO The database.
	 */
	private function contacts(): PDO {
		$pdo = new PDO('sqlite::memory:');
		$pdo->exec('CREATE TABLE zaak (title TEXT, contacten TEXT, tenant TEXT)');
		$insert = $pdo->prepare('INSERT INTO zaak VALUES (?, ?, ?)');
		foreach ([
			['z1', '[{"email":"a","role":"member"},{"email":"b","role":"owner"}]', 'A'],
			['z4', '[{"email":"secret","role":"owner"}]', 'B'],
		] as $row) {
			$insert->execute($row);
		}

		return $pdo;
	}
}
