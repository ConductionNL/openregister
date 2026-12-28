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
use OCA\OpenRegister\Db\MagicMapper\Plan\Filter;
use OCA\OpenRegister\Db\MagicMapper\Plan\InvalidPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\Project;
use OCA\OpenRegister\Db\MagicMapper\Plan\Scan;
use OCA\OpenRegister\Db\MagicMapper\Plan\ScanTarget;
use OCA\OpenRegister\Db\MagicMapper\PlanComposer;
use OCA\OpenRegister\Db\MagicMapper\ScanTable;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * The scan keeps tenant A only; an expansion must not bring in an element of a tenant B row.
 *
 * @covers \OCA\OpenRegister\Db\MagicMapper\PlanExpand
 * @covers \OCA\OpenRegister\Db\MagicMapper\Plan\Expand
 */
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
			column: 'contacten',
			variable: 'c'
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
				new Expand(input: $scan, column: $column, variable: $variable);
			} catch (InvalidPlan) {
				$refused++;
			}
		}

		$this->assertSame(3, $refused);
	}
}
