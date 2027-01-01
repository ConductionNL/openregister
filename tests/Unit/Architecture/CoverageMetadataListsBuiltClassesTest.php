<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * A unit test that names what it covers also names every app class it builds.
 *
 * phpunit.xml sets beStrictAboutCoverageMetadata: a test with `#[CoversClass]`
 * that runs app code outside its `#[CoversClass]` / `#[UsesClass]` list is
 * marked risky, and the coverage leg throws away everything it covered
 * (#2479: about 262 tests, mostly real ObjectEntity instances). So a test with
 * `#[CoversClass]` that does `new SomeAppClass(...)` lists SomeAppClass as
 * covered or used.
 *
 * Read from the source: only the coverage leg (pcov over the whole suite) can
 * see the risky list, and it runs too long to catch the next one in review.
 *
 * @package OCA\OpenRegister\Tests\Unit\Architecture
 */
class CoverageMetadataListsBuiltClassesTest extends TestCase {

	private const ATTRIBUTE = '#\[(?:\\\\?PHPUnit\\\\Framework\\\\Attributes\\\\)?';

	/**
	 * Every app class a `#[CoversClass]` test builds is covered or used.
	 *
	 * @return void
	 */
	public function testEveryBuiltAppClassIsListed(): void {
		$root    = dirname(__DIR__, 3);
		$missing = [];
		$files   = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/tests/Unit'));
		foreach ($files as $file) {
			if ($file->isFile() === false || $file->getExtension() !== 'php') {
				continue;
			}

			foreach ($this->unlisted(source: (string) file_get_contents($file->getPathname()), root: $root) as $class) {
				$missing[] = substr($file->getPathname(), strlen($root) + 1).': '.$class;
			}
		}

		sort($missing);
		$this->assertSame(
			[],
			$missing,
			"These tests build an app class missing from their #[CoversClass]/#[UsesClass] list, so the coverage leg marks them risky and drops their coverage (#2479). Add #[UsesClass(TheClass::class)]."
		);
	}

	/**
	 * A class phpunit.xml leaves out of coverage is not asked for: PHPUnit warns that such a
	 * class "is not a valid target for code coverage" when a test lists it.
	 *
	 * @return void
	 */
	public function testTheDetectorSkipsCodeOutsideCoverage(): void {
		$root = dirname(__DIR__, 3);
		$this->assertTrue($this->outsideCoverage(path: 'lib/Contract/SearchOptions.php', root: $root));
		$this->assertTrue($this->outsideCoverage(path: 'lib/Migration/Version1Date20261113140200.php', root: $root));
		$this->assertTrue($this->outsideCoverage(path: 'lib/Db/Flow/FlowFieldTypes.php', root: $root));
		$this->assertTrue($this->outsideCoverage(path: 'lib/Db/FieldTypesFile.php', root: $root));
		$this->assertFalse($this->outsideCoverage(path: 'lib/Db/ObjectEntity.php', root: $root));

		$bad = "<?php\nuse OCA\\OpenRegister\\Contract\\SearchOptions;\nuse OCA\\OpenRegister\\Service\\Object\\ObjectNamesByUuid;\n"
			."#[CoversClass(ObjectNamesByUuid::class)]\nfinal class X extends TestCase {\n function t() { \$o = new SearchOptions(); }\n}\n";
		$this->assertSame([], $this->unlisted(source: $bad, root: $root));
	}

	/**
	 * The detector finds a built class missing from the list, and accepts it once listed.
	 *
	 * @return void
	 */
	public function testTheDetectorSeesAMissingUsesClass(): void {
		$root = dirname(__DIR__, 3);
		$bad  = "<?php\nuse OCA\\OpenRegister\\Db\\ObjectEntity;\nuse OCA\\OpenRegister\\Service\\Object\\ObjectNamesByUuid;\n"
			."#[CoversClass(ObjectNamesByUuid::class)]\nfinal class X extends TestCase {\n function t() { \$o = new ObjectEntity(); }\n}\n";
		$this->assertSame(['OCA\\OpenRegister\\Db\\ObjectEntity'], $this->unlisted(source: $bad, root: $root));

		$good = str_replace('final class', "#[UsesClass(ObjectEntity::class)]\nfinal class", $bad);
		$this->assertSame([], $this->unlisted(source: $good, root: $root));

		$fqcn = str_replace('final class', "#[\\PHPUnit\\Framework\\Attributes\\UsesClass(\\OCA\\OpenRegister\\Db\\ObjectEntity::class)]\nfinal class", $bad);
		$this->assertSame([], $this->unlisted(source: $fqcn, root: $root));
	}

	/**
	 * App classes a test source builds with `new` but does not list.
	 *
	 * @param string $source The test file's source.
	 * @param string $root   The app root.
	 *
	 * @return list<string> Fully qualified class names.
	 */
	private function unlisted(string $source, string $root): array {
		if (preg_match('/'.self::ATTRIBUTE.'CoversClass\(/', $source) !== 1 || str_contains($source, 'CoversNothing') === true) {
			return [];
		}

		$imports = [];
		preg_match_all('/^use (OCA\\\\OpenRegister\\\\[\w\\\\]+)(?: as (\w+))?;/m', $source, $matches, PREG_SET_ORDER);
		foreach ($matches as $match) {
			$parts = explode('\\', $match[1]);
			$alias = $match[2] ?? '';
			if ($alias === '') {
				$alias = end($parts);
			}

			$imports[$alias] = $match[1];
		}

		$listed = [];
		preg_match_all('/'.self::ATTRIBUTE.'(?:Covers|Uses)Class\(\s*\\\\?([\w\\\\]+)::class/', $source, $matches);
		foreach ($matches[1] as $name) {
			$listed[$this->resolve(name: $name, imports: $imports) ?? $name] = true;
		}

		$missing = [];
		preg_match_all('/new\s+(\\\\?[A-Z][\w\\\\]*)\s*\(/', $source, $matches);
		foreach ($matches[1] as $name) {
			$class = $this->resolve(name: ltrim($name, '\\'), imports: $imports);
			if ($class === null || isset($listed[$class]) === true || isset($missing[$class]) === true) {
				continue;
			}

			$relative = substr($class, strlen('OCA\\OpenRegister\\'));
			if (str_starts_with($relative, 'Contract\\') === true || str_starts_with($relative, 'Migration\\') === true
				|| $relative === 'AppInfo\\Application' || $relative === 'Db\\FieldTypesFile' || str_ends_with($relative, 'FieldTypes') === true
			) {
				continue;
			}

			$path = $root.'/lib/'.str_replace('\\', '/', $relative).'.php';
			if (is_file($path) === false
				|| $this->outsideCoverage(path: substr($path, strlen($root) + 1), root: $root) === true
				|| preg_match('/^(?:final |readonly |abstract )*(?:class|enum) /m', (string) file_get_contents($path)) !== 1
			) {
				continue;
			}

			$missing[$class] = true;
		}

		return array_keys($missing);
	}

	/**
	 * Whether phpunit.xml's coverage source leaves this lib/ file out.
	 *
	 * @param string $path The file path relative to the app root.
	 * @param string $root The app root.
	 *
	 * @return bool
	 */
	private function outsideCoverage(string $path, string $root): bool {
		static $excludes = null;
		if ($excludes === null) {
			$excludes = [];
			// Nextcloud's bootstrap blocks libxml from opening files itself, so read the file first.
			$config = simplexml_load_string((string) file_get_contents($root.'/phpunit.xml'));
			if ($config === false || isset($config->source->exclude) === false) {
				throw new \RuntimeException('phpunit.xml has no <source><exclude> to read the coverage excludes from.');
			}

			foreach ($config->source->exclude->children() as $entry) {
				$excludes[] = [$entry->getName(), rtrim((string) $entry, '/'), (string) ($entry['suffix'] ?? '')];
			}
		}

		foreach ($excludes as [$kind, $target, $suffix]) {
			if ($kind === 'file' && $path === $target) {
				return true;
			}

			if ($kind === 'directory' && str_starts_with($path, $target.'/') === true && str_ends_with($path, $suffix === '' ? '.php' : $suffix) === true) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The app class a name in the test source refers to, or null for anything else.
	 *
	 * @param string               $name    The name as written.
	 * @param array<string,string> $imports Alias to fully qualified app class.
	 *
	 * @return string|null
	 */
	private function resolve(string $name, array $imports): ?string {
		if (str_starts_with($name, 'OCA\\OpenRegister\\') === true) {
			return $name;
		}

		$parts = explode('\\', $name);
		$head  = array_shift($parts);
		if (isset($imports[$head]) === false) {
			return null;
		}

		return implode('\\', array_merge([$imports[$head]], $parts));
	}
}
