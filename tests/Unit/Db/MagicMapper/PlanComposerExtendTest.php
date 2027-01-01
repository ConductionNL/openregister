<?php

/**
 * PlanComposer extend tests: a computed column over a scan, run on SQLite.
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
use OCA\OpenRegister\Db\MagicMapper\Plan\Binding;
use OCA\OpenRegister\Db\MagicMapper\Plan\ColumnRef;
use OCA\OpenRegister\Db\MagicMapper\Plan\Extend;
use OCA\OpenRegister\Db\MagicMapper\Plan\Filter;
use OCA\OpenRegister\Db\MagicMapper\Plan\InvalidPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\PlanNode;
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
 * The scan compiles to a derived table that keeps tenant A only, as ScanCompiler does with the
 * organisation boundary. A computed column must not bring in a row of tenant B.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\PlanComposer::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\PlanExtend::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\PlanUnion::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\CompiledScan::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Binding::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\ColumnRef::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Extend::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Filter::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Project::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Scan::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\ScanTarget::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ScanTable::class)]
class PlanComposerExtendTest extends TestCase {

	/**
	 * The composer over tenant-A scans.
	 *
	 * @return PlanComposer The composer.
	 */
	private function composer(): PlanComposer {
		return new PlanComposer(
			compileScan: static fn (Scan $scan): ?CompiledScan => new CompiledScan(
				sql: '(SELECT * FROM "'.$scan->schema.'" WHERE "tenant" = ?) AS "'.$scan->alias.'"',
				bindings: ['A']
			),
			dialect: new ScanTable(name: 'zaak', platform: 'sqlite')
		);
	}

	/**
	 * The rows of a composed plan over zaak rows of two tenants.
	 *
	 * @param PlanNode $plan The plan.
	 *
	 * @return list<list<string|null>> The rows, sorted.
	 */
	private function rows(PlanNode $plan): array {
		$statement = $this->composer()->compose($plan);

		$pdo = new PDO('sqlite::memory:');
		$pdo->exec('CREATE TABLE zaak (id TEXT, title TEXT, nickname TEXT, tenant TEXT)');
		foreach ([['1', 'z1', 'een', 'A'], ['2', 'z2', null, 'A'], ['3', 'z3-secret', 'drie', 'B']] as $row) {
			$pdo->prepare('INSERT INTO zaak VALUES (?, ?, ?, ?)')->execute($row);
		}
		$query = $pdo->prepare($statement->sql);
		$query->execute($statement->bindings);
		$rows = $query->fetchAll(PDO::FETCH_NUM);
		sort($rows);

		return $rows;
	}

	/**
	 * A computed column over the zaak scan.
	 *
	 * @param array<string, mixed> $expression The expression.
	 *
	 * @return Extend The extend.
	 */
	private static function extend(array $expression): Extend {
		return new Extend(
			input: new Scan(target: new ScanTarget(register: 'zaken', schema: 'zaak'), alias: 'z'),
			binding: new Binding(variable: 'label', expression: $expression)
		);
	}

	/**
	 * A coalesce of a column and a bound fallback names every visible row, and only those.
	 *
	 * @return void
	 */
	public function testACoalescedColumnCoversOnlyVisibleRows(): void {
		$extend = self::extend(['coalesce' => [['column' => 'z.nickname'], ['value' => 'naamloos']]]);
		$plan   = new Project(input: $extend, columns: [new ColumnRef('z', 'title'), new ColumnRef('z', 'label')]);

		$this->assertSame([['z1', 'een'], ['z2', 'naamloos']], $this->rows($plan));
	}

	/**
	 * A filter above an extend reads the computed column.
	 *
	 * @return void
	 */
	public function testAFilterAboveReadsTheComputedColumn(): void {
		$extend = self::extend(['coalesce' => [['column' => 'z.nickname'], ['value' => 'naamloos']]]);
		$plan   = new Project(
			input: new Filter(input: $extend, condition: ['z.label' => 'naamloos']),
			columns: [new ColumnRef('z', 'title')]
		);

		$this->assertSame([['z2']], $this->rows($plan));
	}

	/**
	 * An injection-shaped value stays bound.
	 *
	 * @return void
	 */
	public function testAValueStaysBound(): void {
		$plan = new Project(input: self::extend(['value' => "'; DROP TABLE zaak; --"]), columns: [new ColumnRef('z', 'label')]);

		$this->assertSame([["'; DROP TABLE zaak; --"], ["'; DROP TABLE zaak; --"]], $this->rows($plan));
	}

	/**
	 * Injection-shaped identifiers and unknown or malformed expressions are refused.
	 *
	 * @return void
	 */
	public function testMalformedExtendsAreRefused(): void {
		$refused = 0;
		$plans   = [
			self::extend(['column' => 'z.title" --']),
			self::extend(['column' => 'title']),
			self::extend(['value' => ['nested']]),
			self::extend(['coalesce' => []]),
			self::extend(['column' => 'z.title', 'value' => 1]),
			new Extend(
				input: new Scan(target: new ScanTarget(register: 'zaken', schema: 'zaak'), alias: 'z'),
				binding: new Binding(variable: 'x" --', expression: ['value' => 1])
			),
		];
		foreach ($plans as $plan) {
			try {
				$this->composer()->compose($plan);
			} catch (InvalidPlan) {
				$refused++;
			}
		}

		$this->assertSame(count($plans), $refused);
	}
}
