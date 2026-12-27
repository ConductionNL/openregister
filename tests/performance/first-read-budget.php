<?php
/**
 * Measure the first object read inside a request against its budget (ConductionNL/openregister#17840).
 *
 * An app's listener that reads one configuration object during a create pays for the first read of
 * that schema in the request: the schema and register are loaded, the caller's rights resolved and the
 * object rendered. Later reads in the same request are cheaper. The budget for the first read is 10 ms.
 *
 * Each measurement boots Nextcloud, signs in the user, and times two reads by id through
 * ObjectService::find(), the way an app's listener calls it.
 *
 * Two ways to run it:
 *
 * - Through the web server (the budget check). Link this file into the Nextcloud root for the run,
 *   then pass its URL. Each request is served by a warm PHP-FPM worker with APCu, as an app's request is:
 *       ln -s "$PWD/tests/performance/first-read-budget.php" /opt/nextcloud-35/or-first-read-budget.php
 *       php tests/performance/first-read-budget.php --url http://127.0.0.1:8080/or-first-read-budget.php --check
 *       rm /opt/nextcloud-35/or-first-read-budget.php
 * - On the command line, as the web server's user. Each run is its own PHP process, without the APCu
 *   cache that PHP-FPM workers share, so this is the first read on a cold cache, after a restart:
 *       sudo -u www-data php tests/performance/first-read-budget.php --nextcloud /opt/nextcloud-35
 *
 * Common options: [--user admin] [--register perf] [--schema item] [--runs 5] [--check].
 * The register and schema need at least two objects; objects-api-budget.py seeds `perf`/`item`.
 * The first request or run warms PHP's code cache and is not counted; the figure is the median of
 * the next five. With --check the script exits 1 when the median first read is over 10 ms.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Performance
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link https://OpenRegister.app
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

const FIRST_READ_BUDGET_MS = 10.0;

if (PHP_SAPI !== 'cli') {
    // Served by the web server: one measurement, as the web server's user, in a warm worker.
    // It signs in whichever user the query names, so it answers only the machine it runs on.
    if (in_array((string) ($_SERVER['REMOTE_ADDR'] ?? ''), ['127.0.0.1', '::1'], true) === false) {
        http_response_code(403);
        exit(0);
    }

    header('Content-Type: application/json');
    echo json_encode(value: measureOnce(
        nextcloud: dirname((string) $_SERVER['SCRIPT_FILENAME']),
        user: (string) ($_GET['user'] ?? 'admin'),
        register: (string) ($_GET['register'] ?? 'perf'),
        schema: (string) ($_GET['schema'] ?? 'item')
    ));
    exit(0);
}

$options = getopt('', ['nextcloud:', 'url:', 'user:', 'register:', 'schema:', 'runs:', 'check', 'once']);
$nextcloud = rtrim((string) ($options['nextcloud'] ?? '/opt/nextcloud-35'), '/');
$user      = (string) ($options['user'] ?? 'admin');
$register  = (string) ($options['register'] ?? 'perf');
$schema    = (string) ($options['schema'] ?? 'item');
$runs      = max(1, (int) ($options['runs'] ?? 5));

if (isset($options['once']) === true) {
    echo json_encode(value: measureOnce(nextcloud: $nextcloud, user: $user, register: $register, schema: $schema)), PHP_EOL;
    exit(0);
}

$cache = sys_get_temp_dir() . '/or-first-read-opcache';
@mkdir($cache, 0700, true);
$command = [
    PHP_BINARY,
    '-d', 'xdebug.mode=off',
    '-d', 'opcache.enable_cli=1',
    '-d', 'opcache.file_cache=' . $cache,
    '-d', 'opcache.file_cache_only=1',
    '-d', 'memory_limit=1G',
    __FILE__, '--once',
    '--nextcloud', $nextcloud, '--user', $user, '--register', $register, '--schema', $schema,
];

$first = [];
$later = [];
for ($run = 0; $run <= $runs; $run++) {
    $output = isset($options['url']) === true
        ? fetchOnce(url: (string) $options['url'], query: ['user' => $user, 'register' => $register, 'schema' => $schema])
        : runOnce(command: $command);
    if ($run === 0) {
        // The warm-up run fills the code cache; it is not counted.
        continue;
    }

    $first[] = $output['first'];
    $later[] = $output['later'];
}

$firstMedian = median(values: $first);
$where       = isset($options['url']) === true ? 'warm PHP-FPM worker' : 'command line, cold APCu';
printf("first read   %6.2f ms   (%s; budget %.0f ms, median of %d)\n", $firstMedian, $where, FIRST_READ_BUDGET_MS, $runs);
printf("later read   %6.2f ms\n", median(values: $later));

if (isset($options['check']) === true && $firstMedian > FIRST_READ_BUDGET_MS) {
    fwrite(STDERR, sprintf("over budget: the first read took %.2f ms\n", $firstMedian));
    exit(1);
}

exit(0);

/**
 * Ask the web server for one measurement and decode its answer.
 *
 * @param string               $url   The URL this file is served at.
 * @param array<string,string> $query The user, register and schema.
 *
 * @return array{first: float, later: float} The two read times in ms.
 */
function fetchOnce(string $url, array $query): array
{
    $body   = @file_get_contents($url . '?' . http_build_query($query));
    $result = json_decode((string) $body, true);
    if (is_array($result) === false || isset($result['first'], $result['later']) === false) {
        fwrite(STDERR, "a measuring request failed:\n" . (string) $body . PHP_EOL);
        exit(2);
    }

    return ['first' => (float) $result['first'], 'later' => (float) $result['later']];
}

/**
 * Run one measuring process and decode its answer.
 *
 * @param list<string> $command The command line of one run.
 *
 * @return array{first: float, later: float} The two read times in ms.
 */
function runOnce(array $command): array
{
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (is_resource($process) === false) {
        fwrite(STDERR, "could not start a measuring run\n");
        exit(2);
    }

    $stdout = (string) stream_get_contents($pipes[1]);
    $stderr = (string) stream_get_contents($pipes[2]);
    $status = proc_close($process);
    $lines  = array_values(array_filter(explode(PHP_EOL, trim($stdout))));
    $result = json_decode((string) end($lines), true);
    if ($status !== 0 || is_array($result) === false || isset($result['first'], $result['later']) === false) {
        fwrite(STDERR, "a measuring run failed:\n" . $stdout . $stderr);
        exit(2);
    }

    return ['first' => (float) $result['first'], 'later' => (float) $result['later']];
}

/**
 * Boot Nextcloud, sign the user in and time two object reads by id.
 *
 * @param string $nextcloud The Nextcloud root.
 * @param string $user      The user the reads run as.
 * @param string $register  The register slug.
 * @param string $schema    The schema slug.
 *
 * @return array{first: float, later: float} The first and the second read in ms.
 */
function measureOnce(string $nextcloud, string $user, string $register, string $schema): array
{
    require_once $nextcloud . '/lib/base.php';

    $server = \OC::$server;
    $server->get(\OCP\IUserSession::class)->setUser($server->get(\OCP\IUserManager::class)->get($user));
    \OC_App::loadApp('openregister');

    $objects = $server->get(\OCA\OpenRegister\Service\ObjectService::class);
    $ids     = objectIds(nextcloud: $nextcloud, register: $register, schema: $schema);
    $options = new \OCA\OpenRegister\Contract\ObjectFindOptions(register: $register, schema: $schema);

    $timings = [];
    foreach ($ids as $id) {
        $start = hrtime(true);
        $objects->find($id, $options);
        $timings[] = ((hrtime(true) - $start) / 1e6);
    }

    return ['first' => round($timings[0], 2), 'later' => round($timings[1], 2)];
}

/**
 * Two object ids of the register and schema, read straight from the database.
 *
 * Reading them through OpenRegister would load the schema first and make the timed read a second one.
 *
 * @param string $nextcloud The Nextcloud root, for the error message.
 * @param string $register  The register slug.
 * @param string $schema    The schema slug.
 *
 * @return list<string> Two object uuids.
 */
function objectIds(string $nextcloud, string $register, string $schema): array
{
    $db  = \OC::$server->get(\OCP\IDBConnection::class);
    $ids = [];
    foreach (['openregister_registers' => $register, 'openregister_schemas' => $schema] as $table => $slug) {
        $query = $db->getQueryBuilder();
        $query->select('id')->from($table)->where($query->expr()->eq('slug', $query->createNamedParameter($slug)));
        $ids[] = $query->executeQuery()->fetchOne();
    }

    if (in_array(false, $ids, true) === true) {
        fwrite(STDERR, "register $register or schema $schema not found in $nextcloud\n");
        exit(2);
    }

    $query = $db->getQueryBuilder();
    $query->select('_uuid')->from('openregister_table_' . $ids[0] . '_' . $ids[1])->setMaxResults(2);
    $uuids = $query->executeQuery()->fetchAll(\PDO::FETCH_COLUMN);
    if (count($uuids) < 2) {
        fwrite(STDERR, "the schema needs at least two objects\n");
        exit(2);
    }

    return $uuids;
}

/**
 * The median of a list of numbers.
 *
 * @param list<float> $values The numbers.
 *
 * @return float The median.
 */
function median(array $values): float
{
    sort($values);
    $count  = count($values);
    $middle = intdiv($count, 2);

    return ($count % 2 === 1) ? $values[$middle] : (($values[$middle - 1] + $values[$middle]) / 2);
}
