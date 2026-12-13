<?php

declare(strict_types=1);

/**
 * Guards for the defaults of the demo image, compose stack and Helm chart
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Deploy
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Deploy;

use PHPUnit\Framework\TestCase;

/**
 * The demo deployment files must not ship a known password, must not follow a
 * moving image tag or upstream branch, and must not run a network service as
 * root. These tests read the files as text, so they run without Docker or Helm.
 */
class DemoDeploymentDefaultsTest extends TestCase {

	private const DOCKERFILES = [
		'Dockerfile',
		'docker/dolphin/Dockerfile',
		'exapps/flow-code-runner/Dockerfile',
	];

	/**
	 * The contents of a file in the app, by path relative to the app root.
	 *
	 * @param string $path The relative path.
	 *
	 * @return string
	 */
	private static function read(string $path): string {
		$file = dirname(__DIR__, 3) . '/' . $path;
		self::assertFileExists($file);

		return (string) file_get_contents($file);
	}//end read()

	/**
	 * The chart ships no password, and a template refuses to render without one.
	 *
	 * @return void
	 */
	public function testChartShipsNoPasswordAndRequiresBoth(): void {
		$values = self::read('charts/openregister/values.yaml');
		preg_match_all('/^\s*password:\s*(.*)$/m', $values, $matches);
		self::assertCount(2, $matches[1]);
		foreach ($matches[1] as $password) {
			self::assertContains(trim($password), ['""', "''"], 'values.yaml must not set a password');
		}

		$guard = self::read('charts/openregister/templates/required-values.yaml');
		self::assertStringContainsString('required', $guard);
		self::assertStringContainsString('$nc.nextcloud.password', $guard);
		self::assertStringContainsString('$nc.postgresql.global.postgresql.auth.password', $guard);
		self::assertStringContainsString('"changeme"', $guard);
	}//end testChartShipsNoPasswordAndRequiresBoth()

	/**
	 * The chart deploys a fixed image digest, and its appVersion is a version.
	 *
	 * @return void
	 */
	public function testChartPinsTheImage(): void {
		$values = self::read('charts/openregister/values.yaml');
		self::assertMatchesRegularExpression('/^\s*tag:\s*"?[^"\s]*@sha256:[0-9a-f]{64}"?\s*$/m', $values);

		$chart = self::read('charts/openregister/Chart.yaml');
		self::assertMatchesRegularExpression('/^appVersion:\s*"\d+\.\d+\.\d+[^"]*"$/m', $chart);
	}//end testChartPinsTheImage()

	/**
	 * The compose stack has no default password.
	 *
	 * @return void
	 */
	public function testComposeStackHasNoDefaultPassword(): void {
		$compose = self::read('docker/docker-compose.yml');
		self::assertDoesNotMatchRegularExpression('/PASSWORD:-/', $compose);
		self::assertStringContainsString('${NEXTCLOUD_ADMIN_PASSWORD:?', $compose);
		self::assertStringContainsString('${POSTGRES_PASSWORD:?', $compose);
	}//end testComposeStackHasNoDefaultPassword()

	/**
	 * Every base image is pinned by digest, also when it comes in through an ARG.
	 *
	 * @return void
	 */
	public function testBaseImagesArePinnedByDigest(): void {
		foreach (self::DOCKERFILES as $path) {
			$source = self::read($path);
			preg_match_all('/^ARG\s+(\w+)=(\S+)/m', $source, $args, PREG_SET_ORDER);
			$defaults = [];
			foreach ($args as $arg) {
				$defaults[$arg[1]] = $arg[2];
			}

			preg_match_all('/^FROM\s+(\S+)/m', $source, $froms);
			self::assertNotEmpty($froms[1], $path);
			foreach ($froms[1] as $image) {
				if (preg_match('/^\$\{?(\w+)\}?$/', $image, $ref) === 1) {
					self::assertArrayHasKey($ref[1], $defaults, $path);
					$image = $defaults[$ref[1]];
				}

				self::assertMatchesRegularExpression('/@sha256:[0-9a-f]{64}$/', $image, "$path: $image");
			}
		}
	}//end testBaseImagesArePinnedByDigest()

	/**
	 * The Dolphin build takes its source and model at fixed revisions.
	 *
	 * @return void
	 */
	public function testDolphinSourceAndModelArePinned(): void {
		$source = self::read('docker/dolphin/Dockerfile');
		self::assertMatchesRegularExpression('/^ARG DOLPHIN_COMMIT=[0-9a-f]{40}$/m', $source);
		self::assertStringContainsString('checkout --detach "${DOLPHIN_COMMIT}"', $source);
		self::assertMatchesRegularExpression('/^ARG DOLPHIN_MODEL_REVISION=[0-9a-f]{40}$/m', $source);
		self::assertStringContainsString('revision=sys.argv[1]', $source);
		self::assertStringContainsString('"${DOLPHIN_MODEL_REVISION}"', $source);
		self::assertStringContainsString('--require-hashes', $source);
	}//end testDolphinSourceAndModelArePinned()

	/**
	 * The Dolphin service starts as an unprivileged user.
	 *
	 * @return void
	 */
	public function testDolphinRunsAsNonRoot(): void {
		$source = self::read('docker/dolphin/Dockerfile');
		preg_match_all('/^USER\s+(\S+)/m', $source, $users, PREG_OFFSET_CAPTURE);
		self::assertNotEmpty($users[1], 'docker/dolphin/Dockerfile sets no USER');

		$last = end($users[1]);
		self::assertNotContains($last[0], ['root', '0', '0:0']);
		self::assertLessThan(strpos($source, "\nCMD "), $last[1], 'USER must come before CMD');
	}//end testDolphinRunsAsNonRoot()

	/**
	 * Every third-party action in this repository's workflows is pinned to a
	 * full commit SHA. Local actions and the organisation's reusable workflows
	 * are outside this check.
	 *
	 * @return void
	 */
	public function testThirdPartyActionsArePinnedToCommits(): void {
		$files = glob(dirname(__DIR__, 3) . '/.github/workflows/*.{yml,yaml}', GLOB_BRACE);
		self::assertNotEmpty($files);
		foreach ($files as $file) {
			preg_match_all('/^\s*-?\s*uses:\s*([^\s#]+)/m', (string) file_get_contents($file), $uses);
			foreach ($uses[1] as $ref) {
				$ref = trim($ref, '"\'');
				if (str_starts_with($ref, './') === true || str_starts_with($ref, 'ConductionNL/.github/') === true) {
					continue;
				}

				self::assertMatchesRegularExpression('/@[0-9a-f]{40}$/', $ref, basename($file) . ": $ref");
			}
		}
	}//end testThirdPartyActionsArePinnedToCommits()
}//end class
