<?php

/**
 * The old `{ name, trigger, actions[] }` flow dialect has no engine left.
 *
 * The flow-engine unification removed the action-list engine outright:
 * `FlowActionService` and `FlowActionListener`. (`WorkflowEngine\RunFlowOperation`
 * kept its name but now only queues a run of the node/edge engine.)
 * A schema that still declares the legacy shape is therefore never executed,
 * because nothing exists that could execute it. This test pins that absence:
 * bringing any of those classes back, or registering a listener under their
 * names, turns it red.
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
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md#scenario-the-old-dialect-is-gone
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Pins the removal of the action-list flow engine.
 */
class LegacyFlowActionEngineIsGoneTest extends TestCase {

	/**
	 * The short class names of the removed engine.
	 */
	private const REMOVED = ['FlowActionService', 'FlowActionListener'];

	/**
	 * The app's root directory.
	 *
	 * @return string
	 */
	private static function root(): string {
		return dirname(__DIR__, 3);
	}//end root()

	/**
	 * None of the removed classes is loadable.
	 *
	 * @return void
	 */
	public function testTheActionListEngineClassesDoNotExist(): void {
		$candidates = [
			'OCA\\OpenRegister\\Service\\FlowActionService',
			'OCA\\OpenRegister\\Service\\Flow\\FlowActionService',
			'OCA\\OpenRegister\\Listener\\FlowActionListener',
		];
		foreach ($candidates as $class) {
			$this->assertFalse(condition: class_exists($class), message: $class . ' exists again');
		}
	}//end testTheActionListEngineClassesDoNotExist()

	/**
	 * No PHP file under lib/ declares or registers one of the removed classes.
	 *
	 * Comments that mention the old names as history are allowed; a class
	 * declaration or a `::class` reference is not.
	 *
	 * @return void
	 */
	public function testNoFileDeclaresOrWiresTheEngine(): void {
		$offenders = [];
		$lib       = self::root() . '/lib';
		$files     = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($lib, RecursiveDirectoryIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}

			$base = $file->getBasename('.php');
			if (in_array($base, self::REMOVED, true) === true) {
				$offenders[] = substr($file->getPathname(), strlen($lib) + 1);
				continue;
			}

			$source = (string)file_get_contents($file->getPathname());
			foreach (self::REMOVED as $name) {
				if (preg_match('/\b(class|interface)\s+' . $name . '\b|\b' . $name . '::class\b/', $source) === 1) {
					$offenders[] = substr($file->getPathname(), strlen($lib) + 1) . ' (' . $name . ')';
				}
			}
		}

		$this->assertSame(expected: [], actual: $offenders);
	}//end testNoFileDeclaresOrWiresTheEngine()
}//end class
