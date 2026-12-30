<?php

/**
 * PlanExecutor tests: a plan resolved, compiled with the scan rules and run on SQLite.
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

use OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumnHealer;
use OCA\OpenRegister\Db\MagicMapper\OrganisationScopeResolverInterface;
use OCA\OpenRegister\Db\MagicMapper\Plan\ColumnRef;
use OCA\OpenRegister\Db\MagicMapper\Plan\MagicQueryPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\Project;
use OCA\OpenRegister\Db\MagicMapper\Plan\Scan;
use OCA\OpenRegister\Db\MagicMapper\Plan\ScanTarget;
use OCA\OpenRegister\Db\MagicMapper\Plan\Sort;
use OCA\OpenRegister\Db\MagicMapper\PlanExecutor;
use OCA\OpenRegister\Db\MagicMapper\ResolvedScan;
use OCA\OpenRegister\Db\MagicMapper\ScanAccess;
use OCA\OpenRegister\Db\MagicMapper\ScanCompiler;
use OCA\OpenRegister\Db\MagicMapper\ScanListLenses;
use OCA\OpenRegister\Db\MagicMapper\ScanRules;
use OCA\OpenRegister\Db\MagicMapper\ScanSubject;
use OCA\OpenRegister\Db\MagicMapper\ScanTable;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Story scenario "Other tenant's objects are absent", on a one-scan plan: jan of tenant A
 * selects every zaak and gets only tenant A's live objects and his own draft.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\PlanExecutor::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\ColumnRef::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\MagicQueryPlan::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Project::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Scan::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\ScanTarget::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Sort::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ResolvedScan::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ScanAccess::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ScanCompiler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ScanListLenses::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ScanRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ScanSubject::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ScanTable::class)]
final class PlanExecutorTest extends TestCase {

	/**
	 * The statements the executor ran.
	 *
	 * @var list<string>
	 */
	private array $ran = [];

	/**
	 * An executor for jan of tenant A over a SQLite zaak table of two tenants.
	 *
	 * @param bool $resolvable Whether the scan resolves.
	 *
	 * @return PlanExecutor The executor.
	 */
	private function executor(bool $resolvable = true): PlanExecutor {
		$healer = $this->createMock(MagicMetadataColumnHealer::class);
		$healer->method('missingFor')->willReturn([]);
		$table = new ScanTable(name: 'zaak_table', platform: 'sqlite');

		$pdo = new PDO('sqlite::memory:');
		$pdo->exec('CREATE TABLE zaak_table (id TEXT, _organisation TEXT, _deleted TEXT, _archived TEXT, _status TEXT, _owner TEXT)');
		$rows   = [
			['a1', 'A', null, null, null, 'piet'], ['b1', 'B', null, null, null, 'piet'],
			['a-deleted', 'A', '{"at":"2026"}', null, null, 'piet'], ['a-draft-jan', 'A', null, null, 'draft', 'jan'],
			['a-draft-piet', 'A', null, null, 'draft', 'piet'], ['b-draft-jan', 'B', null, null, 'draft', 'jan'],
		];
		$insert = $pdo->prepare('INSERT INTO zaak_table VALUES (?, ?, ?, ?, ?, ?)');
		foreach ($rows as $row) {
			$insert->execute($row);
		}

		return new PlanExecutor(
			resolve: static fn (Scan $scan): ?ResolvedScan => match ($resolvable) {
				true => new ResolvedScan(
					subject: new ScanSubject(schema: ReadableScanColumns::schema('id'), table: $table),
					access: new ScanAccess(organisationScope: ['mode' => OrganisationScopeResolverInterface::SCOPE_IN, 'uuids' => ['A']])
				),
				false => null,
			},
			compiler: new ScanCompiler(
				rules: new ScanRules(lenses: new ScanListLenses(healer: $healer, owner: 'jan')),
				columns: ReadableScanColumns::of(['id', '_organisation', '_deleted', '_archived', '_status', '_owner'])
			),
			dialect: $table,
			run: function (string $sql, array $bindings) use ($pdo): array {
				$this->ran[] = $sql;
				$statement   = $pdo->prepare(str_replace('*PREFIX*', '', $sql));
				$statement->execute($bindings);

				return $statement->fetchAll(PDO::FETCH_ASSOC);
			}
		);
	}

	/**
	 * Every zaak, sorted by id, as one plan.
	 *
	 * @return MagicQueryPlan The plan.
	 */
	private static function everyZaak(): MagicQueryPlan {
		$scan = new Scan(target: new ScanTarget(register: 'zaken', schema: 'zaak'), alias: 's');

		return new MagicQueryPlan(
			new Project(
				input: new Sort(input: $scan, keys: [[new ColumnRef('s', 'id'), false]]),
				columns: [new ColumnRef('s', 'id'), new ColumnRef('s', '_organisation')]
			)
		);
	}

	/**
	 * Jan of tenant A sees only tenant A's live objects and his own draft, in one statement.
	 *
	 * @return void
	 */
	public function testJanOfTenantASeesOnlyTenantARows(): void {
		$rows = $this->executor()->execute(self::everyZaak());

		$this->assertSame([['id' => 'a-draft-jan', '_organisation' => 'A'], ['id' => 'a1', '_organisation' => 'A']], $rows);
		$this->assertCount(1, $this->ran);
	}

	/**
	 * A scan that cannot be resolved leaves the plan unrun, for the caller to fall back.
	 *
	 * @return void
	 */
	public function testAnUnresolvableScanRunsNothing(): void {
		$this->assertNull($this->executor(resolvable: false)->execute(self::everyZaak()));
		$this->assertSame([], $this->ran);
	}
}
