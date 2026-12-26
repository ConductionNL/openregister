<?php

/**
 * The unit suite runs inside the Nextcloud container, measures coverage with PCOV and can be filtered.
 *
 * Covers the three unit-test-coverage scenarios that name the container: the suite booting the
 * server it is mounted in, a PCOV run writing a line-level Clover report, and `--filter
 * ObjectServiceTest` selecting that one class.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use SimpleXMLElement;

class UnitSuiteContainerRunTest extends TestCase {

	/**
	 * The app directory the spec's container command works in.
	 */
	private const CONTAINER_APP_DIR = '/var/www/html/custom_apps/openregister';

	/**
	 * The app root of this checkout.
	 *
	 * @return string The absolute path, without a trailing slash.
	 */
	private static function root(): string {
		return dirname(__DIR__, 3);
	}//end root()

	/**
	 * The parsed `phpunit-unit.xml`.
	 *
	 * @return SimpleXMLElement The unit suite configuration.
	 */
	private static function configuration(): SimpleXMLElement {
		return new SimpleXMLElement((string)file_get_contents(self::root().'/phpunit-unit.xml'));
	}//end configuration()

	/**
	 * Resolve `.` and `..` segments of an absolute path without touching the disk.
	 *
	 * @param string $path The absolute path.
	 *
	 * @return string The normalised path.
	 */
	private static function normalise(string $path): string {
		$parts = [];
		foreach (explode('/', $path) as $segment) {
			if ($segment === '' || $segment === '.') {
				continue;
			}

			if ($segment === '..') {
				array_pop($parts);
				continue;
			}

			$parts[] = $segment;
		}

		return '/'.implode('/', $parts);
	}//end normalise()

	/**
	 * The path, relative to `tests/`, at which the unit bootstrap looks for the server's `lib/base.php`.
	 *
	 * @return string The relative path as written in `tests/bootstrap-unit.php`.
	 */
	private static function serverBootstrapPath(): string {
		$bootstrap = (string)file_get_contents(self::root().'/tests/bootstrap-unit.php');
		$found     = preg_match('/\$nextcloudBasePath\s*=\s*__DIR__\s*\.\s*\'([^\']+)\'/', $bootstrap, $match);
		self::assertSame(1, $found, 'tests/bootstrap-unit.php no longer names the server bootstrap it loads');
		return $match[1];
	}//end serverBootstrapPath()

	/**
	 * Mounted in the container, the suite boots that container's server and reads its config.
	 *
	 * The spec runs `phpunit -c phpunit-unit.xml` from /var/www/html/custom_apps/openregister. That
	 * only passes when the unit bootstrap loads /var/www/html/lib/base.php (the real server, not the
	 * stubs) and the configuration points Nextcloud at the same server's config directory.
	 *
	 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md#scenario-unit-tests-run-in-docker-container
	 *
	 * @return void
	 */
	public function testTheContainerMountBootsTheServerItIsMountedIn(): void {
		$configuration = self::configuration();
		$this->assertSame('tests/bootstrap-unit.php', (string)$configuration['bootstrap']);

		$serverBootstrap = self::normalise(self::CONTAINER_APP_DIR.'/tests'.self::serverBootstrapPath());
		$this->assertSame('/var/www/html/lib/base.php', $serverBootstrap);

		$configDir = null;
		foreach ($configuration->php->env as $env) {
			if ((string)$env['name'] === 'NEXTCLOUD_CONFIG_DIR') {
				$configDir = (string)$env['value'];
			}
		}

		$this->assertSame(dirname($serverBootstrap, 2).'/config', $configDir);
	}//end testTheContainerMountBootsTheServerItIsMountedIn()

	/**
	 * A PCOV run of the unit configuration writes a valid Clover report with line-level data.
	 *
	 * Runs the spec's command on one small test file with a copy of phpunit-unit.xml whose measured
	 * source is narrowed to lib/Db/Register.php: the bootstrap, the PHP settings and the PCOV
	 * driver are the unit configuration's own, but PHPUnit no longer analyses every unexecuted file
	 * in lib/, which takes minutes. It needs the PCOV extension and a server to boot, as in the
	 * container; elsewhere it is skipped.
	 *
	 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md#scenario-coverage-measurement-with-pcov
	 *
	 * @return void
	 */
	public function testAPcovRunWritesALineLevelCloverReport(): void {
		if (extension_loaded('pcov') === false) {
			$this->markTestSkipped('PCOV is not installed in this PHP; the container has it.');
		}

		$root = self::root();
		if (file_exists($root.'/tests'.self::serverBootstrapPath()) === false) {
			$this->markTestSkipped('No Nextcloud server around this checkout; phpunit-unit.xml boots the one in the container.');
		}

		$probe  = sys_get_temp_dir().'/openregister-pcov-'.bin2hex(random_bytes(4));
		$clover = $probe.'.clover.xml';

		$config = new \DOMDocument();
		$config->loadXML((string)file_get_contents($root.'/phpunit-unit.xml'));
		$phpunit = $config->documentElement;
		$phpunit->setAttribute('bootstrap', $root.'/tests/bootstrap-unit.php');
		$phpunit->removeAttribute('cacheDirectory');
		foreach (['source', 'coverage'] as $element) {
			$phpunit->removeChild($phpunit->getElementsByTagName($element)->item(0));
		}

		$source  = $phpunit->appendChild($config->createElement('source'));
		$include = $source->appendChild($config->createElement('include'));
		$include->appendChild($config->createElement('file', $root.'/lib/Db/Register.php'));
		file_put_contents($probe.'.xml', (string)$config->saveXML());

		$command = [
			PHP_BINARY,
			'-d',
			'pcov.enabled=1',
			'-d',
			'pcov.directory='.$root.'/lib',
			$root.'/vendor/bin/phpunit',
			'-c',
			$probe.'.xml',
			'--coverage-clover='.$clover,
			'--no-progress',
			'--do-not-cache-result',
			$root.'/tests/Unit/Db/RegisterTest.php',
		];

		$process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);
		$output  = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);
		fclose($pipes[1]);
		fclose($pipes[2]);
		$exit = proc_close($process);
		unlink($probe.'.xml');

		$this->assertSame(0, $exit, $output);
		$this->assertFileExists($clover);

		$report = new SimpleXMLElement((string)file_get_contents($clover));
		unlink($clover);

		$this->assertSame('coverage', $report->getName());
		$file    = '//file[substring(@name, string-length(@name) - 15) = "/Db/Register.php"]';
		$covered = $report->xpath($file.'/line[@type="method" or @type="stmt"][@count > 0]');
		$this->assertNotEmpty($covered, 'lib/Db/Register.php has no executed line in the Clover report');
		$this->assertGreaterThan(0, (int)$covered[0]['num']);
	}//end testAPcovRunWritesALineLevelCloverReport()

	/**
	 * `--filter ObjectServiceTest` selects the ObjectServiceTest class and nothing else.
	 *
	 * PHPUnit matches the filter as a pattern against `Namespace\Class::method`. Only one class,
	 * namespace or test method in the unit suite may contain the name, or the fast feedback loop
	 * runs other tests too.
	 *
	 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md#scenario-specific-tests-can-be-filtered
	 *
	 * @return void
	 */
	public function testTheObjectServiceFilterSelectsOnlyThatClass(): void {
		$root  = self::root();
		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/tests/Unit', \FilesystemIterator::SKIP_DOTS));

		$matches = [];
		foreach ($files as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}

			$source = (string)file_get_contents($file->getPathname());
			$declaration = '/^\s*(?:namespace|(?:final\s+|abstract\s+)?class|(?:public\s+)?function)\s+[\w\\\\]*ObjectServiceTest[\w\\\\]*/m';
			if (preg_match_all($declaration, $source, $found) > 0) {
				foreach ($found[0] as $match) {
					$matches[] = substr($file->getPathname(), strlen($root) + 1).': '.trim($match);
				}
			}
		}

		$this->assertSame(['tests/Unit/Service/ObjectServiceTest.php: class ObjectServiceTest'], $matches);

		$tests = preg_match_all('/public function test\w+\(/', (string)file_get_contents($root.'/tests/Unit/Service/ObjectServiceTest.php'));
		$this->assertGreaterThan(0, $tests);
	}//end testTheObjectServiceFilterSelectsOnlyThatClass()
}//end class
