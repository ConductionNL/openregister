<?php

/**
 * Unit tests for CompiledClassAliasFile: the generated alias map is read only while it matches its JSON source.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppInfo;

use OCA\OpenRegister\AppInfo\CompiledClassAliasFile;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\AppInfo\CompiledClassAliasFile::class)]
final class CompiledClassAliasFileTest extends TestCase {

	private string $dir;

	protected function setUp(): void {
		$this->dir = sys_get_temp_dir().'/compiled-alias-'.bin2hex(random_bytes(4));
		mkdir($this->dir);
		file_put_contents($this->dir.'/map.json', '{"aliases":{}}');
	}

	protected function tearDown(): void {
		array_map('unlink', glob($this->dir.'/*'));
		rmdir($this->dir);
	}

	private function compiled(string $php): CompiledClassAliasFile {
		file_put_contents($this->dir.'/map.php', '<?php return '.$php.';');
		return new CompiledClassAliasFile(jsonPath: $this->dir.'/map.json', compiledPath: $this->dir.'/map.php');
	}

	public function testACompiledFileOfTheSameSizeAsItsJsonGivesItsEntries(): void {
		$size = filesize($this->dir.'/map.json');
		$entries = ['Old\\Name' => ['class' => 'New\\Name', 'eager' => false, 'service' => true]];
		$this->assertSame($entries, $this->compiled(php: var_export(['jsonSize' => $size, 'entries' => $entries], true))->entries());
	}

	public function testAJsonEditedAfterGenerationMakesTheCompiledFileStale(): void {
		$size = filesize($this->dir.'/map.json') + 1;
		$this->assertNull($this->compiled(php: var_export(['jsonSize' => $size, 'entries' => []], true))->entries());
	}

	public function testAMissingCompiledFileGivesNothing(): void {
		$file = new CompiledClassAliasFile(jsonPath: $this->dir.'/map.json', compiledPath: $this->dir.'/absent.php');
		$this->assertNull($file->entries());
	}

	public function testAMissingJsonGivesNothing(): void {
		$file = $this->compiled(php: var_export(['jsonSize' => 0, 'entries' => []], true));
		unlink($this->dir.'/map.json');
		$this->assertNull($file->entries());
	}

	public function testACompiledFileWithoutAnEntriesListGivesNothing(): void {
		$size = filesize($this->dir.'/map.json');
		$this->assertNull($this->compiled(php: var_export(['jsonSize' => $size], true))->entries());
		$this->assertNull($this->compiled(php: "'not an array'")->entries());
	}
}
