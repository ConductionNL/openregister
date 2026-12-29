<?php

/**
 * The unit suite runs inside the Nextcloud container it is mounted in.
 *
 * Covers the unit-test-coverage scenario that runs `phpunit -c phpunit-unit.xml` in the
 * container: the unit bootstrap and the configuration must point at that container's server.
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
}//end class
