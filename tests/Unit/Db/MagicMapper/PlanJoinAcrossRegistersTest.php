<?php

/**
 * Tests of a plan that joins on relation columns across registers, run on SQLite.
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
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.3
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumnHealer;
use OCA\OpenRegister\Db\MagicMapper\OrganisationScopeResolverInterface;
use OCA\OpenRegister\Db\MagicMapper\Plan\ColumnRef;
use OCA\OpenRegister\Db\MagicMapper\Plan\Join;
use OCA\OpenRegister\Db\MagicMapper\Plan\JoinSides;
use OCA\OpenRegister\Db\MagicMapper\Plan\LeftJoin;
use OCA\OpenRegister\Db\MagicMapper\Plan\MagicQueryPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\PlanNode;
use OCA\OpenRegister\Db\MagicMapper\Plan\Project;
use OCA\OpenRegister\Db\MagicMapper\Plan\Scan;
use OCA\OpenRegister\Db\MagicMapper\Plan\ScanTarget;
use OCA\OpenRegister\Db\MagicMapper\PlanExecutor;
use OCA\OpenRegister\Db\MagicMapper\ResolvedScan;
use OCA\OpenRegister\Db\MagicMapper\ScanAccess;
use OCA\OpenRegister\Db\MagicMapper\ScanColumns;
use OCA\OpenRegister\Db\MagicMapper\ScanCompiler;
use OCA\OpenRegister\Db\MagicMapper\ScanListLenses;
use OCA\OpenRegister\Db\MagicMapper\ScanRules;
use OCA\OpenRegister\Db\MagicMapper\ScanSubject;
use OCA\OpenRegister\Db\MagicMapper\ScanTable;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Objects of `bag/pand` joined on `heeftAdres` to `bag/adres` and left-joined on `betreftPand` to
 * `vergunningen/vergunning`, for user `jan` of tenant A. Each schema has its own magic table, as in
 * OpenRegister, and every scan carries the organisation boundary, so a relation to a tenant B object
 * joins nothing while the relation column itself still holds its value.
 */
final class PlanJoinAcrossRegistersTest extends TestCase {

	private const METADATA = ['_uuid', '_organisation', '_deleted', '_archived', '_status', '_owner'];

	private const TABLES = [
		'pand'       => ['straat', 'heeft_adres'],
		'adres'      => ['postcode'],
		'vergunning' => ['soort', 'betreft_pand'],
	];

	/**
	 * The SQL statements the executor issued.
	 *
	 * @var list<string>
	 */
	private array $statements = [];

	private static function database(): PDO {
		$pdo = new PDO('sqlite::memory:');
		foreach (self::TABLES as $table => $columns) {
			$definitions = array_map(static fn (string $c): string => $c.' TEXT', [...self::METADATA, ...$columns]);
			$pdo->exec('CREATE TABLE '.$table.'_table ('.implode(', ', $definitions).')');
		}

		$rows = [
			'pand'       => [['p1', 'A', 'Dorpsstraat', 'a1'], ['p2', 'A', 'Kerkweg', 'a-b'], ['p-b', 'B', 'Geheim', 'a1']],
			'adres'      => [['a1', 'A', '1234AB'], ['a-b', 'B', '9999ZZ']],
			'vergunning' => [['v1', 'A', 'bouw', 'p1'], ['v-b', 'B', 'sloop', 'p1']],
		];
		foreach ($rows as $table => $tableRows) {
			foreach ($tableRows as $row) {
				[$uuid, $organisation] = $row;
				$values = [$uuid, $organisation, null, null, null, 'piet', ...array_slice($row, 2)];
				$pdo->prepare('INSERT INTO '.$table.'_table VALUES ('.implode(', ', array_fill(0, count($values), '?')).')')->execute($values);
			}
		}

		return $pdo;
	}

	private function execute(PlanNode $root): array {
		$healer = $this->createMock(MagicMetadataColumnHealer::class);
		$healer->method('missingFor')->willReturn([]);
		$pdo      = self::database();
		$executor = new PlanExecutor(
			resolve: static fn (Scan $scan): ResolvedScan => new ResolvedScan(
				subject: new ScanSubject(
					schema: ReadableScanColumns::schema(...self::TABLES[$scan->schema]),
					table: new ScanTable(name: $scan->schema.'_table', platform: 'sqlite')
				),
				access: new ScanAccess(organisationScope: ['mode' => OrganisationScopeResolverInterface::SCOPE_IN, 'uuids' => ['A']])
			),
			compiler: new ScanCompiler(
				rules: new ScanRules(lenses: new ScanListLenses(healer: $healer, owner: 'jan')),
				columns: new ScanColumns(
					tableColumns: static fn (string $table): array => [...self::METADATA, ...self::TABLES[substr($table, 0, -6)]],
					mayRead: static fn (): bool => true
				)
			),
			dialect: new ScanTable(name: '', platform: 'sqlite'),
			run: function (string $sql, array $bindings) use ($pdo): array {
				$this->statements[] = $sql;
				$statement          = $pdo->prepare(str_replace('*PREFIX*', '', $sql));
				$statement->execute($bindings);

				return $statement->fetchAll(PDO::FETCH_NUM);
			}
		);

		$rows = $executor->execute(new MagicQueryPlan(root: $root));
		sort($rows);

		return $rows;
	}

	private static function scan(string $register, string $schema, string $alias): Scan {
		return new Scan(target: new ScanTarget(register: $register, schema: $schema), alias: $alias);
	}

	public function testAJoinAcrossRegistersIsOneStatementOverRowsJanMayList(): void {
		$pandAdres = new Join(
			sides: new JoinSides(left: self::scan('bag', 'pand', 'p'), right: self::scan('bag', 'adres', 'a')),
			pairs: [[new ColumnRef('p', 'heeft_adres'), new ColumnRef('a', '_uuid')]]
		);
		$plan      = new LeftJoin(
			sides: new JoinSides(left: $pandAdres, right: self::scan('vergunningen', 'vergunning', 'v')),
			pairs: [[new ColumnRef('p', '_uuid'), new ColumnRef('v', 'betreft_pand')]]
		);
		$columns   = [new ColumnRef('p', '_uuid'), new ColumnRef('a', '_uuid'), new ColumnRef('v', '_uuid')];

		$rows = $this->execute(new Project(input: $plan, columns: $columns));

		// The address of p2 and p-b belong to tenant B, and so does the second permit of p1.
		$this->assertSame([['p1', 'a1', 'v1']], $rows);
		$this->assertCount(1, $this->statements);
	}

	public function testARelationToAnotherTenantStaysAValue(): void {
		$joined = new Join(
			sides: new JoinSides(left: self::scan('bag', 'pand', 'p'), right: self::scan('bag', 'adres', 'a')),
			pairs: [[new ColumnRef('p', 'heeft_adres'), new ColumnRef('a', '_uuid')]]
		);

		$followed = $this->execute(new Project(input: $joined, columns: [new ColumnRef('a', 'postcode')]));
		$value    = $this->execute(new Project(input: self::scan('bag', 'pand', 'p'), columns: [new ColumnRef('p', 'heeft_adres')]));

		// Following p2's relation reaches nothing, while the relation itself still names the B address.
		$this->assertSame([['1234AB']], $followed);
		$this->assertSame([['a-b'], ['a1']], $value);
	}
}//end class
