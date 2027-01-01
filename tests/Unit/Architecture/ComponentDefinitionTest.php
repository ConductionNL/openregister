<?php

/**
 * Every measured file belongs to exactly one component (ADR-012 Rule 1, ADR-014).
 *
 * The components are defined by file pattern in the generated `components:` block
 * of sigrid.yaml, which scripts/component-patterns.py writes from the `component`
 * column of scripts/component-map.csv, together with an identical copy in
 * sigrid.components.yaml. This test reads the block the way the scan and gate 122
 * do (a full regex match on the path with a leading slash, an exclude wins over an
 * include) and fails when a measured file (PHP, JavaScript, TypeScript or Vue that
 * the scope does not exclude) falls in no component (the Remainder) or in more than
 * one, when a component holds both PHP and frontend code, when a file under lib/ has
 * no csv row or the block puts it in another component than the csv, when the copy
 * differs from sigrid.yaml, when sigrid.yaml still defines components by directory,
 * and when the generator finds a file without a component. lib/Migration is left out,
 * as the scan excludes it by default.
 *
 * The two yaml files are generated and a pull request does not commit them
 * (openregister#20275), so this test reads the generator's output for the csv as it
 * is now (GeneratedComponents), not the copies in the tree. Only without python3 does
 * it fall back to the committed copies.
 *
 * A stale csv row (its file moved away) is not a failure: the generator reports it,
 * so the lanes that move files do not collide on the csv.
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

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\Yaml\Yaml;

class ComponentDefinitionTest extends TestCase {

	/**
	 * The repository root.
	 *
	 * @var string
	 */
	private const ROOT = __DIR__ . '/../../..';

	/**
	 * The scope baseline: the scan's default excludes and test patterns.
	 *
	 * @var string
	 */
	private const SCOPE = __DIR__ . '/component-dependency-baseline.json';

	/**
	 * Excludes the estimate tool adds for Nextcloud that the scan's defaults do not have: the
	 * tracked scripts in js/ are measured by the scan, and l10n/ is excluded in sigrid.yaml.
	 *
	 * @var array<int, string>
	 */
	private const NOT_EXCLUDED_BY_THE_SCAN = ['/js/.*', '/l10n/.*'];

	/**
	 * Extension => language family of every measured file type.
	 *
	 * @var array<string, string>
	 */
	private const FAMILIES = [
		'php' => 'php',
		'js'  => 'frontend',
		'mjs' => 'frontend',
		'cjs' => 'frontend',
		'jsx' => 'frontend',
		'ts'  => 'frontend',
		'tsx' => 'frontend',
		'vue' => 'frontend',
		'py'  => 'python',
	];

	/**
	 * The component map.
	 *
	 * @var string
	 */
	private const CSV = self::ROOT . '/scripts/component-map.csv';

	/**
	 * Areas whose contracts in lib/Kernel/Contracts/<Area>/ belong to them (hydra ADR-119 Decision 1).
	 *
	 * @var array<int, string>
	 */
	private const CONTRACT_OWNERS = ['Core', 'Processes', 'Configuration', 'Compliance', 'Integrations', 'Files', 'Search', 'Notifications', 'Platform'];

	/**
	 * Paths Sigrid excludes from every component.
	 *
	 * @var array<int, string>
	 */
	private const EXCLUDED = ['lib/Migration/'];

	/**
	 * Every PHP file under lib/, as `lib/...`, sorted; lib/Migration excepted.
	 *
	 * @return array<int, string>
	 */
	private function libFiles(): array {
		$root  = realpath(self::ROOT);
		$files = [];
		$walk  = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/lib', RecursiveDirectoryIterator::SKIP_DOTS));
		foreach ($walk as $file) {
			if ($file->isFile() === false || $file->getExtension() !== 'php') {
				continue;
			}

			$path = substr($file->getPathname(), strlen($root) + 1);
			foreach (self::EXCLUDED as $excluded) {
				if (str_starts_with($path, $excluded) === true) {
					continue 2;
				}
			}

			$files[] = $path;
		}

		sort($files);
		return $files;
	}//end libFiles()

	/**
	 * Every measured file, as a repository-relative path, sorted: a tracked file of a
	 * measured type that no default exclude, sigrid.yaml exclude or test pattern matches.
	 *
	 * @return array<int, string>
	 */
	private function scopeFiles(): array {
		$scope   = json_decode((string) file_get_contents(self::SCOPE), true);
		$defaults = array_diff($scope['scope_excludes'], self::NOT_EXCLUDED_BY_THE_SCAN);
		$exclude  = array_merge($defaults, ComponentGraphReader::sigridYamlExcludes(root: self::ROOT), $scope['test_patterns']);
		$files   = [];
		foreach ($this->trackedFiles() as $path) {
			if (isset(self::FAMILIES[strtolower(pathinfo($path, PATHINFO_EXTENSION))]) === false) {
				continue;
			}

			foreach ($exclude as $pattern) {
				if ($this->fullMatch(pattern: $pattern, path: '/'.$path) === true) {
					continue 2;
				}
			}

			if (is_file(self::ROOT.'/'.$path) === true) {
				$files[] = $path;
			}
		}

		sort($files);
		return $files;
	}//end scopeFiles()

	/**
	 * The files git tracks, or every file outside .git, node_modules and vendor when git is unavailable.
	 *
	 * @return array<int, string>
	 */
	private function trackedFiles(): array {
		$output = [];
		$status = 1;
		exec('git -C '.escapeshellarg(self::ROOT).' -c safe.directory=* ls-files 2>/dev/null', $output, $status);
		if ($status === 0 && $output !== []) {
			return $output;
		}

		$root  = realpath(self::ROOT);
		$files = [];
		$walk  = new RecursiveIteratorIterator(
			new \RecursiveCallbackFilterIterator(
				new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS),
				static fn (\SplFileInfo $file): bool => in_array($file->getFilename(), ['.git', 'node_modules', 'vendor'], true) === false
			)
		);
		foreach ($walk as $file) {
			if ($file->isFile() === true) {
				$files[] = substr($file->getPathname(), strlen($root) + 1);
			}
		}

		return $files;
	}//end trackedFiles()

	/**
	 * The sigrid.yaml to read: the generator's output, else the committed file.
	 *
	 * @return string
	 */
	private static function sigrid(): string {
		return GeneratedComponents::path(root: self::ROOT, name: 'sigrid.yaml');
	}//end sigrid()

	/**
	 * The sigrid.components.yaml to read: the generator's output, else the committed file.
	 *
	 * @return string
	 */
	private static function copy(): string {
		return GeneratedComponents::path(root: self::ROOT, name: 'sigrid.components.yaml');
	}//end copy()

	/**
	 * The components of a scope file: name => [include patterns, exclude patterns].
	 *
	 * @param string $file The yaml file, sigrid.yaml by default.
	 *
	 * @return array<string, array{include: array<int, string>, exclude: array<int, string>}>
	 */
	private function components(?string $file=null): array {
		$file ??= self::sigrid();
		$data = Yaml::parseFile($file);
		$this->assertIsArray($data);
		$this->assertIsArray($data['components'] ?? null, basename($file).' has no components: block');

		$components = [];
		foreach ($data['components'] as $component) {
			$components[(string) $component['name']] = [
				'include' => array_map('strval', $component['include'] ?? []),
				'exclude' => array_map('strval', $component['exclude'] ?? []),
			];
		}

		return $components;
	}//end components()

	/**
	 * Patterns joined into alternations of at most 100, each matching a whole path.
	 *
	 * @param array<int, string> $patterns Regular expressions without delimiters.
	 *
	 * @return array<int, string>
	 */
	private function joined(array $patterns): array {
		$out = [];
		foreach (array_chunk($patterns, 100) as $chunk) {
			$out[] = '#\A(?:'.implode('|', array_map(static fn (string $p): string => '(?:'.str_replace('#', '\#', $p).')', $chunk)).')\z#';
		}

		return $out;
	}//end joined()

	/**
	 * The components of sigrid.yaml with their patterns joined, as matching() reads them.
	 *
	 * @return array<string, array{include: array<int, string>, exclude: array<int, string>}>
	 */
	private function compiled(): array {
		$out = [];
		foreach ($this->components() as $name => $patterns) {
			$out[$name] = ['include' => $this->joined(patterns: $patterns['include']), 'exclude' => $this->joined(patterns: $patterns['exclude'])];
		}

		return $out;
	}//end compiled()

	/**
	 * The csv rows: [file rows, directory rows], each `lib/...` path => component.
	 *
	 * @return array{0: array<string, string>, 1: array<string, string>}
	 */
	private function rows(): array {
		$handle = fopen(self::CSV, 'r');
		$this->assertNotFalse($handle);
		$header = fgetcsv($handle, null, ',', '"', '');
		$this->assertIsArray($header);
		$this->assertContains('component', $header, 'scripts/component-map.csv has no component column');

		$files = [];
		$dirs  = [];
		while (($line = fgetcsv($handle, null, ',', '"', '')) !== false) {
			if ($line === [null]) {
				continue;
			}

			$row  = array_combine($header, $line);
			$path = 'lib/'.trim((string) $row['file']);
			if (str_ends_with($path, '/') === true) {
				$dirs[rtrim($path, '/')] = trim((string) $row['component']);
				continue;
			}

			$files[$path] = trim((string) $row['component']);
		}

		fclose($handle);
		return [$files, $dirs];
	}//end rows()

	/**
	 * Whether a Sigrid pattern matches the whole path.
	 *
	 * @param string $pattern The pattern, a regular expression without delimiters.
	 * @param string $path    The path, with a leading slash.
	 *
	 * @return boolean
	 */
	private function fullMatch(string $pattern, string $path): bool {
		return preg_match('#\A(?:'.str_replace('#', '\#', $pattern).')\z#', $path) === 1;
	}//end fullMatch()

	/**
	 * The components a path falls in, exclude winning over include.
	 *
	 * @param array<string, array{include: array<int, string>, exclude: array<int, string>}> $components The compiled components.
	 * @param string                                                                         $path       The `lib/...` path.
	 *
	 * @return array<int, string>
	 */
	private function matching(array $components, string $path): array {
		$matched = [];
		foreach ($components as $name => $patterns) {
			foreach ($patterns['exclude'] as $regex) {
				if (preg_match($regex, '/'.$path) === 1) {
					continue 2;
				}
			}

			foreach ($patterns['include'] as $regex) {
				if (preg_match($regex, '/'.$path) === 1) {
					$matched[] = $name;
					continue 2;
				}
			}
		}

		return $matched;
	}//end matching()

	/**
	 * The component the csv gives a path: the owning area of a contract under
	 * lib/Kernel/Contracts/<Area>/, else its file row, else the deepest directory row.
	 *
	 * @param string                $path  The `lib/...` path.
	 * @param array<string, string> $files File rows.
	 * @param array<string, string> $dirs  Directory rows.
	 *
	 * @return string|null Null when no row covers the path.
	 */
	private function csvComponent(string $path, array $files, array $dirs): ?string {
		if (preg_match('#^lib/Kernel/Contracts/([A-Za-z]+)/.+#', $path, $match) === 1
			&& in_array($match[1], self::CONTRACT_OWNERS, true) === true
		) {
			return $match[1];
		}

		if (isset($files[$path]) === true) {
			return $files[$path];
		}

		$directory = dirname($path);
		while ($directory !== 'lib' && $directory !== '.') {
			if (isset($dirs[$directory]) === true) {
				return $dirs[$directory];
			}

			$directory = dirname($directory);
		}

		return null;
	}//end csvComponent()

	/**
	 * The csv row to add for a file, with a placeholder for its component.
	 *
	 * @param string $path The `lib/...` path.
	 *
	 * @return string
	 */
	private function rowFor(string $path): string {
		$file = substr($path, 4);
		return $file.',,'.explode('/', $file)[0].',,,,,<component>';
	}//end rowFor()

	/**
	 * Every measured file matches exactly one component: none falls in a Remainder.
	 *
	 * @return void
	 */
	public function testEveryFileMatchesExactlyOneComponent(): void {
		$components = $this->compiled();
		$problems   = [];
		foreach ($this->scopeFiles() as $path) {
			$matched = $this->matching($components, $path);
			if (count($matched) === 0 && str_starts_with($path, 'lib/') === false) {
				$problems[] = $path.' matches no component (Remainder): add a pattern for it to EXTRA in scripts/component-patterns.py and run the script';
			} else if (count($matched) === 0) {
				$problems[] = $path.' matches no component (Remainder): add the row `'.$this->rowFor(path: $path).'` to scripts/component-map.csv and run python3 scripts/component-patterns.py --rows';
			} else if (count($matched) > 1) {
				$problems[] = $path.' matches '.implode(' and ', $matched).': fix its row in scripts/component-map.csv and run python3 scripts/component-patterns.py --rows';
			}
		}

		$this->assertSame([], $problems, implode("\n", $problems));
	}//end testEveryFileMatchesExactlyOneComponent()

	/**
	 * No component holds both PHP and frontend code: the frontend has no code dependency on the backend.
	 *
	 * @return void
	 */
	public function testNoComponentMixesLanguageFamilies(): void {
		$components = $this->compiled();
		$families   = [];
		foreach ($this->scopeFiles() as $path) {
			$family = self::FAMILIES[strtolower(pathinfo($path, PATHINFO_EXTENSION))];
			foreach ($this->matching($components, $path) as $name) {
				$families[$name][$family] ??= $path;
			}
		}

		$problems = [];
		foreach ($families as $name => $seen) {
			if (count($seen) > 1) {
				$problems[] = $name.' holds '.implode(' and ', array_map(static fn (string $family, string $path): string => $family.' ('.$path.')', array_keys($seen), $seen));
			}
		}

		$this->assertSame([], $problems, implode("\n", $problems));
	}//end testNoComponentMixesLanguageFamilies()

	/**
	 * sigrid.yaml defines its components by pattern only, and the copy is the same block.
	 *
	 * @return void
	 */
	public function testSigridYamlDefinesComponentsByPatternAndTheCopyAgrees(): void {
		$data = Yaml::parseFile(self::sigrid());
		$this->assertIsArray($data);
		$this->assertArrayNotHasKey('component_base_dirs', $data, 'sigrid.yaml groups by directory: its components come from the generated components block (ADR-014)');
		$this->assertArrayNotHasKey('component_depth', $data, 'sigrid.yaml groups by directory: its components come from the generated components block (ADR-014)');
		$this->assertSame($this->components(), $this->components(file: self::copy()), 'sigrid.components.yaml differs from the block in sigrid.yaml: the generator wrote two different blocks');
	}//end testSigridYamlDefinesComponentsByPatternAndTheCopyAgrees()

	/**
	 * Every file outside the directory rows has a csv row, and the yaml agrees with it.
	 *
	 * @return void
	 */
	public function testEveryFileHasACsvRowAndTheYamlAgrees(): void {
		[$files, $dirs] = $this->rows();
		$components     = $this->compiled();
		$problems       = [];
		foreach ($this->libFiles() as $path) {
			$expected = $this->csvComponent($path, $files, $dirs);
			if ($expected === null) {
				$problems[] = $path.' has no row: add the row `'.$this->rowFor(path: $path).'` to scripts/component-map.csv';
				continue;
			}

			if (isset($components[$expected]) === false) {
				$problems[] = $path.' has component '.$expected.' in scripts/component-map.csv, which sigrid.yaml does not define';
				continue;
			}

			$matched = $this->matching($components, $path);
			if ($matched !== [$expected]) {
				$problems[] = $path.' is '.$expected.' in scripts/component-map.csv but matches ['.implode(', ', $matched).'] in the generated sigrid.yaml: check the row and the generator';
			}
		}

		$this->assertSame([], $problems, implode("\n", $problems));
	}//end testEveryFileHasACsvRowAndTheYamlAgrees()

	/**
	 * The generator finds a component for every measured file. The committed yaml may lag the
	 * csv: CI generates it, and a merge commits it once (openregister#20275).
	 *
	 * @return void
	 */
	public function testTheGeneratorFindsAComponentForEveryFile(): void {
		$python = trim((string) shell_exec('command -v python3 2>/dev/null'));
		if ($python === '') {
			$this->markTestSkipped('python3 is not installed; the yaml was still checked against the csv file by file.');
		}

		$output = [];
		$status = 0;
		exec(escapeshellarg($python).' '.escapeshellarg(self::ROOT.'/scripts/component-patterns.py').' --rows 2>&1', $output, $status);
		$this->assertSame(0, $status, implode("\n", $output));
	}//end testTheGeneratorFindsAComponentForEveryFile()
}//end class
