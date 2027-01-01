<?php

/**
 * OpenRegister drives no external workflow engine.
 *
 * The retirement of the external engines (n8n, Windmill) left one engine, our
 * own flow engine. This test pins the absence: bringing an adapter, registry
 * or engine route back turns it red, while the Nextcloud-native operation in
 * `lib/WorkflowEngine/` stays allowed.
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
 * @spec openspec/specs/single-flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Pins the removal of the external workflow engine layer.
 */
class ExternalWorkflowEngineIsGoneTest extends TestCase {

	/**
	 * The short class names of the removed layer.
	 */
	private const REMOVED = ['N8nAdapter', 'WindmillAdapter', 'WorkflowEngineInterface', 'WorkflowResult', 'WorkflowEngineRegistry'];

	/**
	 * Route url fragments the removed engines, hooks and schedules used.
	 */
	private const ROUTE_FRAGMENTS = [
		'/api/engines',
		'/api/workflow-engines',
		'/api/n8n',
		'/api/windmill',
		'/api/deployed-workflows',
		'/api/scheduled-workflows',
	];

	/**
	 * The app's root directory.
	 *
	 * @return string
	 */
	private static function root(): string {
		return dirname(__DIR__, 3);
	}//end root()

	/**
	 * No file under lib/ is, declares or references an adapter, interface or registry of the removed layer.
	 *
	 * @return void
	 */
	public function testNoEngineAdapterOrRegistryExists(): void {
		$offenders = [];
		$lib       = self::root() . '/lib';
		$files     = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($lib, RecursiveDirectoryIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}

			$path = substr($file->getPathname(), strlen($lib) + 1);
			if (in_array($file->getBasename('.php'), self::REMOVED, true) === true) {
				$offenders[] = $path;
				continue;
			}

			$source = (string)file_get_contents($file->getPathname());
			foreach (self::REMOVED as $name) {
				if (preg_match('/\b(class|interface)\s+' . $name . '\b|\b' . $name . '::class\b/', $source) === 1) {
					$offenders[] = $path . ' (' . $name . ')';
				}
			}
		}

		$this->assertSame(expected: [], actual: $offenders);
	}//end testNoEngineAdapterOrRegistryExists()

	/**
	 * No route is registered for an engine, a deployed workflow or a workflow schedule.
	 *
	 * @return void
	 */
	public function testNoEngineRouteIsRegistered(): void {
		$routes = (string)file_get_contents(self::root() . '/appinfo/routes.php');
		$found  = [];
		foreach (self::ROUTE_FRAGMENTS as $fragment) {
			if (preg_match("/'url'\s*=>\s*'" . preg_quote($fragment, '/') . "[^']*'/", $routes) === 1) {
				$found[] = $fragment;
			}
		}

		$this->assertSame(expected: [], actual: $found);
	}//end testNoEngineRouteIsRegistered()

	/**
	 * The scan sees a planted adapter, so a green result is not an empty search.
	 *
	 * @return void
	 */
	public function testTheRouteScanFindsAPlantedEngineRoute(): void {
		$planted = "['name' => 'engine#index', 'url' => '/api/engines', 'verb' => 'GET'],";
		$fragment = self::ROUTE_FRAGMENTS[0];

		$this->assertSame(
			expected: 1,
			actual: preg_match("/'url'\s*=>\s*'" . preg_quote($fragment, '/') . "[^']*'/", $planted)
		);
	}//end testTheRouteScanFindsAPlantedEngineRoute()
}//end class
