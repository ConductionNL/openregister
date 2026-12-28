<?php

/**
 * The class alias map is read from its compiled copy while that copy is current, else from its JSON file.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppInfo;

use OCA\OpenRegister\AppInfo\ClassAliasMapFile;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

#[CoversClass(ClassAliasMapFile::class)]
final class ClassAliasMapFileTest extends TestCase {

	/**
	 * A scratch directory for the map files of one test.
	 *
	 * @var string
	 */
	private string $dir;

	/**
	 * Make the scratch directory.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->dir = sys_get_temp_dir() . '/or-alias-file-' . bin2hex(random_bytes(4));
		mkdir($this->dir);
	}//end setUp()

	/**
	 * Remove the scratch directory.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		array_map('unlink', glob($this->dir . '/*') ?: []);
		rmdir($this->dir);
	}//end tearDown()

	/**
	 * Write a file into the scratch directory.
	 *
	 * @param string $name    The file name.
	 * @param string $content The content.
	 *
	 * @return string The path.
	 */
	private function write(string $name, string $content): string {
		$path = $this->dir . '/' . $name;
		file_put_contents($path, $content);
		clearstatcache();
		return $path;
	}//end write()

	/**
	 * A missing JSON file has no entries.
	 *
	 * @return void
	 */
	public function testAMissingJsonFileHasNoEntries(): void {
		$this->assertSame([], (new ClassAliasMapFile())->jsonEntries(path: $this->dir . '/absent.json'));
	}//end testAMissingJsonFileHasNoEntries()

	/**
	 * An entry keeps the flags it names and defaults the others to a lazy container alias.
	 *
	 * @return void
	 */
	public function testJsonEntriesDefaultToALazyContainerAlias(): void {
		$path = $this->write(
			'map.json',
			'{"aliases": {"A\\\\Old": {"class": "A\\\\New", "eager": true, "service": false}, "A\\\\Lazy": {"class": "A\\\\New"}, "A\\\\Odd": {"class": "A\\\\New", "eager": "yes"}}}'
		);

		$this->assertSame(
			[
				'A\\Old'  => ['class' => 'A\\New', 'eager' => true, 'service' => false],
				'A\\Lazy' => ['class' => 'A\\New', 'eager' => false, 'service' => true],
				'A\\Odd'  => ['class' => 'A\\New', 'eager' => false, 'service' => true],
			],
			(new ClassAliasMapFile())->jsonEntries(path: $path)
		);
	}//end testJsonEntriesDefaultToALazyContainerAlias()

	/**
	 * A file without an aliases object is refused, naming the file.
	 *
	 * @return void
	 */
	public function testAFileWithoutAnAliasesObjectIsRefused(): void {
		$path = $this->write('map.json', '{"aliases": "A\\\\Old"}');

		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('has no "aliases" object: ' . $path);
		(new ClassAliasMapFile())->jsonEntries(path: $path);
	}//end testAFileWithoutAnAliasesObjectIsRefused()

	/**
	 * An entry that names no class is refused, naming the old name.
	 *
	 * @return void
	 */
	public function testAnEntryWithoutAClassIsRefused(): void {
		$path = $this->write('map.json', '{"aliases": {"A\\\\Old": {"class": 42}}}');

		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('entry for A\\Old names no class');
		(new ClassAliasMapFile())->jsonEntries(path: $path);
	}//end testAnEntryWithoutAClassIsRefused()

	/**
	 * The compiled entries are used while they were built from the JSON file as it is now.
	 *
	 * @return void
	 */
	public function testCurrentCompiledEntriesAreUsedAndStaleOnesAreNot(): void {
		$json    = $this->write('map.json', '{"aliases": {}}');
		$entries = ['Old\\Name' => ['class' => 'New\\Name', 'eager' => true, 'service' => false]];
		$compiled = $this->write('map.php', '<?php return ' . var_export(['jsonSize' => filesize($json), 'entries' => $entries], true) . ';');

		$this->assertSame($entries, (new ClassAliasMapFile())->compiledEntries(jsonPath: $json, compiledPath: $compiled));

		$this->write('map.json', '{"aliases": {} }');
		$this->assertNull((new ClassAliasMapFile())->compiledEntries(jsonPath: $json, compiledPath: $compiled), 'a JSON file of another size');
	}//end testCurrentCompiledEntriesAreUsedAndStaleOnesAreNot()

	/**
	 * Without a compiled file, a JSON file, or entries in the compiled file, nothing compiled is used.
	 *
	 * @return void
	 */
	public function testAnAbsentOrIncompleteCompilationIsNotUsed(): void {
		$json = $this->write('map.json', '{"aliases": {}}');
		$size = filesize($json);

		$this->assertNull((new ClassAliasMapFile())->compiledEntries(jsonPath: $json, compiledPath: $this->dir . '/absent.php'), 'no compiled file');

		$noEntries = $this->write('none.php', '<?php return ' . var_export(['jsonSize' => $size], true) . ';');
		$this->assertNull((new ClassAliasMapFile())->compiledEntries(jsonPath: $json, compiledPath: $noEntries), 'no entries');

		$notArray = $this->write('scalar.php', '<?php return 1;');
		$this->assertNull((new ClassAliasMapFile())->compiledEntries(jsonPath: $json, compiledPath: $notArray), 'not an array');

		$compiled = $this->write('map.php', '<?php return ' . var_export(['jsonSize' => $size, 'entries' => []], true) . ';');
		$this->assertNull((new ClassAliasMapFile())->compiledEntries(jsonPath: $this->dir . '/absent.json', compiledPath: $compiled), 'no JSON file');
	}//end testAnAbsentOrIncompleteCompilationIsNotUsed()
}//end class
