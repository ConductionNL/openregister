<?php

/**
 * Merge the per-request coverage files collect.php wrote into one report.
 *
 * Usage: php report.php <autoload.php> <coverage dir> <lib dir> <output dir>
 *
 * <autoload.php> is a Composer autoloader that carries phpunit/php-code-coverage
 * (the dev install); <lib dir> is the instrumented lib/ as the server saw it.
 * Writes clover.xml and summary.txt to <output dir> and prints the summary.
 * Every PHP file under <lib dir> counts, so a class no request reached shows
 * as 0%, not as missing.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData;
use SebastianBergmann\CodeCoverage\Driver\Driver;
use SebastianBergmann\CodeCoverage\Filter;
use SebastianBergmann\CodeCoverage\Report\Clover;
use SebastianBergmann\CodeCoverage\Report\Text;
use SebastianBergmann\CodeCoverage\Report\Thresholds;
use SebastianBergmann\CodeCoverage\StaticAnalysis\ParsingFileAnalyser;

if ($argc !== 5) {
    fwrite(STDERR, "usage: php report.php <autoload.php> <coverage dir> <lib dir> <output dir>\n");
    exit(2);
}

[, $autoload, $coverageDir, $libDir, $outDir] = $argv;
require $autoload;

$libDir = rtrim($libDir, '/');
$sources = [];
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($libDir, FilesystemIterator::SKIP_DOTS));
foreach ($iterator as $file) {
    if ($file->getExtension() === 'php') {
        $sources[] = $file->getPathname();
    }
}

// Union of the executed lines over every request.
$executed = [];
$requests = 0;
$paths = glob($coverageDir.'/*.json');
if ($paths === false) {
    $paths = [];
}

foreach ($paths as $path) {
    $data = json_decode((string) file_get_contents($path), true);
    if (is_array($data) === false) {
        continue;
    }

    $requests++;
    foreach ($data as $file => $lines) {
        foreach ($lines as $line) {
            $executed[$file][(int) $line] = true;
        }
    }
}

if ($requests === 0) {
    fwrite(STDERR, "report.php: no request coverage in $coverageDir (PCOV not loaded on the server?)\n");
    exit(1);
}

// Executable lines come from static analysis; collect.php kept only the hits.
$analyser = new ParsingFileAnalyser(true, true);
$raw = [];
foreach (array_keys($executed) as $file) {
    if (in_array($file, $sources, true) === false) {
        continue;
    }

    $lines = RawCodeCoverageData::fromUncoveredFile($file, $analyser)->lineCoverage()[$file] ?? [];
    foreach (array_keys($executed[$file]) as $line) {
        if (array_key_exists($line, $lines) === true) {
            $lines[$line] = Driver::LINE_EXECUTED;
        }
    }

    $raw[$file] = $lines;
}

$filter = new Filter();
$filter->includeFiles($sources);

// Nothing is collected here; the driver only satisfies the constructor.
$driver = new class () extends Driver {
    /**
     * Names this stand-in driver in the report.
     *
     * @return string
     */
    public function nameAndVersion(): string
    {
        return 'newman-request-files';
    }

    /**
     * Collects nothing: the data comes from the request files.
     *
     * @return void
     */
    public function start(): void
    {
    }

    /**
     * Returns no data: the data comes from the request files.
     *
     * @return RawCodeCoverageData
     */
    public function stop(): RawCodeCoverageData
    {
        return RawCodeCoverageData::fromXdebugWithoutPathCoverage([]);
    }
};

$coverage = new CodeCoverage($driver, $filter);
$coverage->includeUncoveredFiles();
$coverage->append(RawCodeCoverageData::fromXdebugWithoutPathCoverage($raw), 'newman');

if (is_dir($outDir) === false) {
    mkdir($outDir, 0777, true);
}

(new Clover())->process($coverage, $outDir.'/clover.xml', 'OpenRegister API (Newman)');
$summary = "Requests measured: $requests\n".(new Text(Thresholds::default(), false, true))->process($coverage);
file_put_contents($outDir.'/summary.txt', $summary);
echo $summary;
