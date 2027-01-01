<?php

/**
 * PlanComposer join tests: two scans joined, each keeping its own rules, run on SQLite.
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
use OCA\OpenRegister\Db\MagicMapper\Plan\Exists;
use OCA\OpenRegister\Db\MagicMapper\Plan\Join;
use OCA\OpenRegister\Db\MagicMapper\Plan\JoinSides;
use OCA\OpenRegister\Db\MagicMapper\Plan\LeftJoin;
use OCA\OpenRegister\Db\MagicMapper\Plan\Minus;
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
 * Each scan compiles to a derived table that keeps tenant A only, as ScanCompiler does with
 * the organisation boundary. A join must not let a row of tenant B in through either side.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\PlanComposer::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\PlanJoins::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\CompiledScan::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\ColumnRef::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Join::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\JoinSides::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\LeftJoin::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Minus::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Project::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Scan::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\ScanTarget::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ScanTable::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Exists::class)]
class PlanComposerJoinTest extends TestCase {

	/**
	 * The composed plan's rows from zaak and besluit rows of two tenants.
	 *
	 * @param Join|LeftJoin|Minus $join    The plan to project.
	 * @param bool                $besluit Whether to select the besluit title too.
	 *
	 * @return list<list<string|null>> The zaak and besluit titles, sorted.
	 */
	private function rows(Join|LeftJoin|Minus|Exists $join, bool $besluit = true): array {
		$composer  = new PlanComposer(
			compileScan: static fn (Scan $scan): ?CompiledScan => new CompiledScan(
				sql: '(SELECT * FROM "'.$scan->schema.'" WHERE "tenant" = ?) AS "'.$scan->alias.'"',
				bindings: ['A']
			),
			dialect: new ScanTable(name: 'zaak', platform: 'sqlite')
		);
		$columns   = [new ColumnRef('z', 'title')];
		if ($besluit === true) {
			$columns[] = new ColumnRef('b', 'title');
		}

		$statement = $composer->compose(new Project(input: $join, columns: $columns));

		$pdo = new PDO('sqlite::memory:');
		$pdo->exec('CREATE TABLE zaak (id TEXT, title TEXT, tenant TEXT)');
		$pdo->exec('CREATE TABLE besluit (zaak TEXT, title TEXT, tenant TEXT)');
		foreach ([['1', 'z1', 'A'], ['2', 'z2', 'A'], ['3', 'z3', 'B']] as $row) {
			$pdo->prepare('INSERT INTO zaak VALUES (?, ?, ?)')->execute($row);
		}
		foreach ([['1', 'b1', 'A'], ['2', 'b2-secret', 'B'], ['3', 'b3', 'A']] as $row) {
			$pdo->prepare('INSERT INTO besluit VALUES (?, ?, ?)')->execute($row);
		}
		$query = $pdo->prepare($statement->sql);
		$query->execute($statement->bindings);
		$rows = $query->fetchAll(PDO::FETCH_NUM);
		sort($rows);

		return $rows;
	}

	/**
	 * The two sides of a zaak-besluit join on z.id = b.zaak.
	 *
	 * @return array{JoinSides, list<array{ColumnRef, ColumnRef}>} The sides and the pairs.
	 */
	private function sides(): array {
		return [
			new JoinSides(
				left: new Scan(target: new ScanTarget(register: 'zaken', schema: 'zaak'), alias: 'z'),
				right: new Scan(target: new ScanTarget(register: 'zaken', schema: 'besluit'), alias: 'b')
			),
			[[new ColumnRef('z', 'id'), new ColumnRef('b', 'zaak')]],
		];
	}

	/**
	 * An inner join pairs only rows both scans let through.
	 *
	 * @return void
	 */
	public function testAJoinPairsOnlyVisibleRowsOfBothSides(): void {
		[$sides, $pairs] = $this->sides();

		// Neither joins: the besluit of z2 and the zaak z3 belong to tenant B.
		$this->assertSame([['z1', 'b1']], $this->rows(new Join(sides: $sides, pairs: $pairs)));
	}

	/**
	 * A left join keeps the left rows, with nothing for a right row the scan refuses.
	 *
	 * @return void
	 */
	public function testALeftJoinKeepsTheLeftRowWithoutTheRefusedRight(): void {
		[$sides, $pairs] = $this->sides();

		$this->assertSame([['z1', 'b1'], ['z2', null]], $this->rows(new LeftJoin(sides: $sides, pairs: $pairs)));
	}

	/**
	 * Minus removes the zaken with a visible besluit, and a besluit the scan refuses removes nothing.
	 *
	 * @return void
	 */
	public function testMinusRemovesOnlyRowsWithAVisibleMatch(): void {
		[$sides, $pairs] = $this->sides();

		// The besluit of z2 belongs to tenant B, so z2 stays; z1 has a visible besluit and goes.
		$this->assertSame([['z2']], $this->rows(new Minus(sides: $sides, pairs: $pairs), false));
		$this->assertSame([['z1'], ['z2']], $this->rows(new Minus(sides: $sides), false));
	}

	/**
	 * An exists keeps only the left rows with a match the right scan lets through.
	 *
	 * @return void
	 */
	public function testExistsKeepsOnlyRowsWithAVisibleMatch(): void {
		[$sides, $pairs] = $this->sides();

		// The besluit of z2 belongs to tenant B, so only z1 has a match jan may list.
		$this->assertSame([['z1']], $this->rows(new Exists(sides: $sides, pairs: $pairs), false));
	}

	/**
	 * An exists without pairs keeps every left row when the right side yields any row.
	 *
	 * @return void
	 */
	public function testExistsWithoutPairsKeepsEveryRowWhenTheRightYieldsAny(): void {
		[$sides] = $this->sides();

		$this->assertSame([['z1'], ['z2']], $this->rows(new Exists(sides: $sides), false));
	}
}
