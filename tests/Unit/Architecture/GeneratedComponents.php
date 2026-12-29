<?php

/**
 * The component files as scripts/component-patterns.py generates them from the csv now.
 *
 * The files sigrid.yaml and sigrid.components.yaml are generated from scripts/component-map.csv, and a
 * pull request does not commit them (openregister#20275): parallel slices that each regenerate
 * them conflict with each other. The architecture tests therefore read the generator's output,
 * written once per test process into a temporary directory, and fall back to the committed copy
 * only when python3 is missing or the generator refuses (a file without a csv row, which
 * ComponentDefinitionTest names).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

final class GeneratedComponents {

	/**
	 * Generated directory per repository root; '' when the generator could not run.
	 *
	 * @var array<string, string>
	 */
	private static array $dirs = [];

	/**
	 * The path of a generated file (sigrid.yaml or sigrid.components.yaml), else the committed one.
	 *
	 * @param string $root The repository root.
	 * @param string $name The file name.
	 *
	 * @return string
	 */
	public static function path(string $root, string $name): string {
		$dir = self::dir(root: $root);
		if ($dir === '') {
			return $root.'/'.$name;
		}

		return $dir.'/'.$name;
	}//end path()

	/**
	 * The directory the generator wrote both files into, '' when it could not run.
	 *
	 * @param string $root The repository root.
	 *
	 * @return string
	 */
	public static function dir(string $root): string {
		if (isset(self::$dirs[$root]) === false) {
			$dir = sys_get_temp_dir().'/or-components-'.getmypid().'-'.count(self::$dirs);
			register_shutdown_function(static fn () => self::remove(dir: $dir));
			self::$dirs[$root] = self::generate(root: $root, dir: $dir);
		}

		return self::$dirs[$root];
	}//end dir()

	/**
	 * Run the generator into `dir`; return `dir` when both files were written, else ''.
	 *
	 * @param string $root The repository root.
	 * @param string $dir  The directory to write into.
	 *
	 * @return string
	 */
	private static function generate(string $root, string $dir): string {
		$python = trim((string) shell_exec('command -v python3 2>/dev/null'));
		$script = $root.'/scripts/component-patterns.py';
		if ($python === '' || is_file($script) === false) {
			return '';
		}

		$output = [];
		$status = 0;
		exec(escapeshellarg($python).' '.escapeshellarg($script).' --out-dir '.escapeshellarg($dir).' 2>/dev/null', $output, $status);
		if ($status !== 0 || is_file($dir.'/sigrid.yaml') === false || is_file($dir.'/sigrid.components.yaml') === false) {
			return '';
		}

		return $dir;
	}//end generate()

	/**
	 * Delete a generated directory and the files in it; nothing when it was never made.
	 *
	 * @param string $dir The directory the generator wrote into.
	 *
	 * @return void
	 */
	public static function remove(string $dir): void {
		if (is_dir($dir) === false) {
			return;
		}

		foreach ((array) glob($dir.'/*') as $file) {
			if (is_file((string) $file) === true) {
				unlink((string) $file);
			}
		}

		rmdir($dir);
	}//end remove()
}//end class
