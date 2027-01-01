<?php

/**
 * Server-side line coverage for a Newman run (api-test-coverage).
 *
 * Loaded as PHP's auto_prepend_file on the web server while the Newman suite
 * runs. With PCOV loaded and the output directory present, each request writes
 * the lines it executed under pcov.directory to one JSON file there; report.php
 * merges them afterwards. Without PCOV, without the directory, or on the CLI it
 * does nothing, so the same ini can stay on a server that is not measured.
 *
 * Only executed lines are written: PCOV's "not executed" entries for every
 * loaded file would make each request's file about a megabyte. report.php
 * finds the executable lines by static analysis instead.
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

(static function (): void {
    $dir = getenv('OR_COVERAGE_DIR');
    if (is_string($dir) === false || $dir === '') {
        $dir = '/tmp/or-coverage';
    }

    if (PHP_SAPI === 'cli' || extension_loaded('pcov') === false || is_dir($dir) === false) {
        return;
    }

    \pcov\start();
    register_shutdown_function(
        static function () use ($dir): void {
            \pcov\stop();
            $executed = [];
            foreach (\pcov\collect(\pcov\all) as $file => $lines) {
                $hit = array_keys(array_filter($lines, static fn (int $state): bool => $state > 0));
                if ($hit !== []) {
                    $executed[$file] = $hit;
                }
            }

            \pcov\clear();
            if ($executed !== []) {
                file_put_contents($dir.'/'.uniqid('req-', true).'.json', json_encode($executed));
            }
        }
    );
})();
