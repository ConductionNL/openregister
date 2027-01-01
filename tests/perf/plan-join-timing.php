<?php

/**
 * Timing harness for query-plan joins on a 1M-object fixture (sparql-endpoint task C.4).
 *
 * Seeds one magic-shaped table with N objects, half of tenant A and half of tenant B, each pointing at
 * another object through the relation column `next`. It then times plans of 1 to P scans joined in a
 * chain on that relation, as user `jan` of tenant A, through the real PlanExecutor, and prints the
 * median and p95 per pattern count. It also times the three-scan lookup the design measures against
 * (one object, its relation, and a left-joined object pointing back).
 *
 * Usage:
 *   php tests/perf/plan-join-timing.php --dsn='pgsql:host=127.0.0.1;port=5433;dbname=plan;user=postgres'
 *   php tests/perf/plan-join-timing.php --dsn='mysql:host=127.0.0.1;port=3307;dbname=plan;user=root'
 * The mysql: seed uses MariaDB's sequence engine (seq_0_to_N), so it runs on MariaDB, not on plain MySQL.
 * Options: --objects=1000000 --runs=20 --patterns=1,2,4,6,8,12,16,24,32 --no-seed
 *
 * Point it at a throwaway database: it drops and recreates the table plan_object.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Perf
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.4
 */

declare(strict_types=1);

// phpcs:disable -- a command-line measurement script, not app code.

use OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumnHealer;
use OCA\OpenRegister\Db\MagicMapper\OrganisationScopeResolverInterface;
use OCA\OpenRegister\Db\MagicMapper\Plan\ColumnRef;
use OCA\OpenRegister\Db\MagicMapper\Plan\Filter;
use OCA\OpenRegister\Db\MagicMapper\Plan\Join;
use OCA\OpenRegister\Db\MagicMapper\Plan\JoinSides;
use OCA\OpenRegister\Db\MagicMapper\Plan\LeftJoin;
use OCA\OpenRegister\Db\MagicMapper\Plan\MagicQueryPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\PlanNode;
use OCA\OpenRegister\Db\MagicMapper\Plan\Project;
use OCA\OpenRegister\Db\MagicMapper\Plan\Scan;
use OCA\OpenRegister\Db\MagicMapper\Plan\ScanTarget;
use OCA\OpenRegister\Db\MagicMapper\Plan\Slice;
use OCA\OpenRegister\Db\MagicMapper\Plan\SliceBounds;
use OCA\OpenRegister\Db\MagicMapper\PlanExecutor;
use OCA\OpenRegister\Db\MagicMapper\ResolvedScan;
use OCA\OpenRegister\Db\MagicMapper\ScanAccess;
use OCA\OpenRegister\Db\MagicMapper\ScanColumns;
use OCA\OpenRegister\Db\MagicMapper\ScanCompiler;
use OCA\OpenRegister\Db\MagicMapper\ScanListLenses;
use OCA\OpenRegister\Db\MagicMapper\ScanRules;
use OCA\OpenRegister\Db\MagicMapper\ScanSubject;
use OCA\OpenRegister\Db\MagicMapper\ScanTable;
use OCA\OpenRegister\Tests\Unit\Db\MagicMapper\ReadableScanColumns;

// The unit-test bootstrap provides the OCP classes the plan code needs, without a Nextcloud server.
require __DIR__.'/../bootstrap.php';

const METADATA = ['_uuid', '_organisation', '_deleted', '_archived', '_status', '_owner'];
const COLUMNS  = ['next', 'soort'];

$options  = getopt('', ['dsn:', 'objects::', 'runs::', 'patterns::', 'no-seed']);
if (isset($options['dsn']) === false) {
	fwrite(STDERR, "--dsn is required\n");
	exit(2);
}

$dsn      = $options['dsn'];
$objects  = (int) ($options['objects'] ?? 1000000);
$runs     = (int) ($options['runs'] ?? 20);
$patterns = array_map('intval', explode(',', (string) ($options['patterns'] ?? '1,2,4,6,8,12,16,24,32')));

$pdo      = new PDO($dsn, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$platform = match ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) {
	'pgsql' => 'postgres',
	'mysql' => 'mysql',
	default => 'sqlite',
};

/**
 * The fixture: object i points at object (i * 7919 + 2) mod N, so chains never stay inside a page,
 * every even object belongs to tenant B, and with N even a relation stays inside its tenant.
 */
function seed(PDO $pdo, string $platform, int $objects): void {
	$pdo->exec('DROP TABLE IF EXISTS plan_object');
	if ($platform === 'postgres') {
		$pdo->exec('CREATE TABLE plan_object (_uuid TEXT, _organisation TEXT, _deleted JSONB, _archived JSONB, _status TEXT, _owner TEXT, next TEXT, soort TEXT)');
		$pdo->exec("INSERT INTO plan_object (_uuid, _organisation, _owner, next, soort)
			SELECT 'o'||i, CASE WHEN i % 2 = 0 THEN 'B' ELSE 'A' END, 'piet', 'o'||((i::bigint * 7919 + 2) % $objects), 'soort'||(i % 50)
			FROM generate_series(0, $objects - 1) AS i");
	} else {
		$pdo->exec('CREATE TABLE plan_object (_uuid VARCHAR(64), _organisation VARCHAR(64), _deleted TEXT, _archived TEXT, _status VARCHAR(64), _owner VARCHAR(64), next VARCHAR(64), soort VARCHAR(64))');
		$pdo->exec("INSERT INTO plan_object (_uuid, _organisation, _owner, next, soort)
			SELECT CONCAT('o', seq), IF(seq % 2 = 0, 'B', 'A'), 'piet', CONCAT('o', (seq * 7919 + 2) % $objects), CONCAT('soort', seq % 50)
			FROM seq_0_to_".($objects - 1));
	}

	// The magic tables index the uuid, the organisation and relation columns.
	$pdo->exec('CREATE UNIQUE INDEX plan_object_uuid ON plan_object (_uuid)');
	$pdo->exec('CREATE INDEX plan_object_org ON plan_object (_organisation)');
	$pdo->exec('CREATE INDEX plan_object_next ON plan_object (next)');
	// ANALYZE TABLE answers a result set on MySQL, so it is read before the next statement.
	$pdo->query($platform === 'postgres' ? 'ANALYZE plan_object' : 'ANALYZE TABLE plan_object')->fetchAll();
}

function executor(PDO $pdo, string $platform): PlanExecutor {
	$healer = new class extends MagicMetadataColumnHealer {
		public function __construct() {
		}

		public function missingFor(string $tableName): array {
			return [];
		}
	};

	return new PlanExecutor(
		resolve: static fn (Scan $scan): ResolvedScan => new ResolvedScan(
			subject: new ScanSubject(schema: ReadableScanColumns::schema(...COLUMNS), table: new ScanTable(name: 'plan_object', platform: $platform)),
			access: new ScanAccess(organisationScope: ['mode' => OrganisationScopeResolverInterface::SCOPE_IN, 'uuids' => ['A']])
		),
		compiler: new ScanCompiler(
			rules: new ScanRules(lenses: new ScanListLenses(healer: $healer, owner: 'jan')),
			columns: new ScanColumns(tableColumns: static fn (): array => [...METADATA, ...COLUMNS], mayRead: static fn (): bool => true)
		),
		dialect: new ScanTable(name: '', platform: $platform),
		run: static function (string $sql, array $bindings) use ($pdo): array {
			$statement = $pdo->prepare(str_replace('*PREFIX*', '', $sql));
			$statement->execute($bindings);

			return $statement->fetchAll(PDO::FETCH_NUM);
		}
	);
}

function scan(int $i): Scan {
	return new Scan(target: new ScanTarget(register: 'r', schema: 'object'), alias: 's'.$i);
}

/** A chain of $count scans: s0.next = s1._uuid, s1.next = s2._uuid, ..., the first 100 rows. */
function chain(int $count): PlanNode {
	$plan = scan(0);
	for ($i = 1; $i < $count; $i++) {
		$plan = new Join(sides: new JoinSides(left: $plan, right: scan($i)), pairs: [[new ColumnRef('s'.($i - 1), 'next'), new ColumnRef('s'.$i, '_uuid')]]);
	}

	return new Slice(input: new Project(input: $plan, columns: [new ColumnRef('s0', '_uuid'), new ColumnRef('s'.($count - 1), '_uuid')]), bounds: new SliceBounds(limit: 100));
}

/** The three-scan lookup: one object by uuid, the object it points at, and objects pointing back. */
function lookup(string $uuid): PlanNode {
	$pointed = new Join(sides: new JoinSides(left: scan(0), right: scan(1)), pairs: [[new ColumnRef('s0', 'next'), new ColumnRef('s1', '_uuid')]]);
	$back    = new LeftJoin(sides: new JoinSides(left: $pointed, right: scan(2)), pairs: [[new ColumnRef('s0', '_uuid'), new ColumnRef('s2', 'next')]]);

	return new Project(input: new Filter(input: $back, condition: ['s0._uuid' => $uuid]), columns: [new ColumnRef('s1', '_uuid'), new ColumnRef('s2', '_uuid')]);
}

/** Median and p95 in milliseconds of $runs runs of $plan. */
function time_plan(PlanExecutor $executor, callable $plan, int $runs): array {
	$times = [];
	for ($run = 0; $run < $runs; $run++) {
		$root  = $plan($run);
		$start = hrtime(true);
		$executor->execute(new MagicQueryPlan(root: $root));
		$times[] = (hrtime(true) - $start) / 1e6;
	}

	sort($times);

	return [$times[intdiv(count($times), 2)], $times[(int) ceil(0.95 * count($times)) - 1]];
}

if (isset($options['no-seed']) === false) {
	$start = hrtime(true);
	seed($pdo, $platform, $objects);
	printf("%s: seeded %d objects in %.1f s\n", $platform, $objects, (hrtime(true) - $start) / 1e9);
}

$executor = executor($pdo, $platform);
printf("%-10s %-10s %10s %10s\n", 'plan', 'patterns', 'median ms', 'p95 ms');
foreach ($patterns as $count) {
	[$median, $p95] = time_plan($executor, static fn (): PlanNode => chain($count), $runs);
	printf("%-10s %-10d %10.1f %10.1f\n", 'chain', $count, $median, $p95);
}

[$median, $p95] = time_plan($executor, static fn (int $run): PlanNode => lookup('o'.(2 * $run * 4999 + 1) % $objects), $runs);
printf("%-10s %-10d %10.1f %10.1f\n", 'lookup', 3, $median, $p95);
