<?php

/**
 * Flow-log retention is an administrator setting only.
 *
 * The retention period for flow runs is stored under the app config key
 * `flow_run_retention_days`. This test pins the three things that keep it out
 * of a non-administrator's reach: the app declares no personal settings page,
 * the only writer of the key is the settings handler behind `PUT /api/settings`,
 * and that route's controller method carries no marker that would open it to a
 * non-administrator. Adding a personal settings page or opening the route turns
 * it red.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-execution-history/spec.md#scenario-retention-is-not-personally-configurable
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\Controller\SettingsController;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionMethod;

/**
 * Pins flow-log retention to administrators.
 */
class FlowRunRetentionIsNotPersonalTest extends TestCase {

	/**
	 * The markers that would open a route to a non-administrator.
	 */
	private const OPENING_MARKERS = ['NoAdminRequired', 'PublicPage', 'SubAdminRequired'];

	/**
	 * The app config key that holds the retention period.
	 */
	private const RETENTION_KEY = 'flow_run_retention_days';

	/**
	 * The app's root directory.
	 *
	 * @return string
	 */
	private static function root(): string {
		return dirname(__DIR__, 3);
	}//end root()

	/**
	 * The app declares no personal settings page or section.
	 *
	 * @return void
	 */
	public function testTheAppDeclaresNoPersonalSettings(): void {
		// Read the file first: under Nextcloud's bootstrap libxml's external loader is disabled,
		// so simplexml_load_file() cannot open it (Nextcloud's own InfoParser reads it the same way).
		$info = simplexml_load_string((string)file_get_contents(self::root() . '/appinfo/info.xml'));
		$this->assertNotFalse(condition: $info);

		$settings = $info->settings;
		$this->assertSame(expected: 1, actual: count($info->settings), message: 'info.xml has one <settings> block');
		$this->assertSame(expected: 0, actual: count($settings->personal), message: 'info.xml declares a <personal> settings page');
		$this->assertSame(expected: 0, actual: count($settings->{'personal-section'}), message: 'info.xml declares a <personal-section>');
		$this->assertGreaterThan(expected: 0, actual: count($settings->admin), message: 'the admin page that carries the control is declared');
	}//end testTheAppDeclaresNoPersonalSettings()

	/**
	 * Only the settings handler behind the full settings save writes the key.
	 *
	 * @return void
	 */
	public function testOnlyTheSettingsHandlerWritesTheRetentionKey(): void {
		$writers = [];
		$lib     = self::root() . '/lib';
		$files   = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($lib, RecursiveDirectoryIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}

			$source = (string)file_get_contents($file->getPathname());
			$pattern = '/setValue\w*\([^;]*[\'"]' . self::RETENTION_KEY . '[\'"]/s';
			if (preg_match($pattern, $source) === 1) {
				$writers[] = substr($file->getPathname(), strlen($lib) + 1);
			}
		}

		$this->assertSame(expected: ['Service/Settings/ConfigurationSettingsHandler.php'], actual: $writers);
	}//end testOnlyTheSettingsHandlerWritesTheRetentionKey()

	/**
	 * The full settings save is declared and refuses non-administrators.
	 *
	 * @return void
	 */
	public function testTheSettingsSaveIsAdminOnly(): void {
		$declared = \OCA\OpenRegister\Tests\Unit\Support\DeclaredRoutes::expanded();
		$targets  = [];
		foreach (($declared['routes'] ?? []) as $route) {
			$targets[(string)($route['verb'] ?? 'GET') . ' ' . (string)($route['url'] ?? '')] = (string)($route['name'] ?? '');
		}

		$this->assertSame(expected: 'settings#update', actual: ($targets['PUT /api/settings'] ?? null));

		$method = new ReflectionMethod(SettingsController::class, 'update');
		foreach ($method->getAttributes() as $attribute) {
			$short = substr(strrchr('\\' . $attribute->getName(), '\\'), 1);
			$this->assertNotContains(needle: $short, haystack: self::OPENING_MARKERS, message: 'update carries #[' . $short . ']');
		}

		$doc = (string)$method->getDocComment();
		foreach (self::OPENING_MARKERS as $marker) {
			$this->assertStringNotContainsString(needle: '@' . $marker, haystack: $doc, message: 'update carries @' . $marker);
		}
	}//end testTheSettingsSaveIsAdminOnly()
}//end class
