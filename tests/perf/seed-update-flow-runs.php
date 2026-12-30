<?php

/**
 * Fill openregister_flow_runs with runs whose `log` column is large.
 *
 * Usage, from the Nextcloud server root:
 *   php apps/openregister/tests/perf/seed-update-flow-runs.php <runs> <log-kib> <flow-uuid>...
 *
 * A repair step that loads whole flow-run rows into memory (the defect in
 * ConductionNL/openregister#14848) cannot finish an update under a 512 MB
 * memory limit on the table this script builds: <runs> times <log-kib> is
 * chosen well above the limit. The update-memory job runs `occ upgrade` over
 * it (tests/perf/update-under-limit.sh).
 *
 * Columns are read from the live table, so a column a later migration adds
 * with NOT NULL and no default still gets a value and the seed keeps working.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Perf
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/upgrade-performance/spec.md
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || $argc < 4) {
	fwrite(STDERR, "usage: php seed-update-flow-runs.php <runs> <log-kib> <flow-uuid>...\n");
	exit(2);
}

require_once getcwd() . '/lib/base.php';

$runs   = (int) $argv[1];
$logKib = (int) $argv[2];
$flows  = array_slice($argv, 3);

/** @var \OCP\IDBConnection $db */
$db     = \OCP\Server::get(\OCP\IDBConnection::class);
$prefix = \OCP\Server::get(\OCP\IConfig::class)->getSystemValueString('dbtableprefix', 'oc_');
$table  = 'openregister_flow_runs';

$columns = $db->getInner()->createSchemaManager()->listTableColumns($prefix . $table);

// One log entry is about 1 KiB; the log is a JSON list of them.
$entry = ['at' => '2026-01-01T00:00:00+00:00', 'level' => 'info', 'node' => 'step', 'message' => str_repeat('x', 960)];
$log   = json_encode(array_fill(0, max(1, $logKib), $entry), JSON_THROW_ON_ERROR);

$known = [
	'uuid'     => null,
	'flow_id'  => null,
	'status'   => 'completed',
	'log'      => $log,
	'context'  => '{}',
	'marking'  => '{}',
	'items'    => '[]',
	'trigger'  => 'manual',
	'created'  => '2026-01-01 00:00:00',
	'updated'  => '2026-01-01 00:00:00',
];

/**
 * A value for a NOT NULL column without a default that the script does not know.
 *
 * @param \Doctrine\DBAL\Schema\Column $column The column.
 *
 * @return int|string
 */
$filler = static function (\Doctrine\DBAL\Schema\Column $column) {
	$type = \Doctrine\DBAL\Types\Type::lookupName($column->getType());
	return match ($type) {
		'bigint', 'integer', 'smallint', 'boolean' => 0,
		'json'                                     => '{}',
		'datetime', 'datetime_immutable'           => '2026-01-01 00:00:00',
		'date'                                     => '2026-01-01',
		default                                    => 'seed',
	};
};

$db->beginTransaction();
for ($i = 0; $i < $runs; $i++) {
	$row = [];
	foreach ($columns as $column) {
		$name = $column->getName();
		if ($column->getAutoincrement() === true) {
			continue;
		}

		if ($name === 'uuid') {
			$row[$name] = \OCP\Server::get(\OCP\Security\ISecureRandom::class)->generate(8, '0123456789abcdef')
				. sprintf('-0000-4000-8000-%012d', $i);
			continue;
		}

		if ($name === 'flow_id') {
			$row[$name] = $flows[$i % count($flows)];
			continue;
		}

		if (array_key_exists($name, $known) === true) {
			$row[$name] = $known[$name];
			continue;
		}

		if ($column->getNotnull() === true && $column->getDefault() === null) {
			$row[$name] = $filler($column);
		}
	}

	$insert = $db->getQueryBuilder()->insert($table);
	foreach ($row as $name => $value) {
		$insert->setValue($name, $insert->createNamedParameter($value));
	}

	$insert->executeStatement();
	if ($i % 200 === 199) {
		$db->commit();
		$db->beginTransaction();
	}
}

$db->commit();

printf("[seed] %d flow runs with a %d KiB log each (~%d MiB)\n", $runs, $logKib, intdiv($runs * $logKib, 1024));
